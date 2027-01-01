<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal\Records;

use Xmf\Permissions\CapabilityAssignmentStore;
use Xmf\Permissions\CapabilityPermissionService;
use Xmf\Permissions\PermissionScope;
use Xoops\ModuleTools\Records\ModuleHelper;

/**
 * Who may do what with the records of each table. XMF decides.
 *
 * @internal
 */
final class Rights
{
    public const ALL = ['view', 'submit', 'edit', 'delete'];

    /** The rights apply to a whole table. */
    public const ITEM = PermissionScope::MODULE_ITEM_ID;

    public static function allow(ModuleHelper $helper, string $right, string $record): bool
    {
        static $service = null;
        $service ??= CapabilityPermissionService::fromXoops();

        return $service->isAllowed((int) $helper->getModule()->getVar('mid'), self::name($right, $record), Site::user(), self::ITEM);
    }

    /** Reading starts as planned; writing starts closed. */
    public static function grantDefaults(ModuleHelper $helper, int $moduleId): void
    {
        self::grant($helper, $moduleId, null, null);
    }

    /**
     * First rights after an update: for new tables, and for a module that was made
     * without rights of a kind. Webmasters always keep theirs, so a module that
     * somebody has closed for everybody else still has some.
     *
     * @param list<string> $created new tables
     * @return bool whether the module has never had rights of a kind
     */
    public static function grantNew(ModuleHelper $helper, int $moduleId, array $created): bool
    {
        $isFirstReading = self::areMissing('view', array_keys($helper::FIRST_READERS), $moduleId);
        $isFirstWriting = self::areMissing('submit', $helper::PERSONAL, $moduleId);
        self::grant($helper, $moduleId, $isFirstReading ? null : $created, $isFirstWriting ? null : $created);

        return $isFirstReading || $isFirstWriting;
    }

    /**
     * @param list<string>|null $readable tables that get their first readers; null for all
     * @param list<string>|null $personal tables of which members manage what is their own; null for all
     */
    private static function grant(ModuleHelper $helper, int $moduleId, ?array $readable, ?array $personal): void
    {
        /** @var \XoopsGroupPermHandler $handler */
        $handler = xoops_getHandler('groupperm');
        $isIn = static fn (string $record, ?array $tables): bool => $tables === null || in_array($helper::className($record)::table(), $tables, true);
        foreach ($helper::FIRST_READERS as $record => $groups) {
            foreach ($isIn($record, $readable) ? $groups : [] as $group) {
                $handler->addRight(self::name('view', $record), self::ITEM, (int) $group, $moduleId);
            }
        }
        foreach ($helper::PERSONAL as $record) {
            foreach ($isIn($record, $personal) ? ['submit', 'edit', 'delete'] : [] as $right) {
                $handler->addRight(self::name($right, $record), self::ITEM, (int) XOOPS_GROUP_USERS, $moduleId);
            }
        }
    }

    /** @param list<string> $records */
    private static function areMissing(string $right, array $records, int $moduleId): bool
    {
        if ($records === []) {
            return false;
        }
        $names = array_map(static fn (string $record): string => self::name($right, $record), $records);
        $criteria = new \CriteriaCompo(new \Criteria('gperm_modid', (string) $moduleId));
        $criteria->add(new \Criteria('gperm_name', $names, 'IN'));
        /** @var \XoopsGroupPermHandler $handler */
        $handler = xoops_getHandler('groupperm');

        return $handler->getCount($criteria) === 0;
    }

    /** Removes the rules for single users; XOOPS itself removes only the rights of groups. */
    public static function forget(int $moduleId): void
    {
        $store = CapabilityAssignmentStore::fromXoops();
        if ($store->ensureSchema()) {
            $store->deleteItem($moduleId, self::ITEM);
        }
    }

    /** The core stores at most 50 characters. */
    public static function name(string $right, string $record): string
    {
        return $right . '_' . self::short($record, 40);
    }

    /** Name of a table in lower case, with at most $length characters. */
    public static function short(string $record, int $length): string
    {
        $table = strtolower($record);

        return strlen($table) > $length ? substr($table, 0, $length - 9) . '_' . hash('crc32b', $table) : $table;
    }
}
