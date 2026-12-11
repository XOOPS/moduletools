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
        self::assertSame([$acquire, 'snapshot', 'add 3', 'delete', 'add 2', 'add 5', $release], $db->events);
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function failedFetchLeavesTheSampleExportUnpublished(): void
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
        $root = sys_get_temp_dir() . '/mt-export-' . bin2hex(random_bytes(6));
        $language = $root . '/testdata/english';
        mkdir($language, 0777, true);
        $helper = new class ($root, $module) {
            public function __construct(private readonly string $root, private readonly \XoopsModule $module) {}
            public function getModule(): \XoopsModule { return $this->module; }
            public function dirname(): string { return 'sample'; }
            public function loadLanguage(string $name): void {}
            public function path(string $path): string { return $this->root . '/' . $path; }
            public function url(string $path): string { return $path; }
        };
        $GLOBALS['xoopsUserIsAdmin'] = true;
        $GLOBALS['xoopsSecurity'] = new class {
            public function check(): bool { return true; }
        };
        try {
            try {
                (new TestdataSample($helper))->saveData();
                self::fail('Expected the export result redirect.');
            } catch (\RedirectHeaderException $e) {
                self::assertStringContainsString('items.yml', $e->getMessage());
            }
            self::assertSame([], glob($language . '/Exports-*'));
            $staging = glob($language . '/.partial-*');
            self::assertCount(1, $staging);
            self::assertFileDoesNotExist($staging[0] . '/items.yml');
            self::assertFileExists($staging[0] . '/group_permission.yml');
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
        } elseif (str_contains($sql, $this->prefix('items'))) {
            $rows = [['id' => 1]];
            $fail = $this->failFetch;
        } else {
            $rows = [];
        }
        return (object) ['rows' => $rows, 'fail' => $fail];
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
