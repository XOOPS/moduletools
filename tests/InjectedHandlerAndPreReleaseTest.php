<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xmf\Permissions\GroupPermissionSynchronizer;
use Xoops\ModuleTools\Internal\VersionString;
use Xoops\ModuleTools\Permission\ItemPermission;
use Xoops\ModuleTools\Permission\XoopsPermissionGateway;

/**
 * replaceWithOutcome() replaces through the handler
 * of the gateway the module passed, and takes the item lock on that handler's connection;
 * and a pre-release suffix is dropped only where it ends the version.
 *
 * @category  Test
 * @package   ModuleTools
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class InjectedHandlerAndPreReleaseTest extends TestCase
{
    #[Test]
    public function replaceUsesTheInjectedHandlerAndItsConnection(): void
    {
        $db = new class {
            /** @var list<string> */
            public array $events = [];

            public function prefix(string $name): string { return 'test_' . $name; }
            public function quote(string $value): string { return "'" . $value . "'"; }
            public function freeRecordSet(object $result): void {}
            public function fetchArray(object $result): ?array { return array_shift($result->rows); }

            public function query(string $sql): object
            {
                $rows = [];
                if (str_contains($sql, '_LOCK(')) {
                    $this->events[] = str_contains($sql, 'GET_LOCK') ? 'lock' : 'unlock';
                    $rows[] = ['acquired' => 1];
                }

                return (object) ['rows' => $rows];
            }
        };
        $handler = new class ($db) {
            /** @var list<string> */
            public array $writes = [];

            public function __construct(public readonly object $db) {}
            public function getGroupIds(): array { return [2]; }
            public function getItemIds(): array { return []; }
            public function checkRight(): bool { return false; }
            public function deleteByModule(): bool { $this->writes[] = 'delete'; return true; }
            public function addRight(string $name, int $itemId, int $groupId): bool { $this->writes[] = "add $groupId"; return true; }
        };

        $permissions = new ItemPermission(2, new XoopsPermissionGateway($handler));

        self::assertSame(GroupPermissionSynchronizer::UNCHANGED, $permissions->replaceWithOutcome('read', 3, [2]));
        self::assertSame(GroupPermissionSynchronizer::REPLACED, $permissions->replaceWithOutcome('read', 3, [2, 4]));
        self::assertSame(['lock', 'unlock', 'lock', 'unlock'], $db->events);
        self::assertSame(['add 4', 'delete', 'add 2', 'add 4'], $handler->writes);
    }

    #[Test]
    public function aPreReleaseSuffixIsDroppedOnlyAtTheEnd(): void
    {
        self::assertSame('1.4.0', VersionString::normalize('1.4.0-RC1'));
        self::assertSame('2.0', VersionString::normalize('2.0-beta'));
        self::assertSame('1.0-rc1-hotfix', VersionString::normalize('1.0-rc1-hotfix'));
    }
}
