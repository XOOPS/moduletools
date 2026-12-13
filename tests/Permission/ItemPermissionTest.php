<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Permission;

use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Permission\ItemPermission;
use Xoops\ModuleTools\Permission\PermissionGatewayInterface;

final class ItemPermissionTest extends TestCase
{
    public function testReadsAndWritesPermissionsWithinOneModuleBoundary(): void
    {
        $gateway = new RecordingPermissionGateway();
        $service = new ItemPermission(42, $gateway);

        $gateway->groups = [2, 4];
        $gateway->items  = [7, 9];
        $gateway->right  = true;

        self::assertSame([2, 4], $service->grantedGroups('item_view', 7));
        self::assertSame([7, 9], $service->grantedItems('item_view', [1, 2]));
        self::assertTrue($service->isGranted('item_view', 7, [2]));

        // The item holds group 3: the missing grants come first, then the item is rewritten.
        $gateway->groups = [3];
        self::assertTrue($service->replace('item_view', 7, [2, 4]));
        self::assertSame(
            [
                ['add', 42, 'item_view', 7, 2],
                ['add', 42, 'item_view', 7, 4],
                ['delete', 42, 'item_view', 7],
                ['add', 42, 'item_view', 7, 2],
                ['add', 42, 'item_view', 7, 4],
            ],
            $gateway->writes,
        );
    }

    public function testReplaceWritesNothingWhenTheItemHasTheRequestedGroups(): void
    {
        $gateway = new RecordingPermissionGateway();
        $gateway->groups = [2, 4];
        $service = new ItemPermission(42, $gateway);

        self::assertTrue($service->replace('item_view', 7, [4, 2]));
        self::assertSame([], $gateway->writes);
    }

    public function testAnEmptyOrInvalidGroupListNeverReachesTheGatewayAndIsDenied(): void
    {
        $gateway = new RecordingPermissionGateway();
        $service = new ItemPermission(42, $gateway);

        $gateway->items = [7, 9];
        $gateway->right = true;

        self::assertSame([], $service->grantedItems('item_view', []));
        self::assertSame([], $service->grantedItems('item_view', [0, -1, 'guest']));
        self::assertFalse($service->isGranted('item_view', 7, []));
        self::assertFalse($service->isGranted('item_view', 7, [0]));
        self::assertTrue($service->isGranted('item_view', 7, [0, 3]));
    }

    public function testItemZeroNeedsAnExactGrantNotAGrantOnAnyItem(): void
    {
        // Core checkRight() omits the item filter for id 0: an 'add' grant on item 7 answered true.
        $gateway = new RecordingPermissionGateway();
        $gateway->right = true;
        $service = new ItemPermission(42, $gateway);

        $gateway->groups = [];
        self::assertFalse($service->isGranted('add', 0, [2]));
        $gateway->groups = [2, 4];
        self::assertTrue($service->isGranted('add', 0, [4]));
        self::assertFalse($service->isGranted('add', 0, [3]));
    }

    public function testReplaceRestoresPreviousGrantsWhenAnAddFails(): void
    {
        $gateway = new RecordingPermissionGateway();
        $gateway->groups = [3, 5];
        $gateway->failAddFor = 9;
        $service = new ItemPermission(12, $gateway);

        // Group 8 is granted first; group 9 fails, so the item gets its groups 3 and 5 back.
        self::assertFalse($service->replace('item_view', 7, [8, 9]));
        self::assertSame([
            ['add', 12, 'item_view', 7, 8],
            ['delete', 12, 'item_view', 7],
            ['add', 12, 'item_view', 7, 3],
            ['add', 12, 'item_view', 7, 5],
        ], $gateway->writes);
        self::assertSame([3, 5], $gateway->groups);
    }

    public function testReplaceDeletesNothingWhenTheFailedAddChangedNothing(): void
    {
        $gateway = new RecordingPermissionGateway();
        $gateway->groups = [3, 5];
        $gateway->failAddFor = 8;
        $service = new ItemPermission(12, $gateway);

        // The first add fails and a fresh read still shows groups 3 and 5: they stay untouched.
        self::assertFalse($service->replace('item_view', 7, [8, 9]));
        self::assertSame([], $gateway->writes);
        self::assertSame([3, 5], $gateway->groups);
    }

    public function testRejectsInvalidPermissionNamesAndIdentifiers(): void
    {
        $service = new ItemPermission(42, new RecordingPermissionGateway());

        $this->expectException(\InvalidArgumentException::class);
        $service->replace('../bad', 1, [2]);
    }

    public function testRejectsAPermissionNameWithATrailingNewline(): void
    {
        // PCRE's "$" matches before a final "\n". XMF trims the name for its writes, while this
        // class's own reads (grantedGroups(), isGranted()) pass it to the gateway as given.
        $gateway = new RecordingPermissionGateway();
        $service = new ItemPermission(42, $gateway);

        $this->expectException(\InvalidArgumentException::class);
        try {
            $service->replace("item_view\n", 7, [2]);
        } finally {
            self::assertSame([], $gateway->writes);
        }
    }
}

final class RecordingPermissionGateway implements PermissionGatewayInterface
{
    /** @var list<int> */
    public array $groups = [];
    /** @var list<int> */
    public array $items = [];
    public bool $right = false;
    public ?int $failAddFor = null;
    /** @var list<array<int, int|string>> */
    public array $writes = [];

    public function groupIds(string $name, int $itemId, int $moduleId): array
    {
        return $this->groups;
    }

    public function itemIds(string $name, array $groupIds, int $moduleId): array
    {
        return $this->items;
    }

    public function checkRight(string $name, int $itemId, array $groupIds, int $moduleId): bool
    {
        return $this->right;
    }

    // Writes change what groupIds() reads, as on the real table: the synchronizer reads the
    // grants again after a failed write.
    public function delete(string $name, int $itemId, int $moduleId): bool
    {
        $this->writes[] = ['delete', $moduleId, $name, $itemId];
        $this->groups = [];

        return true;
    }

    public function add(string $name, int $itemId, int $groupId, int $moduleId): bool
    {
        if ($groupId === $this->failAddFor) {
            return false;
        }
        $this->writes[] = ['add', $moduleId, $name, $itemId, $groupId];
        if (!in_array($groupId, $this->groups, true)) {
            $this->groups[] = $groupId;
        }

        return true;
    }
}
