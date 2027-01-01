<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Admin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Admin\MenuPages;

#[CoversClass(MenuPages::class)]
final class MenuPagesTest extends TestCase
{
    public function testTabsComeFromTheMenuOfTheModule(): void
    {
        $pages = MenuPages::of($this->module([
            ['title' => 'Dashboard', 'link' => 'admin/index.php'],
            ['title' => 'Events &amp; <b>dates</b>', 'link' => 'admin/event.php', 'icon' => 'event.png'],
            ['title' => 'New event', 'link' => 'admin/event.php?op=new', 'symbol' => 'plus'],
            ['title' => 'Permissions', 'link' => 'admin/permissions.php'],
            ['title' => 'Site', 'link' => 'list.php'],
            ['title' => 'Nothing'],
        ]));

        self::assertSame(['home', 'event', 'event.php?op=new', 'permissions', 'list'], array_keys($pages));
        self::assertSame(['label' => 'Dashboard', 'url' => 'index.php', 'kind' => 'home', 'icon' => 'house'], $pages['home']);
        self::assertSame('Events & dates', $pages['event']['label']);
        self::assertSame('plus', $pages['event.php?op=new']['icon']);
        self::assertSame(['settings', 'key'], [$pages['permissions']['kind'], $pages['permissions']['icon']]);
        self::assertSame('../list.php', $pages['list']['url']);
    }

    public function testMenuThatNeedsAPageGivesOnlyTheStartPage(): void
    {
        self::assertSame(['home'], array_keys(MenuPages::of($this->module(null))));
    }

    /** @return iterable<string, array{string, array<array-key, mixed>, ?string}> */
    public static function addresses(): iterable
    {
        yield 'plain' => ['event.php', [], 'event'];
        yield 'names more of the address' => ['event.php', ['op' => 'new', 'id' => '5'], 'new'];
        yield 'another value' => ['event.php', ['op' => 'edit'], 'event'];
        yield 'an array is no match' => ['event.php', ['op' => ['new']], 'event'];
        yield 'page of the site' => ['list.php', [], null];
        yield 'no tab' => ['other.php', [], null];
    }

    /** @param array<array-key, mixed> $query */
    #[DataProvider('addresses')]
    public function testTabOfAnAddress(string $script, array $query, ?string $tab): void
    {
        $pages = ['event' => ['url' => 'event.php'], 'new' => ['url' => 'event.php?op=new'], 'list' => ['url' => '../list.php']];

        self::assertSame($tab, MenuPages::active($pages, $script, $query));
    }

    /** @param list<array<string, string>>|null $menu null for a menu that stops */
    private function module(?array $menu): \XoopsModule
    {
        return new class ($menu) extends \XoopsModule {
            /** @param list<array<string, string>>|null $menu */
            public function __construct(private readonly ?array $menu)
            {
            }

            public function getVar(string $key, ?string $format = null): ?string
            {
                return ['dirname' => 'demo', 'name' => 'Demo'][$key] ?? null;
            }

            public function getInfo(?string $name = null): mixed
            {
                return false;
            }

            /** @return list<array<string, string>> */
            public function &getAdminMenu(): array
            {
                $menu = $this->menu ?? throw new \Error('Undefined constant _MI_DEMO_HOME');
                return $menu;
            }
        };
    }
}
