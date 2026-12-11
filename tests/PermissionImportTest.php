<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests;

use PHPUnit\Framework\TestCase;
use Xmf\Permissions\GroupPermissionSynchronizer;
use Xmf\Yaml;
use Xoops\ModuleTools\Common\TestdataSample;
use Xoops\ModuleTools\Internal\SampleDataStore;
use Xoops\ModuleTools\Permission\ItemPermission;
use Xoops\ModuleTools\Permission\XoopsPermissionGateway;

/**
 * @category  Test
 * @package   ModuleTools
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class PermissionImportTest extends TestCase
{
    private const GRANT = ['gperm_itemid' => 8, 'gperm_groupid' => 2, 'gperm_name' => 'read'];

    private string $directory = '';

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/mt-import-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*.yml') ?: []);
        rmdir($this->directory);
    }

    /** @param list<mixed> $rows */
    private function fixture(string $table, array $rows): void
    {
        Yaml::saveWrapped($rows, $this->directory . '/' . $table . '.yml');
    }

    /**
     * @param array<string, null|string> $untransacted
     * @param list<string> $unverified
     */
    private static function expected(array $tables, string $grants, int $skipped = 0, array $untransacted = [], array $unverified = []): array
    {
        return ['tables' => $tables, 'grants' => $grants, 'skippedGrants' => $skipped]
            + self::outcome($untransacted, $unverified);
    }

    /**
     * @param array<string, null|string> $untransacted
     * @param list<string> $unverified
     */
    private static function outcome(array $untransacted = [], array $unverified = []): array
    {
        return ['untransacted' => $untransacted, 'unverifiedForeignKeys' => $unverified];
    }

    public function testLocksEveryItemAndRechecksBeforeDeletion(): void
    {
        $db = new ImportDatabase();
        $handler = new ImportPermissionHandler($db);
        $this->fixture('group_permission', [self::GRANT]);
        $store = new SampleDataStore($db, 2, []);
        self::assertSame(self::expected(['group_permission'], 'replaced'), $store->load($this->directory, $handler));
        self::assertSame(['+3', '+8', 'start', 'fk:group_permission', 'census', 'delete:group_permission', 'insert:group_permission', 'commit', '-8', '-3'], $db->events);

        $db->events = [];
        $db->changed = true;
        try {
            $store->load($this->directory, $handler);
            self::fail('A newly observed item requires a retry.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('changed', $e->getMessage());
        }
        self::assertSame(['+3', '+8', 'start', 'fk:group_permission', 'census', 'rollback', '-8', '-3'], $db->events);

        $db->events = [];
        $db->refuse = true;
        try {
            $store->load($this->directory, $handler);
            self::fail('An unavailable item lock must stop the import.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('lock', $e->getMessage());
        }
        self::assertSame(['+3', '+8', '-3'], $db->events);
    }

    public function testWithoutAPermissionFixtureTheModulesGrantsAreLeftAlone(): void
    {
        $db = new ImportDatabase();
        $this->fixture('items', [['id' => 1, 'title' => 'One']]);
        $store = new SampleDataStore($db, 2, ['items']);
        self::assertSame(self::expected(['items'], 'absent'), $store->load($this->directory, new ImportPermissionHandler($db)));
        self::assertSame(['start', 'fk:items', 'delete:items', 'insert:items', 'commit'], $db->events);
    }

    public function testInvalidPermissionRowsAreSkippedAndCounted(): void
    {
        $db = new ImportDatabase();
        $this->fixture('group_permission', [
            self::GRANT,
            ['gperm_itemid' => 9, 'gperm_groupid' => 0, 'gperm_name' => 'read'],
            ['gperm_itemid' => 9, 'gperm_groupid' => 2],
            ['gperm_itemid' => -1, 'gperm_groupid' => 2, 'gperm_name' => 'read'],
            ['gperm_itemid' => 9, 'gperm_groupid' => 2, 'gperm_name' => 'read', 'gperm_modid' => 'x'],
            ['gperm_itemid' => 9, 'gperm_groupid' => 2, 'gperm_name' => ['read']],
        ]);
        $store = new SampleDataStore($db, 2, []);
        self::assertSame(self::expected(['group_permission'], 'replaced', 5), $store->load($this->directory, new ImportPermissionHandler($db)));
        // Item 9 occurs only in skipped rows, so it is neither locked nor written.
        self::assertSame(['+3', '+8', 'start', 'fk:group_permission', 'census', 'delete:group_permission', 'insert:group_permission', 'commit', '-8', '-3'], $db->events);
        self::assertSame(["INSERT INTO `test_group_permission` (`gperm_itemid`, `gperm_groupid`, `gperm_name`, `gperm_modid`) VALUES ('8', '2', 'read', '2')"], $db->inserts);
    }

    public function testAPermissionFixtureWithGrantsOfTwoSourceModulesIsSkippedWhole(): void
    {
        $db = new ImportDatabase();
        $this->fixture('items', [['id' => 1, 'title' => 'One']]);
        $this->fixture('group_permission', [
            self::GRANT + ['gperm_modid' => 4],
            self::GRANT + ['gperm_modid' => 5],
            ['gperm_itemid' => 9, 'gperm_groupid' => 0, 'gperm_name' => 'read'],
        ]);
        $store = new SampleDataStore($db, 2, ['items']);
        // The module's tables are imported; no permission row is counted, locked, read or written.
        self::assertSame(self::expected(['items'], 'mixed'), $store->load($this->directory, new ImportPermissionHandler($db)));
        self::assertSame(['start', 'fk:items', 'delete:items', 'insert:items', 'commit'], $db->events);
        self::assertSame(["INSERT INTO `test_items` (`id`, `title`) VALUES ('1', 'One')"], $db->inserts);
    }

    public function testWithoutTheInnoDbCatalogTheVisibleReferentialConstraintsAreRead(): void
    {
        $db = new ImportDatabase();
        $db->denied = ['INNODB_'];
        $this->fixture('items', [['id' => 1, 'title' => 'One']]);
        self::assertSame(self::expected(['items'], 'absent'), (new SampleDataStore($db, 2, ['items']))->load($this->directory, new ImportPermissionHandler($db)));
        self::assertSame(['start', 'fk-visible:items', 'delete:items', 'insert:items', 'commit'], $db->events);
    }

    public function testACascadeInTheVisibleReferentialConstraintsIsRefused(): void
    {
        $db = new ImportDatabase();
        $db->denied = ['INNODB_'];
        $db->cascades = ['test_items' => 'site/test_child'];
        $this->fixture('items', [['id' => 1, 'title' => 'One']]);
        try {
            (new SampleDataStore($db, 2, ['items']))->load($this->directory, new ImportPermissionHandler($db));
            self::fail('A cascading foreign key must stop the import.');
        } catch (\RuntimeException $e) {
            self::assertSame('Sample replacement refused: deleting from items can change rows in site/test_child. No sample rows were modified.', $e->getMessage());
        }
        self::assertSame(['start', 'fk-visible:items', 'rollback'], $db->events);
    }

    public function testUnreadableForeignKeysAreReportedAndTheTransactionKept(): void
    {
        $db = new ImportDatabase();
        $db->denied = ['INNODB_', 'REFERENTIAL_CONSTRAINTS'];
        $this->fixture('items', [['id' => 1, 'title' => 'One']]);
        self::assertSame(
            self::expected(['items'], 'absent', 0, [], ['items']),
            (new SampleDataStore($db, 2, ['items']))->load($this->directory, new ImportPermissionHandler($db)),
        );
        self::assertSame(['start', 'delete:items', 'insert:items', 'commit'], $db->events);
    }

    public function testAFailedFetchOfTheVisibleReferentialConstraintsIsReportedAsUnreadable(): void
    {
        $db = new ImportDatabase();
        $db->denied = ['INNODB_'];
        $db->failFetch = true;
        $this->fixture('items', [['id' => 1, 'title' => 'One']]);
        self::assertSame(
            self::expected(['items'], 'absent', 0, [], ['items']),
            (new SampleDataStore($db, 2, ['items']))->load($this->directory, new ImportPermissionHandler($db)),
        );
        self::assertSame(['start', 'fk-visible:items', 'delete:items', 'insert:items', 'commit'], $db->events);
    }

    /**
     * On Linux a backslash is a file-name character: "<dir>\x" is a sibling of <dir>, not inside it.
     * A fixture linked into it is refused like any other link that leads out of the folder.
     */
    public function testAFixtureLinkedToASiblingWhoseNameHoldsABackslashIsRefused(): void
    {
        if ('/' !== DIRECTORY_SEPARATOR) {
            self::markTestSkipped('A backslash cannot be part of a file name here.');
        }
        $sibling = $this->directory . '\\x';
        mkdir($sibling);
        try {
            Yaml::saveWrapped([['id' => 1, 'title' => 'One']], $sibling . '/items.yml');
            symlink($sibling . '/items.yml', $this->directory . '/items.yml');
            $db = new ImportDatabase();
            try {
                (new SampleDataStore($db, 2, ['items']))->load($this->directory, new ImportPermissionHandler($db));
                self::fail('A fixture outside the sample folder must stop the import.');
            } catch (\RuntimeException $e) {
                self::assertSame('Missing sample fixture for items.', $e->getMessage());
            }
            self::assertSame([], $db->events);
        } finally {
            @unlink($sibling . '/items.yml');
            @rmdir($sibling);
        }
    }

    /** The same for the module's sample folder: testdata/ linked to the module folder's sibling. */
    public function testASampleFolderLinkedToASiblingWhoseNameHoldsABackslashIsRefused(): void
    {
        if ('/' !== DIRECTORY_SEPARATOR) {
            self::markTestSkipped('A backslash cannot be part of a file name here.');
        }
        $module = $this->directory . '/sample';
        $sibling = $module . '\\x';
        mkdir($module);
        mkdir($sibling . '/testdata/english', 0777, true);
        symlink($sibling . '/testdata', $module . '/testdata');
        try {
            $helper = new class ($module) {
                public function __construct(private readonly string $root) {}
                public function dirname(): string { return 'sample'; }
                public function loadLanguage(string $name): void {}
                public function path(string $path = ''): string { return $this->root . ($path === '' ? '' : '/' . $path); }
            };
            $sample = new TestdataSample($helper);
            try {
                (new \ReflectionMethod(TestdataSample::class, 'fixtureDirectory'))->invoke($sample);
                self::fail('A sample folder outside the module folder must be refused.');
            } catch (\RuntimeException $e) {
                self::assertSame('Missing or invalid module sample-data directory.', $e->getMessage());
            }
        } finally {
            @unlink($module . '/testdata');
            @rmdir($module);
            @rmdir($sibling . '/testdata/english');
            @rmdir($sibling . '/testdata');
            @rmdir($sibling);
        }
    }

    public function testBooleanFixtureValuesAreWrittenAsOneAndZero(): void
    {
        $db = new ImportDatabase();
        $this->fixture('items', [['id' => 1, 'title' => true], ['id' => 2, 'title' => false]]);
        (new SampleDataStore($db, 2, ['items']))->load($this->directory, new ImportPermissionHandler($db));
        self::assertSame([
            "INSERT INTO `test_items` (`id`, `title`) VALUES ('1', '1')",
            "INSERT INTO `test_items` (`id`, `title`) VALUES ('2', '0')",
        ], $db->inserts);
    }

    public function testTheEngineIsReadFromTableStatusWhenInformationSchemaFails(): void
    {
        $db = new ImportDatabase();
        $db->denied = ['information_schema.TABLES'];
        $db->engines = ['test_items' => 'MyISAM'];
        self::assertSame(self::outcome(['items' => 'MYISAM']), (new SampleDataStore($db, 2, ['items']))->clear());
        self::assertSame(['delete:items'], $db->events);
    }

    public function testAnUnreadableEngineMeansNoTransactionButTheForeignKeysAreChecked(): void
    {
        $db = new ImportDatabase();
        $db->denied = ['information_schema.TABLES', 'SHOW TABLE STATUS'];
        self::assertSame(self::outcome(['items' => null]), (new SampleDataStore($db, 2, ['items']))->clear());
        self::assertSame(['fk:items', 'delete:items'], $db->events);
        self::assertSame(
            'the storage engine of items could not be read, group_permission uses MYISAM',
            SampleDataStore::engineList(['items' => null, 'group_permission' => 'MYISAM']),
        );
    }

    public function testATableThatIsNotInnoDbIsWrittenWithoutATransaction(): void
    {
        $db = new ImportDatabase();
        $db->engines = ['test_group_permission' => 'MyISAM'];
        $this->fixture('items', [['id' => 1, 'title' => 'One']]);
        $this->fixture('group_permission', [self::GRANT]);
        $store = new SampleDataStore($db, 2, ['items']);
        self::assertSame(
            self::expected(['items', 'group_permission'], 'replaced', 0, ['group_permission' => 'MYISAM']),
            $store->load($this->directory, new ImportPermissionHandler($db)),
        );
        // No transaction, and no foreign-key lookup for the MyISAM table.
        self::assertSame(['+3', '+8', 'fk:items', 'census', 'delete:items', 'insert:items', 'delete:group_permission', 'insert:group_permission', '-8', '-3'], $db->events);
        self::assertSame('group_permission uses MYISAM', SampleDataStore::engineList(['group_permission' => 'MYISAM']));
    }

    public function testAFailureWithoutATransactionIsReportedAsNotRolledBack(): void
    {
        $db = new ImportDatabase();
        $db->engines = ['test_group_permission' => 'MyISAM'];
        $db->failInsertInto = 'group_permission';
        $this->fixture('items', [['id' => 1, 'title' => 'One']]);
        $this->fixture('group_permission', [self::GRANT]);
        try {
            (new SampleDataStore($db, 2, ['items']))->load($this->directory, new ImportPermissionHandler($db));
            self::fail('A failed insert must be reported.');
        } catch (\RuntimeException $e) {
            self::assertSame(
                'Sample replacement failed and could not be rolled back, because group_permission uses MYISAM. '
                . 'These tables may be partly replaced: items, group_permission. Restore them from your backup. '
                . 'Cause: Unable to insert into group_permission.',
                $e->getMessage(),
            );
        }
        self::assertNotContains('rollback', $db->events);
    }

    public function testAFailureInATransactionIsRolledBack(): void
    {
        $db = new ImportDatabase();
        $db->failInsertInto = 'group_permission';
        $this->fixture('items', [['id' => 1, 'title' => 'One']]);
        $this->fixture('group_permission', [self::GRANT]);
        try {
            (new SampleDataStore($db, 2, ['items']))->load($this->directory, new ImportPermissionHandler($db));
            self::fail('A failed insert must be reported.');
        } catch (\RuntimeException $e) {
            self::assertSame('Sample replacement failed and was rolled back; no table was changed. Cause: Unable to insert into group_permission.', $e->getMessage());
        }
        self::assertSame('rollback', $db->events[array_key_last($db->events) - 2]);
    }

    /** The whole message is compared: a recovery warning put in front of it must fail the test. */
    #[\PHPUnit\Framework\Attributes\TestWith(['MyISAM', []])]
    #[\PHPUnit\Framework\Attributes\TestWith(['InnoDB', ['start', 'fk:items', 'rollback']])]
    public function testARefusalBeforeTheFirstWriteKeepsItsOwnMessage(string $engine, array $events): void
    {
        $db = new ImportDatabase();
        $db->engines = ['test_items' => $engine];
        $this->fixture('items', [['id' => 1, 'unknown' => 'One']]);
        try {
            (new SampleDataStore($db, 2, ['items']))->load($this->directory, new ImportPermissionHandler($db));
            self::fail('An unknown column must stop the import.');
        } catch (\RuntimeException $e) {
            self::assertSame('Unknown column in items.', $e->getMessage());
        }
        self::assertSame($events, $db->events);
    }

    /** @return iterable<string, array{0: list<mixed>|string, 1: int}> */
    public static function permissionFilesWithoutAValidGrant(): iterable
    {
        yield 'no rows' => [[], 0];
        yield 'an empty file' => ['', 0];
        yield 'only invalid rows' => [[
            ['gperm_itemid' => 9, 'gperm_groupid' => 0, 'gperm_name' => 'read'],
            self::GRANT + ['unknown_column' => 1],
            ['gperm_itemid' => 8, 'gperm_groupid' => 70000, 'gperm_name' => 'read'],
        ], 3];
    }

    /** @param list<mixed>|string $rows a list of rows, or the raw content of the file */
    #[\PHPUnit\Framework\Attributes\DataProvider('permissionFilesWithoutAValidGrant')]
    public function testAPermissionFileWithoutAValidGrantLeavesTheGrantsAlone(array|string $rows, int $skipped): void
    {
        $db = new ImportDatabase();
        $this->fixture('items', [['id' => 1, 'title' => 'One']]);
        if (is_string($rows)) {
            file_put_contents($this->directory . '/group_permission.yml', $rows);
        } else {
            $this->fixture('group_permission', $rows);
        }
        $store = new SampleDataStore($db, 2, ['items']);
        // The tables are imported in their transaction; no item is locked, no grant deleted or written.
        self::assertSame(self::expected(['items'], 'empty', $skipped), $store->load($this->directory, new ImportPermissionHandler($db)));
        self::assertSame(['start', 'fk:items', 'delete:items', 'insert:items', 'commit'], $db->events);
    }

    public function testAPermissionRowWithAnUnknownColumnOrAValueOutOfRangeIsSkipped(): void
    {
        $db = new ImportDatabase();
        $this->fixture('group_permission', [
            self::GRANT + ['unknown_column' => 1],
            ['gperm_itemid' => 8, 'gperm_groupid' => 65536, 'gperm_name' => 'read'],
            ['gperm_itemid' => 16777216, 'gperm_groupid' => 2, 'gperm_name' => 'read'],
            ['gperm_itemid' => 8, 'gperm_groupid' => 2, 'gperm_name' => str_repeat('n', 51)],
            ['gperm_itemid' => 8, 'gperm_groupid' => 2, 'gperm_name' => 'read', 'gperm_modid' => 16777216],
            ['gperm_itemid' => 8, 'gperm_groupid' => 2, 'gperm_name' => 'read', 'gperm_modid' => null],
            self::GRANT + ['gperm_id' => 'not even a number'],
            ['gperm_itemid' => 16777215, 'gperm_groupid' => 65535, 'gperm_name' => str_repeat('ü', 50)],
        ]);
        $store = new SampleDataStore($db, 2, []);
        self::assertSame(self::expected(['group_permission'], 'replaced', 6), $store->load($this->directory, new ImportPermissionHandler($db)));
        // gperm_id is dropped before the check; the largest values that fit are kept.
        self::assertSame([
            "INSERT INTO `test_group_permission` (`gperm_itemid`, `gperm_groupid`, `gperm_name`, `gperm_modid`) VALUES ('8', '2', 'read', '2')",
            "INSERT INTO `test_group_permission` (`gperm_itemid`, `gperm_groupid`, `gperm_name`, `gperm_modid`) VALUES ('16777215', '65535', '" . str_repeat('ü', 50) . "', '2')",
        ], $db->inserts);
        self::assertNotContains('rollback', $db->events);
    }

    public function testRowsKeyedByAnyIntegersAndAManifestWithKeysAreTakenByValue(): void
    {
        $db = new ImportDatabase();
        $this->fixture('items', [7 => ['id' => 7, 'title' => 'Seven'], 2 => ['id' => 2, 'title' => 'Two']]);
        $this->fixture('group_permission', [5 => self::GRANT, 9 => array_replace(self::GRANT, ['gperm_groupid' => 3])]);
        $store = new SampleDataStore($db, 2, ['items' => 'items']);
        self::assertSame(self::expected(['items', 'group_permission'], 'replaced'), $store->load($this->directory, new ImportPermissionHandler($db)));
        self::assertSame([
            "INSERT INTO `test_items` (`id`, `title`) VALUES ('7', 'Seven')",
            "INSERT INTO `test_items` (`id`, `title`) VALUES ('2', 'Two')",
            "INSERT INTO `test_group_permission` (`gperm_itemid`, `gperm_groupid`, `gperm_name`, `gperm_modid`) VALUES ('8', '2', 'read', '2')",
            "INSERT INTO `test_group_permission` (`gperm_itemid`, `gperm_groupid`, `gperm_name`, `gperm_modid`) VALUES ('8', '3', 'read', '2')",
        ], $db->inserts);
        self::assertSame(self::outcome(), (new SampleDataStore(new ImportDatabase(), 2, ['first' => 'items']))->clear());
    }

    public function testAFixtureKeyedByNamesIsRefused(): void
    {
        $db = new ImportDatabase();
        $this->fixture('items', ['one' => ['id' => 1, 'title' => 'One']]);
        try {
            (new SampleDataStore($db, 2, ['items']))->load($this->directory, new ImportPermissionHandler($db));
            self::fail('A fixture that is not a list of rows must stop the import.');
        } catch (\RuntimeException $e) {
            self::assertSame('Invalid sample fixture for items. Use [] for an empty table.', $e->getMessage());
        }
        self::assertSame([], $db->events);
    }

    public function testClearingATableThatIsNotInnoDbNamesIt(): void
    {
        $db = new ImportDatabase();
        $db->engines = ['test_items' => 'MyISAM'];
        self::assertSame(self::outcome(['items' => 'MYISAM']), (new SampleDataStore($db, 2, ['items']))->clear());
        self::assertSame(['delete:items'], $db->events);

        $db = new ImportDatabase();
        self::assertSame(self::outcome(), (new SampleDataStore($db, 2, ['items']))->clear());
        self::assertSame(['start', 'fk:items', 'delete:items', 'commit'], $db->events);
    }

    public function testCoreAdapterUsesTheInjectedHandlersConnection(): void
    {
        $db = new ImportDatabase();
        $gateway = new XoopsPermissionGateway(new ImportPermissionHandler($db));
        $permissions = new ItemPermission(2, $gateway);
        self::assertSame(GroupPermissionSynchronizer::UNCHANGED, $permissions->replaceWithOutcome('read', 3, []));
        self::assertTrue($permissions->replace('read', 3, []));
        self::assertSame(['+3', '-3', '+3', '-3'], $db->events);
    }
}

final readonly class ImportPermissionHandler
{
    public function __construct(public ImportDatabase $db) {}
    public function deleteByModule(): bool { return true; }
    public function addRight(): bool { return true; }
    public function getGroupIds(): array { return []; }
    public function getItemIds(): array { return []; }
    public function checkRight(): bool { return false; }
}

final class ImportDatabase
{
    public array $events = [];
    /** @var list<string> */
    public array $inserts = [];
    public bool $changed = false;
    public bool $refuse = false;
    /** @var array<string, string> prefixed table => engine; InnoDB when not listed */
    public array $engines = [];
    public string $failInsertInto = '';
    /** @var list<string> queries containing one of these fail, as for an account without the privilege */
    public array $denied = [];
    /** @var array<string, string> prefixed table => a child table whose foreign key cascades on delete */
    public array $cascades = [];
    /** the referential-constraints query succeeds, but fetching its row fails */
    public bool $failFetch = false;

    public function prefix(string $name): string { return 'test_' . $name; }
    public function quote(string $value): string { return "'" . $value . "'"; }
    public function getServerVersion(): string { return '10.11-MariaDB'; }
    public function freeRecordSet(object $result): void {}
    public function fetchArray(object $result): ?array { return array_shift($result->rows); }

    public function exec(string $sql): bool
    {
        $table = preg_match('/`test_(\w+)`/', $sql, $m) ? $m[1] : '';
        $verb = strtolower(explode(' ', $sql)[0]);
        if ($verb === 'start') {
            $this->events[] = 'start';
        } elseif (in_array($verb, ['commit', 'rollback'], true)) {
            $this->events[] = $verb;
        } elseif (in_array($verb, ['delete', 'insert'], true)) {
            $this->events[] = "$verb:$table";
            if ($verb === 'insert') {
                $this->inserts[] = $sql;
                return $table !== $this->failInsertInto;
            }
        }
        return true;
    }

    public function query(string $sql): object|false
    {
        foreach ($this->denied as $marker) {
            if (str_contains($sql, $marker)) {
                return false;
            }
        }
        $rows = [];
        if (str_contains($sql, 'GET_LOCK') || str_contains($sql, 'RELEASE_LOCK')) {
            $item = str_contains($sql, hash('sha256', 'test_group_permission:2:3')) ? 3 : 8;
            $acquire = str_contains($sql, 'GET_LOCK');
            $this->events[] = ($acquire ? '+' : '-') . $item;
            $rows[] = ['acquired' => !($acquire && $item === 8 && $this->refuse) ? 1 : 0];
        } elseif (str_starts_with($sql, 'SELECT gperm_itemid FROM')) {
            $rows[] = ['gperm_itemid' => '3'];
            if (str_ends_with($sql, 'FOR UPDATE')) {
                $this->events[] = 'census';
                if ($this->changed) {
                    $rows[] = ['gperm_itemid' => '10'];
                }
            }
        } elseif (str_contains($sql, 'SELECT ENGINE')) {
            $table = preg_match("/TABLE_NAME = '(\\w+)'/", $sql, $m) ? $m[1] : '';
            $rows[] = ['ENGINE' => $this->engines[$table] ?? 'InnoDB'];
        } elseif (str_starts_with($sql, 'SHOW TABLE STATUS')) {
            $table = preg_match("/Name = '(\\w+)'/", $sql, $m) ? $m[1] : '';
            $rows[] = ['Name' => $table, 'Engine' => $this->engines[$table] ?? 'InnoDB'];
        } elseif (str_contains($sql, 'parent_name')) {
            $table = preg_match("/'(test_\\w+)'/", $sql, $m) ? $m[1] : '';
            $this->events[] = 'fk:' . substr($table, 5);
            $rows[] = ['parent_name' => $table, 'child_name' => $this->cascades[$table] ?? null];
        } elseif (str_contains($sql, 'REFERENTIAL_CONSTRAINTS')) {
            $table = preg_match("/REFERENCED_TABLE_NAME = '(test_\\w+)'/", $sql, $m) ? $m[1] : '';
            $this->events[] = 'fk-visible:' . substr($table, 5);
            // The query yields one row; a failed fetch yields none.
            if (!$this->failFetch) {
                $rows[] = ['child_name' => $this->cascades[$table] ?? null];
            }
        } elseif (str_starts_with($sql, 'SHOW COLUMNS')) {
            // Types as MariaDB and MySQL 5.7 spell them, and as MySQL 8 does (no display width).
            $columns = [
                'gperm_id' => 'int(10) unsigned', 'gperm_groupid' => 'smallint(5) unsigned',
                'gperm_itemid' => 'mediumint unsigned', 'gperm_modid' => 'mediumint(5) unsigned',
                'gperm_name' => 'varchar(50)', 'id' => 'int unsigned', 'title' => 'varchar(255)',
            ];
            foreach ($columns as $column => $type) {
                $rows[] = ['Field' => $column, 'Type' => $type, 'Null' => $column === 'title' ? 'YES' : 'NO'];
            }
        }
        return (object) ['rows' => $rows];
    }
}
