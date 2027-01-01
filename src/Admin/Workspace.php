<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Admin;

use Xmf\Module\Helper;
use Xmf\Request;
use Xoops\Helpers\Service\Url;
use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\ModuleTools\Internal\AdminPresentation;

/**
 * Shared module admin navigation, dashboard, and preferences.
 *
 * @api Stable Common-tier API
 *      In 1.x, array shapes may gain optional keys and enum values. Existing keys and their meaning do not change.
 *
 * @phpstan-type Page array{label: string, url: string, kind: 'home'|'list'|'form'|'settings'|'tools', icon: string}
 * @phpstan-type RecordLink array{label: string, url: string, icon?: string, detail?: string, count?: int}
 * @phpstan-type Activity array{label: string, url: string, status: string, tone: 'neutral'|'success'|'warning'|'danger', author: string, timestamp: int, date: string, action?: RecordLink}
 * @phpstan-type ToolCard array{label: string, icon: string, html?: string, links?: list<RecordLink>}
 * @phpstan-type SearchResult array{label: string, url: string, detail: string}
 */
final class Workspace
{
    private const LOOK = 'admin_dashboard_style';
    private const SHORTCUTS = 'admin_shortcuts';
    private const TAB_ORDER = 'admin_tab_order';

    private readonly \XoopsUser $user;
    private readonly string $dirname;
    /** @var array<string, Page> */
    private readonly array $pages;
    private readonly string $endpoint;

    /**
     * @param array<string, Page> $pages Must include a home page.
     * @throws \DomainException If the user cannot administer the module.
     * @throws \InvalidArgumentException If the module or workspace declaration is invalid.
     */
    public function __construct(
        \XoopsModule $module,
        ?\XoopsUser $user,
        array $pages,
        string $endpoint,
        private readonly bool $shortcuts = false,
    ) {
        if ($user === null || !self::canAdminister($module, $user)) {
            throw new \DomainException('Module administration permission is required.');
        }
        $this->user = $user;
        $this->dirname = (string) $module->getVar('dirname', 'n');
        $this->endpoint = Url::onSiteTarget($endpoint, '#');
        if (
            !self::validDirname($this->dirname) || !isset($pages['home']) || $this->endpoint === '#'
            || str_contains($this->endpoint, '#')
        ) {
            throw new \InvalidArgumentException('A workspace requires a module directory, home page and local endpoint.');
        }
        if (isset($pages['help'])) {
            $current = Url::onSiteTarget($pages['help']['url'], '#');
            $path = (string) parse_url($current, PHP_URL_PATH);
            $coreHelp = (string) parse_url(self::helpUrl($module), PHP_URL_PATH);
            if ($path === $coreHelp) {
                $pages['help']['url'] = self::helpUrl($module);
            }
        }
        $this->pages = $pages;
    }

    /** The endpoint of a module is a file of its own, the one of the core names the module in its address. */
    private function request(string $query): string
    {
        return HtmlBuilder::escape($this->endpoint . (str_contains($this->endpoint, '?') ? '&' : '?') . $query);
    }

    public static function canAdminister(\XoopsModule $module, ?\XoopsUser $user): bool
    {
        $id = (int) $module->getVar('mid');
        return $user !== null && $id > 0 && $module->isactive() && $user->isAdmin($id);
    }

    /** Return the System help overview for the module. */
    public static function helpUrl(\XoopsModule $module): string
    {
        return XOOPS_URL . '/modules/system/help.php?mid=' . (int) $module->getVar('mid') . '&page=help';
    }

    /** Wrap the trusted result of XMF Admin::renderAbout() for either look. */
    public static function about(string $html): string
    {
        return '<div class="mt-about">' . $html . '</div>';
    }

    /** Render an About page from trusted module metadata. */
    public static function moduleAbout(\XoopsModule $module, string $paypal = ''): string
    {
        return \Xoops\ModuleTools\Internal\Presentation\ModuleAbout::render($module, $paypal);
    }

    private static function validDirname(string $dirname): bool
    {
        return preg_match('/\A[a-zA-Z0-9_-]+\z/', $dirname) === 1;
    }

    public function acceptsPost(\XoopsSecurity $security): bool
    {
        if (Request::getMethod() !== 'POST') {
            return false;
        }
        $token = Request::getString('XOOPS_TOKEN_REQUEST', '', 'POST');
        return $token !== '' && $security->check(true, $token);
    }

    /**
     * Register the admin endpoint that handles workspace requests. Command search loads admin/workspace.php declarations.
     *
     * @param array{dirname: string, config?: list<array{name: string, title: string, description: string, formtype: string, valuetype: string, default: string|int|bool|array<array-key, scalar>, options?: array<array-key, scalar>, category?: string}>, admin_workspace?: string} $module
     * @throws \InvalidArgumentException If the directory or endpoint contains an invalid path.
     */
    public static function register(array &$module, string $endpoint): void
    {
        $language = self::loadPreferenceLanguage($module['dirname'], $endpoint);
        $module['admin_workspace'] = $endpoint;
        $module['config'][] = [
            'name' => self::LOOK,
            'title' => $language . 'LOOK',
            'description' => $language . 'LOOK_DESC',
            'formtype' => 'select',
            'valuetype' => 'text',
            'default' => 'modern',
            'options' => [$language . 'MODERN' => 'modern', $language . 'CLASSIC' => 'classic'],
        ];
        $module['config'][] = [
            'name' => self::SHORTCUTS,
            'title' => $language . 'SHORTCUTS',
            'description' => $language . 'SHORTCUTS_DESC',
            'formtype' => 'yesno',
            'valuetype' => 'int',
            'default' => 0,
        ];
        $module['config'][] = [
            'name' => self::TAB_ORDER,
            'title' => $language . 'TAB_ORDER',
            'description' => $language . 'TAB_ORDER_DESC',
            'formtype' => 'select',
            'valuetype' => 'text',
            'default' => 'fixed',
            'options' => [$language . 'TAB_ORDER_FIXED' => 'fixed', $language . 'TAB_ORDER_POPULAR' => 'popular'],
        ];
    }

    /**
     * Register the existing setting under shared labels so upgrades retain the saved choice.
     *
     * @param array{config?: list<array<string, mixed>>} $module
     */
    public static function registerDeveloperTools(array &$module, ?string $category = null): void
    {
        if (in_array('displayDeveloperTools', array_column($module['config'] ?? [], 'name'), true)) {
            return;
        }

        AdminPresentation::label('', 'DEVELOPER_TOOLS');
        $module['config'][] = [
            'name' => 'displayDeveloperTools',
            'title' => '_AM_MODULETOOLS_ADMIN_DEVELOPER_TOOLS',
            'description' => '_AM_MODULETOOLS_ADMIN_DEVELOPER_TOOLS_DESC',
            'formtype' => 'yesno',
            'valuetype' => 'int',
            'default' => 0,
        ] + ($category === null ? [] : ['category' => $category]);
    }

    /**
     * Define missing preference labels after the module's modinfo translations.
     * @return non-empty-string Prefix of the module's preference language constants.
     * @throws \InvalidArgumentException If the directory or endpoint contains an invalid path.
     */
    public static function loadPreferenceLanguage(string $dirname, string $endpoint): string
    {
        if (!self::validDirname($dirname) || preg_match('~\Aadmin/[a-zA-Z0-9_-]+\.php\z~', $endpoint) !== 1) {
            throw new \InvalidArgumentException('Register a local admin endpoint in the module.');
        }
        $prefix = '_MI_' . strtoupper($dirname) . '_MODULETOOLS_ADMIN_';
        foreach (
            [
                'LOOK', 'LOOK_DESC', 'MODERN', 'CLASSIC', 'SHORTCUTS', 'SHORTCUTS_DESC',
                'TAB_ORDER', 'TAB_ORDER_DESC', 'TAB_ORDER_FIXED', 'TAB_ORDER_POPULAR',
            ] as $key
        ) {
            if (defined($prefix . $key)) {
                continue;
            }
            $label = AdminPresentation::label('', $key);
            if ($key === 'LOOK_DESC') {
                $label = HtmlBuilder::escape($label) . ' <a href="'
                    . HtmlBuilder::escape(XOOPS_URL . '/modules/' . $dirname . '/' . $endpoint)
                    . '?appearance=1">' . HtmlBuilder::escape(AdminPresentation::label('', 'LOOK_ALL')) . '</a>';
            }
            define($prefix . $key, $label);
        }
        return $prefix;
    }

    private function label(string $key): string
    {
        return AdminPresentation::label($this->dirname, $key);
    }

    private function text(string $key): string
    {
        return HtmlBuilder::escape($this->label($key));
    }

    public static function isModern(Helper $helper): bool
    {
        return $helper->getConfig(self::LOOK) !== 'classic';
    }

    /**
     * @param array<string, int> $counts
     * @param array<string, Page> $pages
     * @return list<string>
     */
    private static function rank(array $pages, array $counts): array
    {
        $keys = array_keys($pages);
        usort($keys, static fn (string $a, string $b): int => ($counts[$b] ?? 0) <=> ($counts[$a] ?? 0));
        return $keys;
    }

    /** One file for each module, in a folder of their own. */
    private function countFile(): string
    {
        // Before 1.13.1 the files of all modules were in the folder "data" itself.
        $before = XOOPS_VAR_PATH . '/data/admin-page-counts-';
        $folder = XOOPS_VAR_PATH . '/data/admin-page-counts';
        $made = !is_dir($folder) && @mkdir($folder, 0755);
        if (!is_dir($folder)) {
            return $before . $this->dirname . '.json';
        }
        if ($made || is_file($before . $this->dirname . '.json')) {
            foreach (glob($before . '*.json') ?: [] as $file) {
                $target = $folder . '/' . substr(basename($file), strlen('admin-page-counts-'));
                is_file($target) ? @unlink($file) : @rename($file, $target);
            }
        }

        return $folder . '/' . $this->dirname . '.json';
    }

    /** @return list<string> */
    private function navigation(string $active): array
    {
        $handle = @fopen($this->countFile(), 'c+');
        $counts = [];
        if ($handle !== false) {
            if (flock($handle, LOCK_EX)) {
                $saved = json_decode((string) stream_get_contents($handle), true);
                $counts = is_array($saved) ? array_filter(
                    array_intersect_key($saved, $this->pages),
                    static fn ($count): bool => is_int($count) && $count >= 0
                ) : [];
                if (isset($this->pages[$active])) {
                    $counts[$active] = min(PHP_INT_MAX - 1, $counts[$active] ?? 0) + 1;
                    rewind($handle);
                    fwrite($handle, (string) json_encode($counts));
                    ftruncate($handle, ftell($handle));
                }
                flock($handle, LOCK_UN);
            }
            fclose($handle);
        }

        return xoops_getModuleOption(self::TAB_ORDER, $this->dirname) === 'popular'
            ? self::rank($this->pages, $counts)
            : array_keys($this->pages);
    }

    /** @param list<array{label: string, url: string, icon?: string, primary?: bool}> $actions */
    public function open(string $active, string $heading, string $description = '', array $actions = []): string
    {
        $html = '';
        $escape = HtmlBuilder::escape(...);
        $keys = $this->navigation($active);
        $pinned = array_values(array_intersect(['about', 'help'], $keys));
        $tabs = array_diff($keys, $pinned);
        $html .= '<link rel="stylesheet" href="' . $escape(XOOPS_URL . '/media/font-awesome6/css/fontawesome.min.css') . '">'
            . '<link rel="stylesheet" href="' . $escape(XOOPS_URL . '/media/font-awesome6/css/solid.min.css') . '">'
            . '<link rel="stylesheet" href="' . $this->request('asset=style') . '">';
        $html .= '<script defer src="' . $this->request('asset=script') . '"></script>';
        $messages = json_encode([
            'searching' => $this->label('SEARCHING'),
            'noMatches' => $this->label('NO_MATCHES'),
            'searchUnavailable' => $this->label('SEARCH_UNAVAILABLE'),
            'selected' => $this->label('SELECTED'),
            'actionUnavailable' => $this->label('ACTION_UNAVAILABLE'),
            'noChanges' => $this->label('NO_CHANGES'),
            'unsavedChanges' => $this->label('UNSAVED_CHANGES'),
            'save' => $this->label('SAVE'),
        ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $html .= '<section class="mt-admin" data-search="' . $this->request('search=1') . '" data-shortcuts="'
            . (int) $this->shortcuts . '" data-messages="' . $escape($messages)
            . '"><h1 class="mt-visually-hidden" dir="auto">' . $escape($heading) . '</h1>';
        if ($description !== '') {
            $html .= '<p class="mt-visually-hidden" dir="auto">' . $escape($description) . '</p>';
        }
        $html .= '<header class="mt-topbar">' . $this->coreLinks()
            . '<div class="mt-top-actions"><button type="button" class="mt-button" data-palette-open>'
            . AdminPresentation::icon('magnifying-glass') . ' ' . $this->text('SEARCH') . ' <kbd>Ctrl+K</kbd></button>';
        $html .= '</div></header><nav class="mt-tabs" aria-label="' . $this->text('MODULE_PAGES') . '">';
        foreach ($tabs as $key) {
            $html .= AdminPresentation::link($this->pages[$key], '', $key === $active);
        }
        $html .= '<details hidden><summary>' . $this->text('MORE') . ' ' . AdminPresentation::icon('chevron-down')
            . '</summary><div class="mt-menu"></div></details>';
        foreach ($pinned as $key) {
            $html .= AdminPresentation::link($this->pages[$key], 'mt-tab-pinned', $key === $active);
        }
        $close = '<button type="submit" class="mt-button">' . $this->text('CLOSE') . '</button>';
        $html .= '</nav>';
        if ($actions !== []) {
            // At the start of the line, near the menu: "Add" is what people come for.
            $html .= '<div class="mt-actions mt-page-actions">';
            foreach ($actions as $action) {
                $html .= AdminPresentation::link($action, 'mt-button' . (!empty($action['primary']) ? ' mt-primary' : ''));
            }
            $html .= '</div>';
        }
        $html .= '<dialog class="mt-dialog" data-palette aria-label="' . $this->text('SEARCH_ADMIN')
            . '"><form method="dialog"><label for="mt-palette">' . $this->text('SEARCH_SCOPE') . '</label>' . $close
            . '</form><input id="mt-palette" type="search" autocomplete="off"><div data-results aria-live="polite"></div></dialog>';
        if ($this->shortcuts) {
            $html .= '<dialog class="mt-dialog" data-shortcut-help aria-labelledby="mt-shortcut-title"><form method="dialog">'
                . '<h2 id="mt-shortcut-title">' . $this->text('SHORTCUT_HELP_TITLE') . '</h2>' . $close
                . '</form><p>' . $this->text('SHORTCUT_HELP') . '</p></dialog>';
        }
        return $html;
    }

    /** @legacy-global-accessor */
    private function coreLinks(): string
    {
        $module = $GLOBALS['xoopsModule'] ?? null;
        $template = $GLOBALS['xoopsTpl'] ?? null;
        if (
            !$module instanceof \XoopsModule || $module->getVar('dirname', 'n') !== $this->dirname
            || !$template instanceof \XoopsTpl || $this->dirname === 'system'
        ) {
            return '';
        }

        // Core builds the links during xoops_cp_header(), including its module-specific visibility rules.
        $hasCoreMenu = (bool) $template->getTemplateVars('xo_system_menu');
        $template->assign('xo_system_menu', '');
        $adminTemplate = $GLOBALS['adminTpl'] ?? null;
        if ($adminTemplate instanceof \XoopsTpl) {
            $adminTemplate->assign('mod_options', []);
        }
        if (!$hasCoreMenu) {
            return '';
        }

        $handler = xoops_getModuleHandler('menu', 'system');
        $html = '';
        foreach ($handler->_menutop as $url => $label) {
            $html .= AdminPresentation::link([
                'label' => html_entity_decode($label, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'url' => html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            ]);
        }
        return '<nav class="mt-core-links" aria-label="' . $this->text('CORE_LINKS') . '">' . $html . '</nav>';
    }

    public function close(): string
    {
        return '</section>';
    }

    /**
     * Render provider-supplied links, counts, recent records, and health.
     * @param list<RecordLink> $attention A link with a count can place it in its label using {count}.
     * @param array<string, int> $numbers
     * @param list<Activity>|null $activity
     * @param string $healthHtml Trusted HTML written as given. The caller must escape all user-supplied content.
     */
    public function home(array $attention, array $numbers, ?array $activity, string $healthHtml): string
    {
        $html = '';
        $escape = HtmlBuilder::escape(...);
        $html .= '<div class="mt-home"><div class="mt-main"><section class="mt-panel"><h2 dir="auto">' . $this->text('NEEDS_ATTENTION') . '</h2>';
        $html .= $this->links($attention, $this->label('CAUGHT_UP'));
        $html .= '</section>';
        if ($numbers !== []) {
            $html .= '<section><h2 dir="auto">' . $this->text('KEY_NUMBERS') . '</h2><div class="mt-numbers">';
            foreach ($numbers as $label => $number) {
                $html .= '<div class="mt-panel"><span dir="auto">' . $escape($label) . '</span><strong>' . (int) $number . '</strong></div>';
            }
            $html .= '</div></section>';
        }
        if ($activity !== null) {
            $html .= '<section class="mt-panel"><h2 dir="auto">' . $this->text('RECENT_ACTIVITY') . '</h2>'
                . $this->activity($activity) . '</section>';
        }
        $html .= '</div>';
        if (trim($healthHtml) !== '') {
            $html .= '<aside class="mt-main"><section class="mt-panel"><h2 dir="auto">' . $this->text('HEALTH') . '</h2>'
                . $healthHtml . '</section></aside>';
        }
        return $html . '</div>';
    }

    /**
     * @param list<ToolCard> $cards Each card's optional html is trusted HTML rendered as given.
     *                              The caller must escape all user-supplied content.
     */
    public function tools(array $cards): string
    {
        $html = '';
        $escape = HtmlBuilder::escape(...);
        $html .= '<div class="mt-tools">';
        foreach ($cards as $card) {
            $html .= '<section class="mt-panel"><h2 dir="auto">' . AdminPresentation::icon($card['icon']) . ' ' . $escape($card['label']) . '</h2>';
            $html .= $card['html'] ?? '';
            $html .= $this->links($card['links'] ?? [], '');
            $html .= '</section>';
        }
        $html .= '</div>';
        return $html;
    }

    /** @param list<Activity> $rows */
    private function activity(array $rows): string
    {
        if ($rows === []) {
            return '<p class="mt-muted" dir="auto">' . $this->text('NO_ACTIVITY') . '</p>';
        }
        usort($rows, static fn (array $a, array $b): int =>
            (isset($b['action']) <=> isset($a['action'])) ?: ($b['timestamp'] <=> $a['timestamp']));
        $escape = HtmlBuilder::escape(...);
        $html = '<ul class="mt-activity" role="list">';
        foreach ($rows as $row) {
            $review = isset($row['action']);
            $html .= '<li class="mt-activity-row' . ($review ? ' mt-activity-review' : '') . '">'
                . '<span class="mt-badge mt-badge-' . $escape($row['tone']) . '">' . $escape($row['status']) . '</span>'
                . AdminPresentation::link($row, 'mt-activity-title')
                . '<span class="mt-muted" dir="auto">' . $escape($row['author']) . '</span>'
                . '<time class="mt-muted" datetime="' . gmdate('c', $row['timestamp']) . '">' . $escape($row['date']) . '</time>';
            if ($review) {
                $html .= '<div class="mt-activity-action"><span>' . $this->text('ACTIVITY_REVIEW') . '</span>'
                    . AdminPresentation::link($row['action'], 'mt-button') . '</div>';
            }
            $html .= '</li>';
        }
        return $html . '</ul>';
    }

    /** @param list<RecordLink> $links */
    private function links(array $links, string $empty): string
    {
        $html = '';
        $escape = HtmlBuilder::escape(...);
        if ($links === [] && $empty !== '') {
            $html .= '<p class="mt-muted" dir="auto">' . $escape($empty) . '</p>';
        }
        foreach ($links as $link) {
            $html .= '<div class="mt-line">' . AdminPresentation::link($link);
            if (isset($link['detail'])) {
                $html .= '<span class="mt-muted">' . $escape($link['detail']) . '</span>';
            }
            $html .= '</div>';
        }
        return $html;
    }

    /** @return array{type: string, body: string, etag: string}|null Packaged asset response. */
    public function asset(string $asset): ?array
    {
        $files = [
            'style' => ['admin-workspace.css', 'text/css'],
            'classic' => ['admin-classic.css', 'text/css'],
            'script' => ['admin-workspace.js', 'text/javascript'],
        ];
        if (!isset($files[$asset])) {
            return null;
        }
        [$file, $type] = $files[$asset];
        $content = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/' . $file);
        if ($asset === 'style') {
            $content .= (string) file_get_contents(dirname(__DIR__, 2) . '/resources/admin-classic.css');
            $bootstrap = XOOPS_ROOT_PATH . '/media/bootstrap6/css/bootstrap.min.css';
            if (is_file($bootstrap)) {
                $css = (string) file_get_contents($bootstrap);
                // Keep Bootstrap component rules inside the workspace and omit the source-map URL.
                $css = preg_replace('~/\*# sourceMappingURL=.*?\*/~s', '', $css);
                $content = '@scope (.mt-admin) {' . str_replace(':root', ':scope', (string) $css) . '}' . $content;
            }
        }
        if ($asset !== 'script') {
            $content .= (string) file_get_contents(dirname(__DIR__, 2) . '/resources/admin-inline.css');
        }
        return ['type' => $type, 'body' => $content, 'etag' => '"' . hash('sha256', $content) . '"'];
    }

    /**
     * Search declarations belonging to modules this administrator can manage.
     * A registered module supplies a declaration in admin/workspace.php, separate from its controller.
     * Relative declaration and provider URLs are resolved from the supplying module's admin directory.
     * Providers must filter item-level permissions before returning matches.
     *
     * @throws \JsonException If a provider returns invalid response data.
     */
    public function search(string $query): string
    {
        $query = mb_substr(trim($query), 0, 80);
        $results = [];
        foreach (self::moduleHandler()->getObjects() as $module) {
            $dirname = (string) $module->getVar('dirname', 'n');
            if (!self::validDirname($dirname) || !self::canAdminister($module, $this->user)) {
                continue;
            }
            $path = XOOPS_ROOT_PATH . '/modules/' . $dirname . '/admin/workspace.php';
            if ($module->getInfo('admin_workspace') && is_file($path)) {
                /** @var array{pages: array<string, Page>, search?: callable(string, \XoopsUser): list<array{label: string, url: string, detail?: string}>} $declaration */
                $declaration = require $path;
            } elseif ($dirname !== 'system') {
                $declaration = ['pages' => MenuPages::of($module)];
            } else {
                continue;
            }
            $name = (string) $module->getVar('name', 'n');
            $base = rtrim(XOOPS_URL, '/') . '/modules/' . $dirname . '/admin/';
            foreach ($declaration['pages'] as $page) {
                if ($query === '' || mb_stripos($name . ' ' . $page['label'], $query) !== false) {
                    self::addResult($results, $page, $name, $base);
                }
            }
            if (mb_strlen($query) >= 2 && isset($declaration['search'])) {
                foreach (($declaration['search'])($query, $this->user) as $record) {
                    self::addResult($results, $record, $name, $base);
                }
            }
        }

        return json_encode(array_slice($results, 0, 35), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
            | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<SearchResult> $results
     * @param array{label: string, url: string, detail?: string} $record
     */
    private static function addResult(array &$results, array $record, string $module, string $base): void
    {
        $url = Url::onSiteTarget($record['url'], '#');
        if ($url !== '#') {
            if (!str_starts_with($url, '/') && parse_url($url, PHP_URL_SCHEME) === null) {
                $url = $base . $url;
            }
            $results[] = ['label' => $record['label'], 'url' => $url, 'detail' => $record['detail'] ?? $module];
        }
    }

    /** Build the GET confirmation for a site-wide change, or return null if denied. */
    public function siteLookForm(\XoopsSecurity $security): ?string
    {
        if (Request::getMethod() !== 'GET' || !$this->canChangeSiteLook()) {
            return null;
        }

        $modules = self::moduleHandler()->getObjects(null, true);
        $html = '<form method="post" class="mt-panel" action="' . $this->request('appearance=1')
            . '"><h2>' . $this->text('LOOK_MODULES') . '</h2><ul>';
        foreach (array_keys(self::lookSettings($modules, self::configHandler())) as $id) {
            $html .= '<li>' . HtmlBuilder::escape($modules[$id]->getVar('name', 'n')) . '</li>';
        }
        return $html . '</ul>' . $security->getTokenHTML()
            . '<label>' . $this->text('LOOK') . ' <select name="look"><option value="modern">' . $this->text('MODERN')
            . '</option><option value="classic">' . $this->text('CLASSIC') . '</option></select></label> '
            . '<button type="submit" class="mt-button mt-primary">' . $this->text('CONFIRM') . '</button></form>';
    }

    /** @return array{saved: bool, message: string} Apply a token-validated site-wide change. */
    public function applySiteLook(\XoopsSecurity $security): array
    {
        $look = Request::getString('look', '', 'POST');
        if (!$this->canChangeSiteLook() || !in_array($look, ['modern', 'classic'], true) || !$this->acceptsPost($security)) {
            return ['saved' => false, 'message' => _NOPERM];
        }

        $modules = self::moduleHandler()->getObjects(null, true);
        $handler = self::configHandler();
        $settings = self::lookSettings($modules, $handler);
        $saved = 0;
        foreach ($settings as $entry) {
            $value = $look;
            $entry->setConfValueForInput($value);
            $saved += (int) $handler->insertConfig($entry);
        }
        return [
            'saved' => $saved === count($settings),
            'message' => sprintf($this->label('SAVED'), $saved, count($settings)),
        ];
    }

    private function canChangeSiteLook(): bool
    {
        $system = self::moduleHandler()->getByDirname('system');
        return $system instanceof \XoopsModule && self::canAdminister($system, $this->user);
    }

    private static function moduleHandler(): \XoopsModuleHandler
    {
        $handler = xoops_getHandler('module');
        if (!$handler instanceof \XoopsModuleHandler) {
            throw new \LogicException('The XOOPS module handler is unavailable.');
        }
        return $handler;
    }

    private static function configHandler(): \XoopsConfigHandler
    {
        $handler = xoops_getHandler('config');
        if (!$handler instanceof \XoopsConfigHandler) {
            throw new \LogicException('The XOOPS configuration handler is unavailable.');
        }
        return $handler;
    }

    /**
     * @param array<int, \XoopsModule> $modules
     * @return array<int, \XoopsConfigItem>
     */
    private static function lookSettings(array $modules, \XoopsConfigHandler $handler): array
    {
        $settings = [];
        foreach ($handler->getConfigs(new \Criteria('conf_name', self::LOOK)) as $entry) {
            $id = (int) $entry->getVar('conf_modid');
            if (isset($modules[$id])) {
                $settings[$id] = $entry;
            }
        }
        return $settings;
    }
}
