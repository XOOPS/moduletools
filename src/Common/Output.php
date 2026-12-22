<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Common;

/**
 * @category     Module
 * @package      mtools
 * @license      GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @copyright    https://xoops.org 2000-2026 &copy; XOOPS Project
 * @author       ZySpec <zyspec@yahoo.com>
 * @author       Mamba <mambax7@gmail.com>
 */

use Xmf\Request;
use Xoops\Helpers\Service\Url;
use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\ModuleTools\Internal\AdminPresentation;
use Xoops\ModuleTools\Internal\Presentation\SortControlBuilder;

/**
 * Admin/UI output helpers extracted from {@see SysUtility}.
 *
 * These produce HTML or write to theme/template globals, so they stay in mtools as a
 * legacy-UI facade and are NOT promoted to XMF. They are deliberately context-EXPLICIT:
 * the consumer's module helper is passed in, rather than resolved via late static
 * binding, so the methods behave identically no matter which class forwards to them.
 * {@see SysUtility::selectSorting()} / {@see SysUtility::getEditor()} resolve the
 * consumer Helper and forward here, preserving the old globals-friendly call style.
 *
 * @api Stable Common-tier API (Lab\* is experimental, module-local code is private).
 * @since 1.2.0
 */
class Output
{
    /**
     * Send a non-HTML response. A callback can stream a download without buffering it.
     *
     * @param array<string, string> $headers Trusted response headers, such as ETag or Content-Disposition.
     */
    public static function sendResponse(string $type, string|callable $body = '', array $headers = [], int $status = 200): void
    {
        self::disableDebugOutput();
        $method = Request::getMethod();
        if ($status === 200 && isset($headers['ETag']) && in_array($method, ['GET', 'HEAD'], true)) {
            $condition = Request::getText('HTTP_IF_NONE_MATCH', '', 'SERVER');
            if (self::matchesEtag($condition, $headers['ETag'])) {
                $status = 304;
            }
        }

        http_response_code($status);
        foreach ($headers + ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'] as $name => $value) {
            header($name . ': ' . $value);
        }
        if (in_array($status, [204, 205, 304], true)) {
            return;
        }
        header('Content-Type: ' . $type);
        if ($method !== 'HEAD') {
            if (is_string($body)) {
                echo $body;
            } else {
                $body();
            }
        }
    }

    private static function matchesEtag(string $condition, string $etag): bool
    {
        if (trim($condition, " \t") === '*') {
            return true;
        }

        $opaque = static fn (string $tag): string => str_starts_with($tag, 'W/') ? substr($tag, 2) : $tag;
        $etag = $opaque($etag);
        // Skip quoted opaque tags when finding list separators.
        $validators = preg_split('~"[^"]*"(*SKIP)(*F)|,~', $condition) ?: [];
        foreach ($validators as $validator) {
            if ($etag === $opaque(trim($validator, " \t"))) {
                return true;
            }
        }
        return false;
    }

    /** @legacy-global-accessor */
    public static function disableDebugOutput(): void
    {
        $logger = $GLOBALS['xoopsLogger'] ?? null;
        if ($logger instanceof \XoopsLogger) {
            $logger->activated = false;
            if (property_exists($logger, 'renderingEnabled')) {
                $logger->renderingEnabled = false;
            }
        }
        if (class_exists(\XoopsModules\Debugbar\DebugbarLogger::class, false)) {
            $debugbar = \XoopsModules\Debugbar\DebugbarLogger::getInstance();
            if ($debugbar->isEnabled()) {
                $debugbar->disable();
            }
        }
    }

    /** Render the shared schema controls. The token is trusted XOOPS form HTML. */
    public static function migrationControls(string $token, string $moduleName, string $version): string
    {
        $label = static fn (string $key): string => HtmlBuilder::escape(AdminPresentation::label('', $key));
        $intro = sprintf(AdminPresentation::label('', 'MIGRATE_INTRO'), $moduleName, $version);
        $style = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/admin-inline.css');
        $html = '<style>' . $style . '</style><div class="mt-classic"><p>' . HtmlBuilder::escape($intro) . '</p>'
            . '<form method="post" action="migrate.php" class="form-inline mt-schema-controls">' . $token;
        foreach (['show' => 'SHOW', 'migrate' => 'RUN', 'schema' => 'WRITE'] as $operation => $key) {
            $primary = $operation === 'migrate';
            $class = $primary ? 'btn-primary' : 'btn-default';
            $note = 'mt-schema-note-' . $key;
            $html .= '<div class="form-group"><button type="submit" name="op" value="' . $operation
                . '" class="btn ' . $class . '" aria-describedby="' . $note . '">' . $label('MIGRATE_' . $key)
                . '</button><small id="' . $note . '"' . ($primary ? ' class="mt-schema-danger"' : '') . '>'
                . $label('MIGRATE_' . $key . '_NOTE') . '</small></div>';
        }
        return $html . '</form></div>';
    }

    public static function migrationDisabledNotice(int $moduleId): string
    {
        $preferences = XOOPS_URL . '/modules/system/admin.php?fct=preferences&op=showmod&mod=' . $moduleId;
        $link = '<a href="' . HtmlBuilder::escape($preferences) . '">'
            . HtmlBuilder::escape(AdminPresentation::label('', 'MIGRATE_PREFERENCES')) . '</a>';
        return '<p class="alert alert-info" role="status">'
            . sprintf(HtmlBuilder::escape(AdminPresentation::label('', 'MIGRATE_DISABLED')), $link) . '</p>';
    }

    public static function confirmMigration(): void
    {
        xoops_confirm(
            ['op' => 'confirmmigrate'],
            'migrate.php',
            HtmlBuilder::escape(AdminPresentation::label('', 'MIGRATE_CONFIRM')),
            AdminPresentation::label('', 'MIGRATE_RUN')
        );
    }

    /** @param list<string> $statements SQL from XMF's schema comparison queue. */
    public static function migrationSql(array $statements): string
    {
        $label = static fn (string $key): string => HtmlBuilder::escape(AdminPresentation::label('', $key));
        if ($statements === []) {
            return '<p role="status">' . $label('MIGRATE_MATCH') . '</p>';
        }

        $tables = [];
        foreach ($statements as $statement) {
            if (preg_match('/^\s*(?:(?:ALTER|CREATE|DROP|TRUNCATE) TABLE|UPDATE|INSERT INTO|DELETE FROM) `((?:[^`]|``)+)`/i', $statement, $match)) {
                $tables[$match[1]] = true;
            }
        }

        $summary = sprintf($label('MIGRATE_PENDING'), count($statements), count($tables));
        $sql = implode(";\n", array_map(static fn (string $statement): string => rtrim($statement, "; \r\n"), $statements)) . ';';
        return '<div class="mt-classic"><div class="mt-schema-summary"><span>' . $summary . '</span>'
            . '<button type="button" class="btn btn-default" hidden data-copied="' . $label('MIGRATE_COPIED')
            . '" data-select="' . $label('MIGRATE_SELECT') . '">' . $label('MIGRATE_COPY') . '</button>'
            . '<span role="status"></span></div>'
            . '<pre class="mt-schema-sql" dir="ltr" tabindex="0"><code>' . HtmlBuilder::escape($sql) . '</code></pre></div>'
            . <<<'HTML'
<script>
(() => {
    const panel = document.currentScript.previousElementSibling;
    const button = panel.querySelector('button');
    const code = panel.querySelector('code');
    const status = panel.querySelector('[role="status"]');
    button.hidden = false;
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(code.textContent);
            status.textContent = button.dataset.copied;
        } catch {
            code.parentElement.focus();
            const selection = window.getSelection();
            selection.selectAllChildren(code);
            status.textContent = button.dataset.select;
        }
    });
})();
</script>
HTML;
    }

    /**
     * Render the ascending/descending sort switch for a list column.
     *
     * @param string             $text      label shown before the sort arrows
     * @param string             $form_sort the column this control sorts by
     * @param \Xmf\Module\Helper $helper    the CONSUMER's module helper (icons/url)
     */
    public static function selectSorting($text, $form_sort, $helper): string
    {
        global $start, $order, $file_cat, $sort, $xoopsModule;

        $pathModIcon16 = $helper->url($helper->getModule()->getInfo('modicons16'));

        $model = (new SortControlBuilder())->build(
            requestUri: Request::getString('REQUEST_URI', '', 'SERVER'),
            scriptName: Request::getString('SCRIPT_NAME', '', 'SERVER'),
            start: (int) ($start ?? 0), // a page that keeps $start local leaves the global null
            currentOrder: (string) $order,
            currentSort: (string) $sort,
            requestedSort: (string) $form_sort,
        );
        // Everything here derives from the request (REQUEST_URI, sort/order) or the caller: escape at emission.
        $escape = static fn (mixed $value): string => HtmlBuilder::escape((string) $value);
        $select_view = '<form name="form_switch" id="form_switch" action="' . $escape($model->formAction) . '" method="post"><span style="font-weight: bold;">' . $escape($text) . '</span>';
        $select_view .= '  <a href="' . $escape($model->ascendingUrl) . '"><img src="' . $escape($pathModIcon16 . '/' . $model->ascendingIcon) . '" title="ASC" alt="ASC"></a>';
        $select_view .= '<a href="' . $escape($model->descendingUrl) . '"><img src="' . $escape($pathModIcon16 . '/' . $model->descendingIcon) . '" title="DESC" alt="DESC"></a>';
        $select_view .= '</form>';

        return $select_view;
    }

    /**
     * Build a description editor element for the CONSUMER's module.
     *
     * @param \Xmf\Module\Helper $helper  the CONSUMER's module helper (editor config)
     * @param array|null         $options editor options; sensible defaults when null
     * @return \XoopsFormDhtmlTextArea|\XoopsFormEditor
     */
    public static function getEditor($helper, $options = null)
    {
        if (null === $options) {
            $options           = [];
            $options['name']   = 'Editor';
            $options['value']  = 'Editor';
            $options['rows']   = 10;
            $options['cols']   = '100%';
            $options['width']  = '100%';
            $options['height'] = '400px';
        }

        $isAdmin = $helper->isUserAdmin();

        if (\class_exists('XoopsFormEditor')) {
            if ($isAdmin) {
                $descEditor = new \XoopsFormEditor(\ucfirst($options['name']), $helper->getConfig('editorAdmin'), $options, $nohtml = false, $onfailure = 'textarea');
            } else {
                $descEditor = new \XoopsFormEditor(\ucfirst($options['name']), $helper->getConfig('editorUser'), $options, $nohtml = false, $onfailure = 'textarea');
            }
        } else {
            $descEditor = new \XoopsFormDhtmlTextArea(\ucfirst($options['name']), $options['name'], $options['value'], 100, 100);
        }

        return $descEditor;
    }

    /**
     * @param string $content text whose stripped tags become the page meta keywords
     */
    public static function metaKeywords($content): void
    {
        global $xoopsTpl, $xoTheme;
        $myts    = \MyTextSanitizer::getInstance();
        $content = $myts->undoHtmlSpecialChars($myts->displayTarea($content));
        if (null !== $xoTheme && \is_object($xoTheme)) {
            $xoTheme->addMeta('meta', 'keywords', \strip_tags($content));
        } else {    // no theme object: the variable class/theme.php and the themes read
            $xoopsTpl->assign('xoops_meta_keywords', \strip_tags($content));
        }
    }

    /**
     * @param string $content text whose stripped tags become the page meta description
     */
    public static function metaDescription($content): void
    {
        global $xoopsTpl, $xoTheme;
        $myts    = \MyTextSanitizer::getInstance();
        $content = $myts->undoHtmlSpecialChars($myts->displayTarea($content));
        if (null !== $xoTheme && \is_object($xoTheme)) {
            $xoTheme->addMeta('meta', 'description', \strip_tags($content));
        } else {    // no theme object: the variable class/theme.php and the themes read
            $xoopsTpl->assign('xoops_meta_description', \strip_tags($content));
        }
    }

    /**
     * A local navigation target (relative or root-relative path), or $fallback when $path is not one.
     *
     * Leading whitespace, control characters, backslashes, a scheme and a host are all rejected
     * because browsers normalise them into a navigation ("  javascript:x" runs). The fallback is
     * validated the same way and ends at a fixed "index.php".
     */
    public static function localPath(string $path, string $fallback = 'index.php'): string
    {
        return Url::localPath($path, $fallback);
    }

    /**
     * A link target that cannot run script: an http(s) URL or a local path (see localPath()),
     * else $fallback. Escaping the href does not stop a "javascript:" destination; this does.
     */
    public static function navigationTarget(string $url, string $fallback = 'index.php'): string
    {
        return Url::navigationTarget($url, $fallback);
    }
}
