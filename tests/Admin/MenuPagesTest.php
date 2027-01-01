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

    public function testAbsoluteLinksIntoTheModuleBecomeShort(): void
    {
        $path = (string) parse_url(XOOPS_URL, PHP_URL_PATH);
        $pages = MenuPages::of($this->module([
            ['title' => 'Home', 'link' => XOOPS_URL . '/modules/demo/admin/index.php', 'absolute' => '1'],
            ['title' => 'Items', 'link' => $path . '/modules/demo/admin/items.php?op=list', 'absolute' => '1'],
            ['title' => 'Site', 'link' => XOOPS_URL . '/modules/demo/list.php', 'absolute' => '1'],
            ['title' => 'Blocks', 'link' => XOOPS_URL . '/modules/system/admin.php?fct=blocksadmin', 'absolute' => '1'],
        ]));

        self::assertSame(
            ['index.php', 'items.php?op=list', '../list.php', XOOPS_URL . '/modules/system/admin.php?fct=blocksadmin'],
            array_column($pages, 'url'),
        );
        self::assertSame('Home', $pages['home']['label']);
        self::assertSame('items', MenuPages::active($pages, 'items.php', ['op' => 'list']));
    }

    public function testModuleWithoutIndexFileStartsWithThePageThatItNames(): void
    {
        $menu = [['title' => 'Main', 'link' => 'admin/main.php'], ['title' => 'Items', 'link' => 'admin/items.php']];

        self::assertSame(
            ['home' => ['label' => 'Main', 'url' => 'main.php', 'kind' => 'home', 'icon' => 'house']],
            array_slice(MenuPages::of($this->module($menu, 'admin/main.php')), 0, 1),
        );
        self::assertSame(['home', 'items'], array_keys(MenuPages::of($this->module($menu, 'admin/main.php'))));
        self::assertSame('index.php', MenuPages::of($this->module($menu))['home']['url']);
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
    private function module(?array $menu, string|false $start = false): \XoopsModule
    {
        return new class ($menu, $start) extends \XoopsModule {
            /** @param list<array<string, string>>|null $menu */
            public function __construct(private readonly ?array $menu, private readonly string|false $start)
            {
            }

            public function getVar(string $key, ?string $format = null): ?string
            {
                return ['dirname' => 'demo', 'name' => 'Demo'][$key] ?? null;
            }

            public function getInfo(?string $name = null): mixed
            {
                return $name === 'adminindex' ? $this->start : false;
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
