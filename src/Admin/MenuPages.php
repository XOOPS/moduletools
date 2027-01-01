<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Admin;

/**
 * The tabs of a module that has no admin/workspace.php, made from its admin/menu.php.
 * An entry of the menu can choose its icon with 'symbol', the name of a solid icon of Font Awesome.
 *
 * @phpstan-import-type Page from Workspace
 */
final class MenuPages
{
    private const ENCODING = 'UTF-8';

    /** Pages that most modules have: script => kind of the page, icon of Font Awesome */
    private const KNOWN = [
        'about' => ['tools', 'circle-info'],
        'blocks' => ['tools', 'table-cells-large'],
        'blocksadmin' => ['tools', 'table-cells-large'],
        'categories' => ['list', 'folder'],
        'category' => ['list', 'folder'],
        'comments' => ['list', 'comments'],
        'groupperms' => ['settings', 'key'],
        'items' => ['list', 'file-lines'],
        'migrate' => ['tools', 'database'],
        'myblocksadmin' => ['tools', 'table-cells-large'],
        'permissions' => ['settings', 'key'],
    ];

    /** @return array<string, Page> */
    public static function of(\XoopsModule $module): array
    {
        $dirname = (string) $module->getVar('dirname', 'n');
        \xoops_loadLanguage('modinfo', $dirname);
        \xoops_loadLanguage('admin', 'system');

        $home = self::homeUrl($module, $dirname);
        $pages = ['home' => ['label' => (string) $module->getVar('name', 'n'), 'url' => $home, 'kind' => 'home', 'icon' => 'house']];
        try {
            $menu = $module->getAdminMenu();
        } catch (\Throwable) {
            // The search reads the menus of all modules without a page of theirs, and some menus need one. Each of
            // them can stop in its own way, and a fault in one module must not end the search in all others.
            $menu = [];
        }
        foreach ($menu as $item) {
            $link = (string) ($item['link'] ?? '');
            if ($link === '') {
                continue;
            }
            $label = html_entity_decode(strip_tags((string) ($item['title'] ?? '')), ENT_QUOTES | ENT_HTML5, self::ENCODING);
            $url = self::url($link, $dirname, !empty($item['absolute']));
            if ($url === $home) {
                $pages['home']['label'] = $label;
                continue;
            }
            // The key is the name of the script, so that its tab is marked.
            $script = basename((string) parse_url($url, PHP_URL_PATH), '.php');
            [$kind, $icon] = self::KNOWN[$script] ?? ['list', 'file-lines'];
            $pages[isset($pages[$script]) ? $url : $script] = [
                'label' => $label,
                'url' => $url,
                'kind' => $kind,
                'icon' => (string) ($item['symbol'] ?? $icon),
            ];
        }
        if (!isset($pages['help']) && (string) $module->getInfo('help') !== '') {
            $pages['help'] = ['label' => \_AM_SYSTEM_HELP, 'url' => Workspace::helpUrl($module), 'kind' => 'tools', 'icon' => 'circle-question'];
        }

        return $pages;
    }

    /** admin/index.php, or the page that the module names instead when it has no such file */
    private static function homeUrl(\XoopsModule $module, string $dirname): string
    {
        $named = (string) $module->getInfo('adminindex');

        return str_starts_with($named, 'admin/') && !is_file(XOOPS_ROOT_PATH . '/modules/' . $dirname . '/admin/index.php')
            ? substr($named, 6)
            : 'index.php';
    }

    /** The address as the administration of the module sees it. An absolute link into the module becomes a short one. */
    private static function url(string $link, string $dirname, bool $absolute): string
    {
        if ($absolute) {
            $path = '/modules/' . $dirname . '/';
            foreach ([XOOPS_URL . $path, parse_url(XOOPS_URL, PHP_URL_PATH) . $path] as $base) {
                if (str_starts_with($link, $base)) {
                    return self::url(substr($link, strlen($base)), $dirname, false);
                }
            }

            return $link;
        }

        return str_starts_with($link, 'admin/') ? substr($link, 6) : '../' . $link;
    }

    /**
     * Which tab belongs to this address? Two tabs can lead to one script, for example article.php and
     * article.php?op=new. Then the tab wins that names more of the address.
     *
     * @param array<string, array{url: string}> $pages
     * @param array<array-key, mixed> $query The parameters in the address.
     */
    public static function active(array $pages, string $script, array $query): ?string
    {
        $found = null;
        $most = -1;
        foreach ($pages as $key => $page) {
            // The administration only: ../list.php is a page of the site.
            if ((string) parse_url($page['url'], PHP_URL_PATH) !== $script) {
                continue;
            }
            parse_str((string) parse_url($page['url'], PHP_URL_QUERY), $named);
            if (count($named) <= $most) {
                continue;
            }
            foreach ($named as $name => $value) {
                if (($query[$name] ?? null) !== $value) {
                    continue 2;
                }
            }
            $found = $key;
            $most = count($named);
        }

        return $found;
    }
}
