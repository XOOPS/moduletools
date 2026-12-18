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

        self::assertSame('COMMIT AND NO CHAIN NO RELEASE', $db->completion);
        self::assertSame('DELETE FROM `test_group_permission` WHERE gperm_modid = 2 AND gperm_itemid IN (3,8)', $db->lastDelete);
        self::assertStringContainsString('DATABASE()', $db->lockQuery);
        $db->events = [];
        $db->changed = true;
        try {
            $store->load($this->directory, $handler);
            self::fail('A newly observed item requires a retry.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('changed', $e->getMessage());
        }
        self::assertSame(['+3', '+8', 'start', 'fk:group_permission', 'census', 'rollback', '-8', '-3'], $db->events);
        self::assertSame('ROLLBACK AND NO CHAIN NO RELEASE', $db->completion);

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
        // Count invalid rows, but do not touch permissions from either source.
        self::assertSame(self::expected(['items'], 'mixed', 1), $store->load($this->directory, new ImportPermissionHandler($db)));
        self::assertSame(['start', 'fk:items', 'delete:items', 'insert:items', 'commit'], $db->events);
        self::assertSame(["INSERT INTO `test_items` (`id`, `title`) VALUES ('1', 'One')"], $db->inserts);
    }

    public function testWithoutTheInnoDbCatalogTheVisibleReferentialConstraintsAreRead(): void
    {
        $db = new ImportDatabase();
        $db->denied = ['INNODB_'];
        $this->fixture('items', [['id' => 1, 'title' => 'One']]);
        self::assertSame(self::expected(['items'], 'absent', 0, [], ['items']), (new SampleDataStore($db, 2, ['items']))->load($this->directory, new ImportPermissionHandler($db)));
        self::assertSame(['start', 'fk-visible:items', 'delete:items', 'insert:items', 'commit'], $db->events);
    }

    public function testClearReportsAnInconclusiveFallback(): void
    {
        $db = new ImportDatabase();
        $db->denied = ['INNODB_'];
        $store = new SampleDataStore($db, 2, ['items']);
        self::assertSame(self::outcome([], ['items']), $store->clear());
    }

    public function testModuleLockCoversWholeImportAndReleasesOnFailure(): void
    {
        $db = new ImportDatabase();
        $store = new SampleDataStore($db, 2, ['items']);
        $this->fixture('items', [['id' => 42]]);
        try {
            $store->withModuleLock(function () use ($db, $store): void {
                self::assertSame(['acquire'], $db->sampleLocks);
                $store->loadLocked($this->directory, new ImportPermissionHandler($db));
                self::assertSame(['acquire'], $db->sampleLocks);
                throw new \RuntimeException('stop');
            });
        } catch (\RuntimeException $failure) {
            self::assertSame('stop', $failure->getMessage());
        }
        self::assertSame(['acquire', 'release'], $db->sampleLocks);
    }

    public function testUploadFailureStopsBothEnginesBeforeTheFirstDelete(): void
    {
        $this->fixture('items', [['id' => 1]]);
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            $db = new ImportDatabase();
            $db->engines = ['test_items' => $engine];
            $store = new SampleDataStore($db, 2, ['items']);
            $copy = static function () use ($db): void {
                self::assertSame(['acquire'], $db->sampleLocks);
                throw new \RuntimeException('Copy interrupted');
            };
            try {
                $store->withModuleLock(fn () => $store->loadLocked($this->directory, new ImportPermissionHandler($db), $copy));
                self::fail('An incomplete upload must prevent replacement.');
            } catch (\RuntimeException $error) {
                self::assertSame('Copy interrupted', $error->getMessage());
            }
            self::assertSame('InnoDB' === $engine ? ['start', 'fk:items', 'rollback'] : [], $db->events);
            self::assertSame(['acquire', 'release'], $db->sampleLocks);
        }
    }

    public function testLostLockAnswerReleasesWithoutWriting(): void
    {
        $db = new ImportDatabase();
        $db->lostAnswer = true;
        try {
            (new SampleDataStore($db, 2, ['items']))->clear();
            self::fail('An unreadable lock answer must stop the replacement.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('lock', $error->getMessage());
        }
        self::assertSame([], $db->events);
        self::assertSame(['acquire', 'release'], $db->sampleLocks);
    }

    public function testUncertainAcquisitionReleasesOnlyOurOwnLock(): void
    {
        foreach (['false', 'throw', 'held'] as $case) {
            $db = new ImportDatabase();
            $db->lockFailure = $case;
            try {
                (new SampleDataStore($db, 2, ['items']))->clear();
                self::fail('An uncertain lock must refuse writes.');
            } catch (\RuntimeException $error) {
                self::assertStringContainsString('lock', $error->getMessage());
            }
            self::assertSame([], $db->events);
            self::assertSame('held' === $case ? [] : ['acquire', 'release'], $db->sampleLocks);
        }
    }

    public function testBusyModuleRefusesBothWritersBeforeDeletion(): void
    {
        $db = new ImportDatabase();
        $db->engines = ['test_items' => 'MyISAM'];
        $db->sampleBusy = true;
        $store = new SampleDataStore($db, 2, ['items']);
        $this->fixture('items', [['id' => 1, 'title' => 'One']]);
        foreach (['load', 'clear'] as $action) {
            try {
                $action === 'load' ? $store->load($this->directory, new ImportPermissionHandler($db)) : $store->clear();
                self::fail('Concurrent replacement must wait or fail.');
            } catch (\RuntimeException $error) {
                self::assertStringContainsString('lock', $error->getMessage());
            }
        }
        self::assertSame([], $db->events);
        self::assertSame(['acquire', 'acquire'], $db->sampleLocks);
        $db->sampleBusy = false;
        $store->clear();
        self::assertSame(['acquire', 'acquire', 'acquire', 'release'], $db->sampleLocks);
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
                self::assertSame('Linked sample fixture for items.', $e->getMessage());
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
                self::assertSame('Linked sample data directories are not permitted.', $e->getMessage());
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
        self::assertSame(['acquire', 'release'], $db->sampleLocks);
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
            self::assertSame('Sample replacement failed and its transaction was rolled back. Cause: Unable to insert into group_permission.', $e->getMessage());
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

    public function testARollbackThatThrowsIsReportedAsUnconfirmed(): void
    {
        $db = new ImportDatabase();
        $db->failInsertInto = 'items';
        $db->rollbackThrows = true;
        $this->fixture('items', [['id' => 1, 'title' => 'One']]);
        try {
            (new SampleDataStore($db, 2, ['items']))->load($this->directory, new ImportPermissionHandler($db));
            self::fail('A failed insert must be reported.');
        } catch (\RuntimeException $e) {
            self::assertSame('Unable to confirm rollback. Verify the tables against the backup: items', $e->getMessage());
            self::assertSame('Unable to insert into items.', $e->getPrevious()?->getMessage());
        }
    }

    public function testNullInARequiredColumnIsRefusedBeforeTheFirstWrite(): void
    {
        $db = new ImportDatabase();
        $db->engines = ['test_items' => 'MyISAM'];
        // MySQL fills in an AUTO_INCREMENT column written as NULL; title allows NULL.
        $this->fixture('items', [['id' => null, 'title' => null, 'body' => 'x']]);
        $store = new SampleDataStore($db, 2, ['items']);
        $store->load($this->directory, new ImportPermissionHandler($db));
        self::assertSame(['delete:items', 'insert:items'], $db->events);

        // A NOT NULL TIMESTAMP (explicit_defaults_for_timestamp) refuses NULL too.
        foreach (['body', 'created'] as $column) {
            $db->events = [];
            $this->fixture('items', [['id' => 1, 'title' => 'One', 'body' => 'x'], ['id' => 2, 'body' => 'y', $column => null]]);
            try {
                $store->load($this->directory, new ImportPermissionHandler($db));
                self::fail("NULL in the NOT NULL column $column must be refused.");
            } catch (\RuntimeException $e) {
                self::assertSame("NULL in the required column $column of items. No sample rows were modified.", $e->getMessage());
            }
            self::assertSame([], $db->events);
        }
    }

    public function testAGeneratedColumnIsRefusedBeforeTheFirstWrite(): void
    {
        $db = new ImportDatabase();
        $db->engines = ['test_items' => 'MyISAM'];
        // MySQL refuses any value written to a generated column; on MyISAM the DELETE would stay.
        foreach (['one', null] as $value) {
            $this->fixture('items', [['id' => 1, 'title' => 'One', 'body' => 'x', 'slug' => $value]]);
            try {
                (new SampleDataStore($db, 2, ['items']))->load($this->directory, new ImportPermissionHandler($db));
                self::fail('A generated column must be refused.');
            } catch (\RuntimeException $e) {
                self::assertSame('The generated column slug of items cannot be written. No sample rows were modified.', $e->getMessage());
            }
            self::assertSame([], $db->events);
        }
    }

    public function testARowWithoutARequiredColumnIsRefusedBeforeTheFirstWrite(): void
    {
        $db = new ImportDatabase();
        $db->engines = ['test_items' => 'MyISAM'];
        // A row may leave out an AUTO_INCREMENT, nullable, generated or defaulted column, and a
        // NOT NULL ENUM without a default (status), which MySQL fills in with its first member.
        $this->fixture('items', [['body' => 'x']]);
        $store = new SampleDataStore($db, 2, ['items']);
        $store->load($this->directory, new ImportPermissionHandler($db));
        self::assertSame(['delete:items', 'insert:items'], $db->events);

        // In strict SQL mode MySQL refuses the INSERT; on MyISAM the DELETE would stay.
        $db->events = [];
        $db->noDefault = ['body'];
        $this->fixture('items', [['id' => 1, 'title' => 'One', 'body' => 'x'], ['id' => 2, 'title' => 'Two']]);
        try {
            $store->load($this->directory, new ImportPermissionHandler($db));
            self::fail('A row without a NOT NULL column that has no default must be refused.');
        } catch (\RuntimeException $e) {
            self::assertSame('The required column body of items is missing from a row. No sample rows were modified.', $e->getMessage());
        }
        self::assertSame([], $db->events);
    }

    public function testAGrantWithoutARequiredColumnIsSkippedAndCounted(): void
    {
        $db = new ImportDatabase();
        // gperm_modid is filled in for every grant, so it may be left out even without a default.
        $db->noDefault = ['body', 'gperm_modid'];
        $this->fixture('group_permission', [self::GRANT + ['body' => 'x'], array_replace(self::GRANT, ['gperm_groupid' => 3])]);
        $store = new SampleDataStore($db, 2, []);
        self::assertSame(self::expected(['group_permission'], 'replaced', 1), $store->load($this->directory, new ImportPermissionHandler($db)));
        self::assertSame(
            ["INSERT INTO `test_group_permission` (`gperm_itemid`, `gperm_groupid`, `gperm_name`, `body`, `gperm_modid`) VALUES ('8', '2', 'read', 'x', '2')"],
            $db->inserts,
        );
    }

    public function testAGrantWithoutASourceModuleJoinsTheGrantsOfOneSourceModule(): void
    {
        $db = new ImportDatabase();
        // A grant without gperm_modid names no source module, so the fixture is not mixed.
        $this->fixture('group_permission', [self::GRANT, array_replace(self::GRANT, ['gperm_groupid' => 3, 'gperm_modid' => 4])]);
        $store = new SampleDataStore($db, 2, []);
        self::assertSame(self::expected(['group_permission'], 'replaced'), $store->load($this->directory, new ImportPermissionHandler($db)));
        self::assertSame([
            "INSERT INTO `test_group_permission` (`gperm_itemid`, `gperm_groupid`, `gperm_name`, `gperm_modid`) VALUES ('8', '2', 'read', '2')",
            "INSERT INTO `test_group_permission` (`gperm_itemid`, `gperm_groupid`, `gperm_name`, `gperm_modid`) VALUES ('8', '3', 'read', '2')",
        ], $db->inserts);
    }

    public function testColumnsThatCannotBeReadCompletelyStopTheImport(): void
    {
        $db = new ImportDatabase();
        $db->failColumnsFetch = true;
        $this->fixture('items', [['id' => 1, 'title' => 'One']]);
        try {
            (new SampleDataStore($db, 2, ['items']))->load($this->directory, new ImportPermissionHandler($db));
            self::fail('A failed column read must stop the import.');
        } catch (\RuntimeException $e) {
            self::assertSame('Failed while reading columns for items.', $e->getMessage());
        }
        self::assertNotContains('delete:items', $db->events);
    }

    /** A name PHP turns into an integer array key would reach storageEngine() as an int. */
    public function testATableNameThatBecomesAnIntegerKeyIsRefused(): void
    {
        try {
            // The constructor refuses it, so clear() is never reached.
            (new SampleDataStore(new ImportDatabase(), 2, ['42']))->clear();
            self::fail('A table name such as 42 must be refused.');
        } catch (\RuntimeException $e) {
            self::assertSame('The module sample-data manifest contains an invalid table.', $e->getMessage());
        }
        // Not a canonical integer, so it stays a string key.
        self::assertSame(self::outcome(), (new SampleDataStore(new ImportDatabase(), 2, ['042']))->clear());
    }

    public function testExportWithoutAVariablePathStopsBeforeAnyWrite(): void
    {
        $db = new ImportDatabase();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('XOOPS_VAR_PATH');
        try {
            (new SampleDataStore($db, 2, ['items']))->export($this->directory);
        } finally {
            self::assertSame([], $db->events);
            self::assertSame(['.', '..'], scandir($this->directory));
        }
    }

    public function testExportCapturesUploadsBeforeTheSnapshotOrReadLocksEnd(): void
    {
        defined('XOOPS_GROUP_ADMIN') || define('XOOPS_GROUP_ADMIN', '1');
        $GLOBALS['xoopsUser'] = new \XoopsUser(false, ['1']);
        $root = $this->directory . '/testdata';
        $dir = $root . '/english';
        mkdir($dir, 0755, true);
        $file = $this->directory . '/photo.txt';
        try {
            foreach (['InnoDB', 'MyISAM'] as $engine) {
                file_put_contents($file, 'original');
                $db = new ImportDatabase();
                $db->engines['test_items'] = $engine;
                $db->uploadToChange = $file;
                $store = new SampleDataStore($db, 2, ['items'], $this->directory);
                $published = $store->export($dir, '', '', ['items' => ['title' => '']]);
                self::assertSame('later', file_get_contents($file));
                self::assertSame('original', file_get_contents($published . '/uploads/photo.txt'), $engine);
            }
        } finally {
            unset($GLOBALS['xoopsUser']);
            \Xoops\Helpers\Utility\Filesystem::deleteDirectory($root);
            \Xoops\Helpers\Utility\Filesystem::deleteDirectory($this->directory . '/data');
            unlink($file);
        }
    }

    public function testAnExportIsPublishedWholeOrLeavesNothing(): void
    {
        $db = new ImportDatabase();
        mkdir($this->directory . '/data');
        $store = new SampleDataStore($db, 2, ['items'], $this->directory);
        $published = $store->export($this->directory);
        try {
            self::assertStringStartsWith($this->directory . '/Exports-', $published);
            self::assertFileExists($published . '/items.yml');
            self::assertFileExists($published . '/group_permission.yml');
            $manifest = json_decode(file_get_contents($published . '/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
            self::assertEquals(['items' => 1, 'group_permission' => 1], $manifest['rows']);
            self::assertSame(basename($this->directory), $manifest['language']);
            self::assertCount(1, glob($this->directory . '/data/moduletools-*.sha256') ?: []);
            self::assertSame([], glob($this->directory . '/.partial-*'));
            self::assertSame(['start', 'read:items', 'read:group_permission', 'rollback'], $db->events, 'read in one snapshot');
            // An import cannot write a generated column or gperm_id, so neither is exported.
            self::assertSame([['id' => '1', 'title' => 'One']], Yaml::read($published . '/items.yml'));
            self::assertSame(
                [['gperm_groupid' => '1', 'gperm_itemid' => '3', 'gperm_modid' => '2', 'gperm_name' => 'view']],
                Yaml::read($published . '/group_permission.yml'),
            );

            // The permission read fails after items.yml was written: the staging folder goes.
            $db->denied = ['FROM `test_group_permission` WHERE'];
            try {
                $store->export($this->directory);
                self::fail('A failed read must fail the export.');
            } catch (\RuntimeException $e) {
                self::assertSame('Unable to export group_permission.', $e->getMessage());
            }
            self::assertSame([], glob($this->directory . '/.partial-*', GLOB_ONLYDIR) ?: [], 'staging removed');
            self::assertCount(1, glob($this->directory . '/Exports-*', GLOB_ONLYDIR) ?: [], 'earlier export kept');
        } finally {
            \Xoops\Helpers\Utility\Filesystem::deleteDirectory($this->directory . '/data');
            $folders = [...(glob($this->directory . '/Exports-*') ?: []), ...(glob($this->directory . '/.partial-*') ?: [])];
            foreach ($folders as $folder) {
                \Xoops\Helpers\Utility\Filesystem::deleteDirectory($folder);
            }
        }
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
    public string $completion = '';
    public string $lastDelete = '';
    public string $lockQuery = '';
    public bool $sampleBusy = false;
    public bool $lostAnswer = false;
    public string $lockFailure = '';
    /** @var list<string> */
    public array $sampleLocks = [];
    /** SHOW COLUMNS returns its first column, then its fetch fails */
    public bool $failColumnsFetch = false;
    /** @var list<string> NOT NULL columns SHOW COLUMNS gives no default */
    public array $noDefault = [];
    /** ROLLBACK throws, as a connection that reports errors as exceptions does */
    public bool $rollbackThrows = false;
    public ?string $uploadToChange = null;
    private int $errorNumber = 0;

    public function prefix(string $name): string { return 'test_' . $name; }
    public function errno(): int { return $this->errorNumber; }
    public function quote(string $value): string { return "'" . $value . "'"; }
    public function getServerVersion(): string { return '10.11-MariaDB'; }
    public function freeRecordSet(object $result): void {}
    public function fetchArray(object $result): ?array { return array_shift($result->rows); }

    public function exec(string $sql): bool
    {
        $table = preg_match('/`test_(\w+)`/', $sql, $m) ? $m[1] : '';
        $verb = strtolower(explode(' ', $sql)[0]);
        if (null !== $this->uploadToChange && ('unlock' === $verb || ('rollback' === $verb && in_array('read:items', $this->events, true)))) {
            file_put_contents($this->uploadToChange, 'later');
        }
        if ($verb === 'start') {
            $this->events[] = 'start';
        } elseif (in_array($verb, ['commit', 'rollback'], true)) {
            $this->completion = $sql;
            $this->events[] = $verb;
            if ($verb === 'rollback' && $this->rollbackThrows) {
                throw new \RuntimeException('Lost connection to the server during ROLLBACK.');
            }
        } elseif (in_array($verb, ['delete', 'insert'], true)) {
            $this->events[] = "$verb:$table";
            if ($verb === 'delete') {
                $this->lastDelete = $sql;
            }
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
        if (str_contains($sql, ' AS already_held')) {
            $rows[] = ['already_held' => (int) ('held' === $this->lockFailure)];
        } elseif (str_contains($sql, ' AS sample_lock')) {
            $acquire = str_contains($sql, 'GET_LOCK');
            $this->lockQuery = $sql;
            $this->sampleLocks[] = $acquire ? 'acquire' : 'release';
            if ($acquire && 'throw' === $this->lockFailure) {
                throw new \RuntimeException('Query answer lost.');
            }
            if ($acquire && 'false' === $this->lockFailure) {
                return false;
            }
            if (!$acquire || !$this->lostAnswer) {
                $rows[] = ['sample_lock' => $acquire && $this->sampleBusy ? 0 : 1];
            }
        } elseif (str_contains($sql, 'GET_LOCK') || str_contains($sql, 'RELEASE_LOCK')) {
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
        } elseif (str_starts_with($sql, 'SELECT * FROM') && !str_contains($sql, 'LIMIT 0')) {
            // An export read; items has a generated column (slug), the grants their gperm_id.
            $table = preg_match('/FROM `test_(\w+)`/', $sql, $m) ? $m[1] : '';
            $this->events[] = "read:$table";
            $rows[] = $table === 'items'
                ? ['id' => '1', 'title' => null === $this->uploadToChange ? 'One' : basename($this->uploadToChange), 'slug' => 'one']
                : ['gperm_id' => '5', 'gperm_groupid' => '1', 'gperm_itemid' => '3', 'gperm_modid' => '2', 'gperm_name' => 'view'];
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
                'body' => 'text', 'created' => 'timestamp', 'slug' => 'varchar(64)',
                'status' => "enum('draft','published')",
            ];
            $extra = ['gperm_id' => 'auto_increment', 'id' => 'auto_increment', 'slug' => 'STORED GENERATED'];
            // SHOW COLUMNS gives Default NULL for a column without a default.
            $defaults = [
                'gperm_groupid' => '0', 'gperm_itemid' => '0', 'gperm_modid' => '0', 'gperm_name' => '',
                'body' => '', 'created' => 'current_timestamp()',
            ];
            foreach ($columns as $column => $type) {
                $rows[] = [
                    'Field' => $column, 'Type' => $type, 'Null' => $column === 'title' ? 'YES' : 'NO',
                    'Default' => in_array($column, $this->noDefault, true) ? null : $defaults[$column] ?? null,
                    'Extra' => $extra[$column] ?? '',
                ];
            }
            if ($this->failColumnsFetch) {
                $rows = array_slice($rows, 0, 1);
                $this->errorNumber = 2013;
            }
        }
        return (object) ['rows' => $rows];
    }
}
