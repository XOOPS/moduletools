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

    /** @param array{label: string, url: string, icon?: string} $link */
    public static function link(array $link, string $class = '', bool $current = false): string
    {
        $escape = HtmlBuilder::escape(...);
        return '<a class="' . $escape($class) . '" href="' . $escape(Url::onSiteTarget($link['url'], '#')) . '"'
            . ($current ? ' aria-current="page"' : '') . '>'
            . (!empty($link['icon']) ? self::icon($link['icon']) . ' ' : '') . $escape($link['label']) . '</a>';
    }

    public static function icon(string $icon): string
    {
        return '<span class="fa-solid fa-' . HtmlBuilder::escape($icon) . '" aria-hidden="true"></span>';
    }
}
