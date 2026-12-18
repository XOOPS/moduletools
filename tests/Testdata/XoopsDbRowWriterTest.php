<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Testdata;

use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Testdata\ColumnInfo;
use Xoops\ModuleTools\Testdata\FieldMap;
use Xoops\ModuleTools\Testdata\GenerationMode;
use Xoops\ModuleTools\Testdata\GenerationRequest;
use Xoops\ModuleTools\Testdata\Generator;
use Xoops\ModuleTools\Testdata\GeneratorException;
use Xoops\ModuleTools\Testdata\XoopsDbRowWriter;

final class XoopsDbRowWriterTest extends TestCase
{
    private function database(): object
    {
        return new class {
            public bool $catalogVisible = true;
            public ?string $child = null;

            public function getServerVersion(): string
            {
                return '8.4';
            }

            /** @var list<string> */
            public array $executed = [];

            /** @var list<string> */
            public array $queried = [];

            public int $insertId = 0;

            /** @var array<int, list<array<string, mixed>>> */
            private array $results = [];
            private int $nextHandle = 1;

            public function prefix(string $name): string
            {
                return 'xo_' . $name;
            }

            public function quote(string $value): string
            {
                return "'" . str_replace(["\\", "'"], ["\\\\", "\\'"], $value) . "'";
            }

            public function exec(string $sql): bool
            {
                $this->executed[] = $sql;
                if (str_starts_with($sql, 'INSERT INTO ')) {
                    ++$this->insertId;
                }
                return true;
            }

            public function query(string $sql): int|false
            {
                $this->queried[] = $sql;
                $id = $this->nextHandle++;
                if (str_contains($sql, 'information_schema.INNODB_TABLES')) {
                    if (!$this->catalogVisible) {
                        return false;
                    }
                    $this->results[$id] = [[
                        'parent_name' => 'site/xo_items',
                        'child_name' => str_contains($sql, "'xo_items'") ? $this->child : null,
                    ]];
                    return $id;
                }
                if (str_starts_with($sql, 'SHOW FULL COLUMNS FROM ')) {
                    $this->results[$id] = [
                        ['Field' => 'id', 'Type' => 'int unsigned', 'Null' => 'NO', 'Default' => null, 'Extra' => 'auto_increment'],
                        ['Field' => 'title', 'Type' => 'varchar(80)', 'Null' => 'NO', 'Default' => null, 'Extra' => ''],
                        ['Field' => 'active', 'Type' => 'tinyint(1) unsigned', 'Null' => 'NO', 'Default' => '1', 'Extra' => ''],
                    ];
                    return $id;
                }
                if (str_contains($sql, 'information_schema.TABLES')) {
                    $this->results[$id] = [['ENGINE' => 'InnoDB']];
                    return $id;
                }
                if (str_starts_with($sql, 'SELECT EXISTS(')) {
                    $this->results[$id] = [['c0' => '1', 'c1' => 1, 'c2' => '0']];
                    return $id;
                }
                $this->results[$id] = [];
                return $id;
            }

            public function fetchArray(int $handle): array|false
            {
                if (!isset($this->results[$handle]) || [] === $this->results[$handle]) {
                    return false;
                }
                return array_shift($this->results[$handle]);
            }

            public function freeRecordSet(int $handle): void
            {
                unset($this->results[$handle]);
            }

            public function getInsertId(): int
            {
                return $this->insertId;
            }

            public function errno(): int
            {
                return 0;
            }
        };
    }

    public function testDirectReplaceChecksEveryTargetBeforeAnyDelete(): void
    {
        $map = FieldMap::fromYaml(<<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: items
    key: id
    rows: count
    fields: {title: example}
  - {name: detail, rows: empty}
YAML);
        $request = new GenerationRequest('demo', 1, 'english', GenerationMode::Replace);

        foreach ([true, false] as $visible) {
            $db = $this->database();
            $db->catalogVisible = $visible;
            $db->child = 'other/unmapped';
            try {
                (new Generator(new XoopsDbRowWriter($db)))->generate($map, $request);
                self::fail('A direct replacement must require verified cascade safety.');
            } catch (GeneratorException $error) {
                self::assertStringContainsString($visible ? 'other/unmapped' : 'PROCESS', $error->getMessage());
                self::assertDoesNotMatchRegularExpression('/DELETE|INSERT/', implode(' ', $db->executed));
            }
        }

        $db = $this->database();
        $result = (new Generator(new XoopsDbRowWriter($db)))->generate($map, $request);
        self::assertSame(['detail', 'items'], $result->clearedTables);
    }

    public function testCandidateChecksUseColumnEqualityAndRequireEveryAnswer(): void
    {
        $db = $this->database();
        $writer = new XoopsDbRowWriter($db);
        self::assertSame(['a-3'], $writer->availableValues('items', 'title', ['a-1', 'a-2', 'a-3']));
        self::assertSame(
            "SELECT EXISTS(SELECT 1 FROM `xo_items` WHERE `title` = 'a-1') AS c0, "
            . "EXISTS(SELECT 1 FROM `xo_items` WHERE `title` = 'a-2') AS c1, "
            . "EXISTS(SELECT 1 FROM `xo_items` WHERE `title` = 'a-3') AS c2",
            $db->queried[0],
        );
        $this->expectException(GeneratorException::class);
        $writer->availableValues('items', 'title', ['a-1', 'a-2', 'a-3', 'a-4']);
    }

    public function testReadsColumnsEngineExistingValuesAndWritesRows(): void
    {
        $db = $this->database();
        $writer = new XoopsDbRowWriter($db);

        $columns = $writer->getTableColumns('items');
        self::assertCount(3, $columns);
        self::assertInstanceOf(ColumnInfo::class, $columns['title']);
        self::assertTrue($columns['id']->autoIncrement);
        self::assertTrue($columns['title']->required);
        self::assertSame(80, $columns['title']->maxLength);
        self::assertSame(0, $columns['active']->intMin);
        self::assertSame(255, $columns['active']->intMax);

        self::assertSame('INNODB', $writer->getStorageEngine('items'));
        self::assertSame(['article-3'], $writer->availableValues('items', 'short_url', ['article-1', 'article-2', 'article-3']));

        $writer->beginTransaction();
        $writer->clearTable('items');
        $newId = $writer->insertRow('items', [
            'title'  => "A's article",
            'active' => true,
            'notes'  => null,
        ]);
        $writer->commit();
        $writer->beginTransaction();
        self::assertTrue($writer->rollBack());

        self::assertSame(1, $newId);
        self::assertSame([
            'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ',
            'START TRANSACTION',
            'DELETE FROM `xo_items`',
            "INSERT INTO `xo_items` (`title`, `active`, `notes`) VALUES ('A\\'s article', '1', NULL)",
            'COMMIT AND NO CHAIN NO RELEASE',
            'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ',
            'START TRANSACTION',
            'ROLLBACK AND NO CHAIN NO RELEASE',
        ], $db->executed);
    }
}
