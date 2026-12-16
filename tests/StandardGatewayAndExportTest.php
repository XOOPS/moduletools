<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xmf\Permissions\GroupPermissionSynchronizer;
use Xoops\ModuleTools\Common\TestdataSample;
use Xoops\ModuleTools\Permission\ItemPermission;
use Xoops\ModuleTools\Permission\XoopsPermissionGateway;

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
final class StandardGatewayAndExportTest extends TestCase
{
    #[Test]
    public function standardGatewayHoldsTheItemLockAcrossSnapshotAndRestore(): void
    {
        $db = new SnapshotReadDatabase();
        $handler = new class ($db) {
            public function __construct(public SnapshotReadDatabase $db) {}
            public function getGroupIds(): array { throw new \LogicException('Expected the checked database read.'); }
            public function getItemIds(): array { return []; }
            public function checkRight(): bool { return false; }
            public function addRight(string $name, int $item, int $group): bool
            {
                $this->db->events[] = "add $group";
                return $group !== 3;
            }
            public function deleteByModule(): bool
            {
                $this->db->events[] = 'delete';
                return true;
            }
        };
        $permission = new ItemPermission(1, new XoopsPermissionGateway($handler));
        $key = hash('sha256', $db->prefix('group_permission') . ':1:4');
        $acquire = "GET_LOCK $key";
        $release = "RELEASE_LOCK $key";
        self::assertSame(GroupPermissionSynchronizer::READ_FAILED, $permission->replaceWithOutcome('view', 4, [3]));
        self::assertSame([$acquire, 'snapshot', $release], $db->events);

        $db->failFetch = false;
        $db->events = [];
        self::assertSame(GroupPermissionSynchronizer::RESTORED, $permission->replaceWithOutcome('view', 4, [3]));
        // The failed add changed nothing: a fresh read under the lock still shows groups 2 and 5,
        // so they are left alone (XMF 1.4.0).
        self::assertSame([$acquire, 'snapshot', 'add 3', 'snapshot', $release], $db->events);
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function theSampleExportIsPublishedWholeOrNotAtAll(): void
    {
        // The factory selects its connection once per process.
        $preload = \XoopsPreload::getInstance();
        $registry = new \ReflectionProperty($preload, '_events');
        $events = $registry->getValue($preload);
        $events['coreclassdatabasedatabasefactoryconnection'][] = [
            'class_name' => SnapshotReadDatabase::class, 'method' => 'selectForFactory',
        ];
        $registry->setValue($preload, $events);
        $db = \XoopsDatabaseFactory::getDatabaseConnection();
        self::assertInstanceOf(SnapshotReadDatabase::class, $db);
        $module = new \XoopsModule();
        $module->setInfo('tables', ['items']);
        $module->setVar('mid', 1);
        $module->setVar('dirname', 'sample');
        $root = sys_get_temp_dir() . '/mt-export-' . bin2hex(random_bytes(6));
        $language = $root . '/testdata/english';
        mkdir($language, 0777, true);
        $helper = new class ($root, $module) {
            public function __construct(private readonly string $root, private readonly \XoopsModule $module) {}
            public function getModule(): \XoopsModule { return $this->module; }
            public function dirname(): string { return 'sample'; }
            public function loadLanguage(string $name): void {}
            public function path(string $path = ''): string { return $this->root . '/' . $path; }
            public function url(string $path): string { return $path; }
        };
        $GLOBALS['xoopsUserIsAdmin'] = true;
        $GLOBALS['xoopsSecurity'] = new class {
            public function check(): bool { return true; }
        };
        require_once XOOPS_ROOT_PATH . '/kernel/user.php';
        $user = $this->createMock(\XoopsUser::class);
        $user->method('isAdmin')->with(1)->willReturn(true);
        $GLOBALS['xoopsUser'] = $user;
        try {
            // Neither engine can be read, so the tables are read under read locks; the read of
            // items fails part way: nothing is published and no staging folder stays.
            try {
                (new TestdataSample($helper))->saveData();
                self::fail('Expected the export result redirect.');
            } catch (\RedirectHeaderException $e) {
                self::assertStringContainsString('nothing was exported: Failed while reading sample data for items.', $e->getMessage());
            }
            self::assertSame([], glob($language . '/Exports-*'));
            self::assertSame([], glob($language . '/.partial-*'));
            self::assertContains('ROLLBACK AND NO CHAIN NO RELEASE', $db->statements);
            $locks = preg_grep('/^(LOCK|UNLOCK) TABLES/', $db->statements);
            self::assertSame(
                ['LOCK TABLES `' . $db->prefix('items') . '` READ, `' . $db->prefix('group_permission') . '` READ', 'UNLOCK TABLES'],
                array_values($locks),
            );

            $db->failFetch = false;
            try {
                (new TestdataSample($helper))->saveData();
                self::fail('Expected the export result redirect.');
            } catch (\RedirectHeaderException $e) {
                self::assertStringNotContainsString('nothing was exported', $e->getMessage());
            }
            $exports = glob($language . '/Exports-*');
            self::assertCount(1, $exports);
            self::assertSame([['id' => 1]], \Xmf\Yaml::readWrapped($exports[0] . '/items.yml'));
            self::assertFileExists($exports[0] . '/group_permission.yml');
            self::assertSame([], glob($language . '/.partial-*'));
        } finally {
            \Xoops\Helpers\Utility\Filesystem::deleteDirectory($root);
        }
    }
}

final class SnapshotReadDatabase extends \XoopsTestStubDatabase
{
    public array $events = [];
    public bool $failFetch = true;
    private int $errorNumber = 0;

    public static function selectForFactory(array $args): void
    {
        $args[0] = self::class;
    }

    public function query(string $sql, ?int $limit = null, ?int $start = null): object
    {
        $this->errorNumber = 0;
        $fail = false;
        if (preg_match("/\\b(GET_LOCK|RELEASE_LOCK)\s*\(\s*'([a-f0-9]{64})'/i", $sql, $lock)) {
            $this->events[] = strtoupper($lock[1]) . ' ' . $lock[2];
            $rows = [['locked' => 1]];
        } elseif (str_contains($sql, 'SELECT gperm_itemid')) {
            $this->events[] = 'snapshot';
            $rows = [['gperm_itemid' => 4, 'gperm_groupid' => 2]];
            $fail = $this->failFetch;
            if (!$fail) {
                $rows[] = ['gperm_itemid' => 4, 'gperm_groupid' => 5];
            }
        } elseif (str_starts_with($sql, 'SHOW COLUMNS')) {
            $rows = str_contains($sql, $this->prefix('items'))
                ? [['Field' => 'id', 'Type' => 'int', 'Null' => 'NO', 'Extra' => 'auto_increment']]
                : [];
        } elseif (str_contains($sql, $this->prefix('items'))) {
            $rows = [['id' => 1]];
            $fail = $this->failFetch;
        } else {
            $rows = [];
        }
        return (object) ['rows' => $rows, 'fail' => $fail];
    }

    /** @var list<string> statements run through exec() */
    public array $statements = [];

    public function exec(string $sql): bool
    {
        $this->statements[] = $sql;
        return true;
    }

    public function isResultSet($result): bool { return is_object($result); }
    public function errno(): int { return $this->errorNumber; }

    public function fetchArray($result): array|false
    {
        if ($result->rows !== []) {
            return array_shift($result->rows);
        }
        $this->errorNumber = $result->fail ? 2013 : 0;
        return false;
    }
}
