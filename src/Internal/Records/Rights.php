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

    /**
     * Reading starts as planned; writing starts closed.
     *
     * @param list<string>|null $tables only these tables, for example the new ones
     */
    public static function grantDefaults(ModuleHelper $helper, int $moduleId, ?array $tables = null): void
    {
        /** @var \XoopsGroupPermHandler $handler */
        $handler = xoops_getHandler('groupperm');
        $isMeant = static fn (string $record): bool => $tables === null || in_array($helper::className($record)::table(), $tables, true);
        foreach (array_filter($helper::FIRST_READERS, $isMeant, ARRAY_FILTER_USE_KEY) as $record => $groups) {
            foreach ($groups as $group) {
                $handler->addRight(self::name('view', $record), self::ITEM, (int) $group, $moduleId);
            }
        }
        // Members manage what is their own.
        foreach (array_filter($helper::PERSONAL, $isMeant) as $record) {
            foreach (['submit', 'edit', 'delete'] as $right) {
                $handler->addRight(self::name($right, $record), self::ITEM, (int) XOOPS_GROUP_USERS, $moduleId);
            }
        }
    }

    /**
     * Whether the module has never had rights of this kind: it was made without
     * them, and an update brings them. Webmasters always keep theirs, so a module
     * that somebody has closed for everybody else still has some.
     */
    public static function areMissing(ModuleHelper $helper, int $moduleId): bool
    {
        $names = [
            ...array_map(static fn (string $record): string => self::name('view', $record), array_keys($helper::FIRST_READERS)),
            ...array_map(static fn (string $record): string => self::name('submit', $record), $helper::PERSONAL),
        ];
        if ($names === []) {
            return false;
        }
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
