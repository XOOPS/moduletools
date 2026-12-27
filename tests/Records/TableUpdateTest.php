<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Records;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Records\TableUpdate;
use Xoops\ModuleTools\Tests\Records\Fixture\TableDatabase;

/** Real databases are checked by tests/Site/update.php of ModuleCreator, with 607 tables. */
#[CoversClass(TableUpdate::class)]
final class TableUpdateTest extends TestCase
{
    private const SQL = "CREATE TABLE `shop_item` (\n    `id` INT NOT NULL AUTO_INCREMENT,\n    `title` VARCHAR(100) NOT NULL DEFAULT 'a, b',\n    PRIMARY KEY (`id`),\n    KEY `title` (`title`)\n) ENGINE=InnoDB;";

    #[Test]
    public function aMissingTableIsCreated(): void
    {
        $db = new TableDatabase();
        $update = new TableUpdate($db);
        $update->run(self::SQL);

        self::assertSame(['shop_item'], $update->created());
        self::assertTrue($update->isComplete());
        self::assertCount(1, $db->statements);
        self::assertStringStartsWith('CREATE TABLE `x_shop_item`', $db->statements[0]);
    }

    #[Test]
    public function onlyWhatIsMissingIsAdded(): void
    {
        $db = new TableDatabase(['id' => ['int(11)', 'NO', null, 'auto_increment']]);
        $update = new TableUpdate($db);
        $update->run(self::SQL);

        self::assertSame([], $update->created());
        self::assertSame([
            "ALTER TABLE `x_shop_item` ADD COLUMN `title` VARCHAR(100) NOT NULL DEFAULT 'a, b' AFTER `id`",
            'ALTER TABLE `x_shop_item` ADD KEY `title` (`title`)',
        ], $db->statements);
    }

    #[Test]
    public function aRenamedColumnTakesItsValuesAlong(): void
    {
        $db = new TableDatabase(['id' => ['int(11)', 'NO', null, 'auto_increment'], 'name' => ['varchar(100)', 'NO', null, '']]);
        $update = new TableUpdate($db);
        $update->run(self::SQL, ['shop_item' => ['title' => ['name']]]);

        self::assertContains('UPDATE `x_shop_item` SET `title` = `name` WHERE `name` IS NOT NULL', $db->statements);
        self::assertContains('ALTER TABLE `x_shop_item` MODIFY `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL', $db->statements);
        self::assertTrue($update->isComplete());
    }

    #[Test]
    public function nothingIsDeletedOrShortenedWithoutAPerson(): void
    {
        $db = new TableDatabase(['id' => ['int(11)', 'NO', null, 'auto_increment'], 'title' => ['varchar(200)', 'NO', '', ''], 'old' => ['int(11)', 'NO', null, '']], ['title']);
        $update = new TableUpdate($db);
        $update->run(self::SQL);

        self::assertSame([], $db->statements);
        self::assertFalse($update->isComplete());
        self::assertCount(2, $update->messages());
        self::assertStringNotContainsString('DROP', implode('', $update->messages()));
    }
}
