<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal;

use Xoops\Helpers\Service\Url;
use Xoops\Helpers\Utility\HtmlBuilder;

/** @internal Shared presentation for the admin workspace and resource lists. */
final class AdminPresentation
{
    public static function label(string $dirname, string $key): string
    {
        $consumer = '_AM_' . strtoupper($dirname) . '_MODULETOOLS_ADMIN_' . $key;
        if ($dirname !== '' && defined($consumer)) {
            return (string) constant($consumer);
        }

        $package = '_AM_MODULETOOLS_ADMIN_' . $key;
        if (!defined($package)) {
            PackageLanguage::load('admin-workspace', PackageLanguage::siteLanguage());
        }
        if (!defined($package)) {
            PackageLanguage::load('admin-workspace');
        }

        return (string) constant($package);
    }

    /** @param array{label: string, url: string, icon?: string, count?: int, badge?: string} $link */
    public static function link(array $link, string $class = '', bool $current = false): string
    {
        $escape = HtmlBuilder::escape(...);
        $label = $escape($link['label']);
        if (isset($link['count'])) {
            $label = str_replace('{count}', '<bdi>' . (int) $link['count'] . '</bdi>', $label);
        }
        $badge = empty($link['badge']) ? '' : ' <span class="mt-nav-badge">'
            . self::icon('code') . '<span>' . $escape($link['badge']) . '</span></span>';
        return '<a class="' . $escape($class) . '" href="' . $escape(Url::onSiteTarget($link['url'], '#')) . '"'
            . ($current ? ' aria-current="page"' : '') . '>'
            . (!empty($link['icon']) ? self::icon($link['icon']) . ' ' : '') . '<span dir="auto">' . $label . '</span>' . $badge . '</a>';
    }

    public static function icon(string $icon): string
    {
        return '<span class="fa-solid fa-' . HtmlBuilder::escape($icon) . '" aria-hidden="true"></span>';
    }
}
