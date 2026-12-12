<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xmf\Permissions\GroupPermissionSynchronizer;
use Xoops\ModuleTools\Permission\ItemPermission;
use Xoops\ModuleTools\Permission\PermissionGatewayInterface;

/**
 * ItemPermission::replaceWithOutcome() returns XMF's outcome string
 * (GroupPermissionSynchronizer constants); ModuleTools has no outcome type of its own.
 * replace() keeps its boolean result.
 *
 * @category  Test
 * @package   ModuleTools
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversClass(ItemPermission::class)]
final class ItemPermissionOutcomeTest extends TestCase
{
    /** A gateway that holds grants in memory; add() fails for the group ids in $failAdd. */
    private static function gateway(array $grants, array $failAdd = []): PermissionGatewayInterface
    {
        return new class ($grants, $failAdd) implements PermissionGatewayInterface {
            public function __construct(public array $grants, private readonly array $failAdd)
            {
            }

            public function groupIds(string $name, int $itemId, int $moduleId): array
            {
                return $this->grants;
            }

            public function itemIds(string $name, array $groupIds, int $moduleId): array
            {
                return [];
            }

            public function checkRight(string $name, int $itemId, array $groupIds, int $moduleId): bool
            {
                return false;
            }

            public function delete(string $name, int $itemId, int $moduleId): bool
            {
                $this->grants = [];

                return true;
            }

            public function add(string $name, int $itemId, int $groupId, int $moduleId): bool
            {
                if (in_array($groupId, $this->failAdd, true)) {
                    return false;
                }
                $this->grants[] = $groupId;

                return true;
            }
        };
    }

    #[Test]
    public function theOutcomeIsXmfsString(): void
    {
        $permission = new ItemPermission(3, self::gateway([1]));
        self::assertSame(GroupPermissionSynchronizer::REPLACED, $permission->replaceWithOutcome('view', 9, [2, 3]));
        self::assertSame(GroupPermissionSynchronizer::UNCHANGED, (new ItemPermission(3, self::gateway([2])))->replaceWithOutcome('view', 9, [2]));
    }

    #[Test]
    public function aFailedGrantIsRestoredAndReported(): void
    {
        $gateway = self::gateway([1], [3]);
        self::assertSame(GroupPermissionSynchronizer::RESTORED, (new ItemPermission(3, $gateway))->replaceWithOutcome('view', 9, [2, 3]));
        self::assertSame([1], $gateway->grants);
    }

    #[Test]
    public function replaceKeepsItsBoolean(): void
    {
        self::assertTrue((new ItemPermission(3, self::gateway([1])))->replace('view', 9, [2]));
        self::assertTrue((new ItemPermission(3, self::gateway([2])))->replace('view', 9, [2]));
        self::assertFalse((new ItemPermission(3, self::gateway([1], [2])))->replace('view', 9, [2]));
    }
}
