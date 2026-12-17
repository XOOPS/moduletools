<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Testdata;

use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Testdata\ColumnInfo;
use Xoops\ModuleTools\Testdata\XoopsDbRowWriter;

final class XoopsDbRowWriterTest extends TestCase
{
    public function testReadsColumnsEngineExistingValuesAndWritesRows(): void
    {
        $db = new class {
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
                if (str_starts_with($sql, 'SHOW FULL COLUMNS FROM `xo_items`')) {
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
                if (str_starts_with($sql, 'SELECT `short_url` FROM `xo_items`')) {
                    $this->results[$id] = [['short_url' => 'article-1'], ['short_url' => 'article-2']];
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
        self::assertSame(['article-1', 'article-2'], $writer->fetchColumnValues('items', 'short_url'));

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
