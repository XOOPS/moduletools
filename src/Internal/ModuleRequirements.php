<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal;

use Xoops\Helpers\Utility\HtmlBuilder;

/**
 * The lines "Minimum PHP required" and "Minimum XOOPS required" of a start page.
 *
 * @internal
 */
final class ModuleRequirements
{
    /**
     * @param string $health what the page shows already; a line that is there is not repeated
     */
    public static function render(string $minPhp, string $minXoops, string $php, string $xoops, string $health = ''): string
    {
        $html = '';
        $lines = [
            ['_AM_MODULEADMIN_CONFIG_PHP', 'Minimum PHP required: %s (your version is %s)', $minPhp, $php],
            ['_AM_MODULEADMIN_CONFIG_XOOPS', 'Minimum XOOPS required: %s (your version is %s)', $minXoops, $xoops],
        ];
        foreach ($lines as [$constant, $english, $needed, $found]) {
            $format = defined($constant) ? (string) constant($constant) : $english;
            if (preg_match_all('/%(?:\d+\$)?s/', $format) !== 2) {
                $format = $english; // a translation that would hide one of the versions
            }
            $text = sprintf($format, $needed, $found);
            if ($needed === '' || str_contains($health, $text) || str_contains($health, HtmlBuilder::escape($text))) {
                continue;
            }
            $fits = version_compare(self::number($found), self::number($needed), '>=');
            $html .= '<li class="mt-requirement" data-fits="' . ($fits ? '1' : '0') . '">'
                . AdminPresentation::icon($fits ? 'circle-check' : 'circle-exclamation')
                . ' <span dir="auto">' . HtmlBuilder::escape($text) . '</span></li>';
        }

        return $html === '' ? '' : '<ul class="mt-requirements">' . $html . '</ul>';
    }

    /** Suffixes do not count: 4.0.0-Alpha1 is enough for a module that asks for 4.0.0. */
    private static function number(string $version): string
    {
        return preg_match('/\d+(?:\.\d+)*/', $version, $match) === 1 ? $match[0] : '0';
    }
}
