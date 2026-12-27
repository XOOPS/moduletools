<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal\Records;

use Xmf\Permissions\CapabilityDefinition;
use Xmf\Permissions\PermissionPage;
use Xmf\Permissions\PermissionSection;
use Xmf\Request;
use Xoops\ModuleTools\Records\ModuleHelper;

/**
 * The page with all rights. XMF draws and saves it: one table per kind of
 * record with a filter, "Swap rows and columns", highlighted changes, one
 * button to save everything, and rules for single users.
 *
 * @internal
 */
final readonly class RightsTable
{
    /** Looks like the other tables of the administration, also in a dark theme. */
    private const STYLE = <<<'CSS'
        .xmfwb {
            --wb-accent: var(--mt-accent, #1758a1); --wb-accent-soft: var(--mt-selected, #eaf2fb);
            --wb-border: var(--mt-border, #dce3ec); --wb-surface: var(--mt-surface, #fff); --wb-subtle: var(--mt-surface, #fff);
            --wb-text: var(--mt-text, #182334); --wb-muted: var(--mt-muted, #59677a);
            --wb-head: var(--mt-head, #eaf1f9); --wb-head-text: var(--mt-text, #182334);
            --wb-changed: color-mix(in srgb, #f59e0b 28%, var(--mt-surface, #fff));
            font-size: inherit;
        }
        .xmfwb .xmfwb-grid input[type="checkbox"], .xmfwb table.xmf-permission-matrix input[type="checkbox"] { inline-size: 13px; block-size: 13px; }
        .xmfwb .xmfwb-grid :is(th, td), .xmfwb table.xmf-permission-matrix :is(th, td) { padding-block: .18rem; padding-inline-end: .65rem; line-height: 1.3; font-size: inherit; }
        .xmfwb .xmfwb-grid td { padding-inline-start: .65rem; }
        .xmfwb .xmfwb-grid thead th, .xmfwb table.xmf-permission-matrix thead th { padding-block: .38rem; font-size: .82rem; letter-spacing: 0; text-transform: none; }
        .xmfwb .xmfwb-grid tbody th { font-weight: 400; }
        .xmfwb .xmfwb-grid label { gap: .4rem; }
        .xmfwb .xmfwb-grid tbody tr td.is-changed { background: var(--wb-changed); }
        .xmfwb .xmfwb-section > summary { padding: .38rem .65rem; font-size: 1rem; }
        .xmfwb .xmfwb-section__body { padding: .5rem .65rem .65rem; }
        .xmfwb :is(.xmfwb-section, .xmfwb-bar, .xmfwb-toolbar) { margin-block-end: .55rem; }
        .xmfwb :is(.xmfwb-btn, .xmfwb-filter) { padding: .25rem .6rem; }
        .xmfwb .xmfwb-filter { color: var(--wb-text); background: var(--wb-surface); }
        .xmfwb .xmfwb-btn--primary, .xmfwb .xmfwb-btn--primary:hover { color: var(--mt-on-accent, #fff); }
        .xmfwb .xmf-permission-matrix-wrap { border-color: var(--wb-border); background: var(--wb-surface); }
        .xmfwb table.xmf-permission-matrix :is(th, td) { border-color: var(--wb-border); background: var(--wb-surface); color: var(--wb-text); }
        .xmfwb table.xmf-permission-matrix thead th { background: var(--wb-head); }
        .xmfwb table.xmf-permission-matrix tbody th { min-width: 6rem; font-weight: 400; }
        .xmfwb table.xmf-permission-matrix :is(th, td) { white-space: nowrap; text-align: start; }
        .xmfwb table.xmf-permission-matrix label { display: inline-flex; gap: .4rem; }
        .xmfwb table.xmf-permission-matrix input[name$="[uid]"] { inline-size: 5rem; }
        .xmfwb table.xmf-permission-matrix input[type="text"] { min-block-size: 0; block-size: 1.6rem; padding: 0 .4rem; font: inherit; color: inherit; background: var(--wb-surface); border: 1px solid var(--wb-border); border-radius: .25rem; }
        .xmfwb .xmf-permission-matrix__deny { font-size: .75rem; color: var(--mt-danger, #9d292f); text-transform: none; }
        CSS;

    private PermissionPage $page;

    /** The table whose rules for single users are shown. */
    private string $record;

    private int $moduleId;

    public function __construct(private ModuleHelper $helper)
    {
        $this->moduleId = (int) $helper->getModule()->getVar('mid');
        $asked = Request::getString('table', '', 'GET');
        $this->record = isset($this->helper::PUBLIC_PAGES[$asked]) ? $asked : (string) array_key_first($this->helper::PUBLIC_PAGES);
        $sections = [];
        foreach (array_keys($this->helper::PUBLIC_PAGES) as $record) {
            $label = $this->helper::className($record)::label();
            $capabilities = array_map(
                static fn (string $right): CapabilityDefinition => new CapabilityDefinition(Rights::name($right, $record), (string) constant('_CO_MTOOLS_RECORD_RIGHT_' . strtoupper($right))),
                Rights::ALL,
            );
            $sections[] = new PermissionSection(self::section($record), $label, $capabilities, [Rights::ITEM => $label]);
        }
        $this->page = new PermissionPage($this->moduleId, $sections, userSection: self::section($this->record), action: self::address($this->record));
    }

    /** Saves posted rights and returns the page. */
    public function page(): string
    {
        $this->page->handle();

        // After the styles of XMF, so that these win.
        return $this->page->render() . '<style>' . self::STYLE . '</style>' . $this->script()
            . '<p class="mt-muted">' . _CO_MTOOLS_RECORD_RIGHTS_HINT . '</p>';
    }

    /**
     * Two things that XMF 1.6 has no setting for: the groups start as rows,
     * and the list "Users of" offers every table.
     */
    private function script(): string
    {
        $tables = [];
        foreach (array_keys($this->helper::PUBLIC_PAGES) as $record) {
            $tables[] = ['key' => self::section($record), 'label' => $this->helper::className($record)::label(), 'url' => self::address($record), 'isShown' => $record === $this->record];
        }
        $data = json_encode(['store' => 'xmfwb:xmfwb-' . $this->moduleId, 'tables' => $tables], JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP);

        return <<<HTML
            <script>
            (({ store, tables }) => {
                try {
                    const layout = JSON.parse(localStorage.getItem(store) || 'null') || {};
                    for (const { key } of tables) {
                        layout[key] = { flipped: true, ...layout[key] };
                    }
                    localStorage.setItem(store, JSON.stringify(layout));
                } catch { /* The browser stores nothing. "Swap rows and columns" still works. */ }
                const list = document.querySelector('.xmfwb-extra select[data-url]');
                if (list) {
                    list.dataset.url = '';
                    list.replaceChildren(...tables.map(({ label, url, isShown }) => new Option(label, url, isShown, isShown)));
                }
            })({$data});
            </script>
            HTML;
    }

    private static function section(string $record): string
    {
        return Rights::short($record, 32);
    }

    private static function address(string $record): string
    {
        return 'permissions.php?table=' . rawurlencode($record);
    }
}
