<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Common\TestdataSample;

/**
 * @category  Test
 * @package   ModuleTools
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class SampleForeignKeyTest extends TestCase
{
    private static string $databaseClass;

    public static function selectFixtureDatabase(array $arguments): void
    {
        $arguments[0] = self::$databaseClass;
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPublicClearRefusesACascadeButNotUnreadableCatalog(): void
    {
        require_once XOOPS_ROOT_PATH . '/kernel/user.php';

        $fixture = new class extends \XoopsTestStubDatabase {
            public array $writes = [];
            public ?array $foreignKeyRow = null;

            public function exec(string $sql): bool
            {
                $this->writes[] = $sql;
                return true;
            }
            public function queryF($sql, $limit = 0, $start = 0)
            {
                $this->writes[] = (string) $sql;
                return false;
            }
            public function query(string $sql, ?int $limit = null, ?int $start = null): string
            {
                return $sql;
            }
            public function getServerVersion(): string
            {
                return '10.11-MariaDB';
            }
            public function fetchArray($result): ?array
            {
                if (str_contains($result, ' AS already_held')) {
                    return ['already_held' => 0];
                }
                if (str_contains($result, ' AS sample_lock')) {
                    return ['sample_lock' => 1];
                }
                if (str_starts_with($result, 'SHOW COLUMNS')) {
                    return null;
                }
                return str_contains($result, 'SELECT ENGINE') ? ['ENGINE' => 'InnoDB'] : $this->foreignKeyRow;
            }
        };
        self::$databaseClass = $fixture::class;
        // Replace the core bootstrap's database fixture before its factory runs.
        $preload = \XoopsPreload::getInstance();
        $registry = new \ReflectionProperty($preload, '_events');
        $events = $registry->getValue($preload);
        $events['coreclassdatabasedatabasefactoryconnection'][] = [
            'class_name' => self::class,
            'method' => 'selectFixtureDatabase',
        ];
        $registry->setValue($preload, $events);
        $db = \XoopsDatabaseFactory::getDatabaseConnection();

        $module = new \XoopsModule();
        $module->setVar('dirname', 'sample');
        $module->setVar('mid', 1);
        $module->setInfo('tables', ['items']);
        $helper = new class ($module) {
            public string $message = '';

            public function __construct(private readonly \XoopsModule $module)
            {
            }

            public function dirname(): string
            {
                return 'sample';
            }

            public function getModule(): \XoopsModule
            {
                return $this->module;
            }

            public function loadLanguage(string $name): bool
            {
                return true;
            }

            public function path(string $path): string
            {
                return __DIR__ . '/' . $path;
            }

            public function redirect(string $path, int $delay, string $message): void
            {
                $this->message = $message;
            }
        };
        $GLOBALS['xoopsSecurity'] = new class {
            public function check(): bool
            {
                return true;
            }
        };
        $GLOBALS['xoopsUserIsAdmin'] = true;
        $user = $this->createMock(\XoopsUser::class);
        $user->method('isAdmin')->with(1)->willReturn(true);
        $GLOBALS['xoopsUser'] = $user;

        // Behavior, not wording.
        $sample = new TestdataSample($helper);

        // 1. Neither the InnoDB catalog nor the referential constraints can be read: the clear
        //    runs (a missing privilege never refuses) and says the foreign keys were not checked.
        $sample->clearData();
        $writes = self::destructive($db->writes);
        self::assertCount(2, $writes, 'foreign keys unreadable: the table is cleared');
        self::assertStringStartsWith('DELETE FROM', $writes[0]);
        self::assertSame('COMMIT AND NO CHAIN NO RELEASE', $writes[1]);
        self::assertStringContainsString('could not be read', $helper->message);

        // 1b. The catalog does not list the table, and the referential constraints the account
        //     can see answer with their one row, holding no cascading key: cleared, but unverified.
        $db->writes = [];
        $db->foreignKeyRow = ['child_name' => null];
        $sample->clearData();
        self::assertCount(2, self::destructive($db->writes), 'no cascading key visible: the table is cleared');
        self::assertStringContainsString('could not be read', $helper->message);

        // 2. Another table references the fixture table with a cascading key: refuse.
        $db->writes = [];
        $db->foreignKeyRow = ['parent_name' => 'fixture/items', 'child_name' => 'fixture/child'];
        $sample->clearData();
        self::assertSame([], self::destructive($db->writes), 'incoming foreign key: no row may be deleted');
    }

    /** Statements that delete rows or end a transaction with its writes kept. */
    private static function destructive(array $writes): array
    {
        return array_values(preg_grep('/^\s*(DELETE|TRUNCATE|DROP|COMMIT)\b/i', $writes));
    }
}
