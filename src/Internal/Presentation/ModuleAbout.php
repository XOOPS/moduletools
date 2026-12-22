<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal\Presentation;

use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\ModuleTools\Internal\AdminPresentation;

/** @internal */
final class ModuleAbout
{
    public static function render(\XoopsModule $module, string $paypal): string
    {
        $dirname = (string) $module->getVar('dirname', 'n');
        $info = $module->getInfo();
        $info = is_array($info) ? $info : [];
        $escape = HtmlBuilder::escape(...);
        $label = static fn (string $key): string => $escape(AdminPresentation::label($dirname, 'ABOUT_' . $key));
        $text = static fn (string $key): string => is_scalar($info[$key] ?? null) ? trim((string) $info[$key]) : '';
        $name = $text('name') ?: (string) $module->getVar('name', 'n');
        $image = $text('image');
        $validDirectory = preg_match('/\A[A-Za-z0-9_-]+\z/', $dirname) === 1;
        $logo = '';
        if (
            $validDirectory && preg_match('~\A(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_.-]+\z~', $image) === 1
            && !in_array($image, ['.', '..'], true)
        ) {
            $logo = '<img src="' . $escape(XOOPS_URL . '/modules/' . $dirname . '/' . $image) . '" alt="">';
        }
        $updated = (int) $module->getVar('last_update', 'n');
        $version = array_filter([$text('version'), $text('release_date')], static fn (string $value): bool => $value !== '');
        $support = self::link($text('support_url'), $text('support_name'))
            ?: self::link($text('forum_site_url'), $text('forum_site_name'));
        $rows = [
            'DESCRIPTION' => $escape($text('description')),
            'UPDATED' => $updated > 0 ? $escape(formatTimestamp($updated, 'm')) : '',
            'STATUS' => $escape($text('module_status') ?: (string) $module->getStatus()),
            'WEBSITE' => self::link($text('module_website_url'), $text('module_website_name')),
            'SUPPORT' => $support,
            'SOURCE' => self::link(AboutRepository::url($info, $dirname), 'GitHub'),
        ];
        $details = '';
        foreach ($rows as $key => $value) {
            if ($value !== '') {
                $details .= '<div><dt>' . $label($key) . '</dt><dd dir="auto">' . $value . '</dd></div>';
            }
        }
        $license = self::link($text('license_url'), $text('license')) ?: $escape($text('license'));
        $metadata = array_filter([$escape(implode(' · ', $version)), $escape($text('author')), $license]);
        $changelog = $validDirectory ? self::changelog(XOOPS_ROOT_PATH . '/modules/' . $dirname) : '';
        $donate = '';
        if (filter_var($paypal, FILTER_VALIDATE_EMAIL) !== false || preg_match('/\A[A-Za-z0-9]+\z/', $paypal) === 1) {
            $donate = '<form class="mt-about-donate" action="https://www.paypal.com/cgi-bin/webscr" method="post" target="_blank" rel="noopener">'
                . '<input type="hidden" name="cmd" value="_donations"><input type="hidden" name="business" value="' . $escape($paypal) . '">'
                . '<input type="hidden" name="currency_code" value="USD"><label>' . $label('DONATE_SUPPORT')
                . ' <span dir="ltr">$<input type="number" name="amount" min="0.01" step="0.01" value="25.00" required aria-label="'
                . $label('AMOUNT') . '"></span></label><button type="submit" class="mt-button mt-primary">' . $label('DONATE') . '</button></form>';
        }
        return '<section class="mt-module-about"><header>' . $logo . '<div><h2 dir="auto">' . $escape($name) . '</h2>'
            . ($metadata === [] ? '' : '<p dir="auto">' . implode(' · ', $metadata) . '</p>')
            . '</div>' . $donate . '</header><div class="mt-about-panels">'
            . '<section><h3>' . $label('INFO') . '</h3><dl>' . $details . '</dl></section>'
            . '<section class="mt-about-history"><h3>' . $label('CHANGELOG') . '</h3><div tabindex="0" role="region" aria-label="'
            . $label('CHANGELOG') . '">' . ($changelog !== '' ? $changelog : '<p>' . $label('NO_CHANGELOG') . '</p>')
            . '</div></section></div></section>';
    }

    private static function link(string $url, string $label): string
    {
        if ($url === '') {
            return '';
        }
        if (preg_match('/\A[A-Za-z][A-Za-z0-9+.-]*:/', $url) !== 1) {
            $url = 'https://' . $url;
        }
        if (
            filter_var($url, FILTER_VALIDATE_URL) === false
            || !in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)
        ) {
            return '';
        }
        return '<a href="' . HtmlBuilder::escape($url) . '">' . HtmlBuilder::escape($label !== '' ? $label : $url) . '</a>';
    }

    private static function changelog(string $directory): string
    {
        $language = basename(\Xoops\ModuleTools\Internal\PackageLanguage::siteLanguage());
        $files = array_unique([
            '/CHANGELOG.md', '/docs/changelog.txt', '/language/' . $language . '/changelog.txt', '/language/english/changelog.txt',
        ]);
        foreach ($files as $file) {
            $path = $directory . $file;
            if (!is_file($path) || !is_readable($path)) {
                continue;
            }
            $source = @file_get_contents($path);
            if ($source === false) {
                continue;
            }
            if ($file === '/CHANGELOG.md') {
                $markdown = XOOPS_ROOT_PATH . '/class/xoopsmarkdown.php';
                if (!class_exists(\XoopsMarkdown::class) && is_file($markdown)) {
                    require_once $markdown;
                }
                return class_exists(\XoopsMarkdown::class) && in_array('render', get_class_methods(\XoopsMarkdown::class), true)
                    ? \XoopsMarkdown::render($source, false)
                    : '<pre>' . HtmlBuilder::escape($source) . '</pre>';
            }
            if (class_exists(\ModuleAdmin::class) && in_array('sanitizeChangelogLine', get_class_methods(\ModuleAdmin::class), true)) {
                $lines = preg_split('/\R/', $source) ?: [];
                return implode('<br>', array_map(\ModuleAdmin::sanitizeChangelogLine(...), $lines));
            }
            return '<pre>' . HtmlBuilder::escape($source) . '</pre>';
        }
        return '';
    }
}
