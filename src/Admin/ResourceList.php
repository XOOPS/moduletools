<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Admin;

use Xoops\Helpers\Service\Url;
use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\ModuleTools\Internal\AdminPresentation;

/**
 * Render a paged list of module-owned records and actions.
 *
 * @api Stable Common-tier API
 *      In 1.x, array shapes may gain optional keys and enum values. Existing keys and their meaning do not change.
 *
 * @phpstan-type Row array{title: string, url: string, subtitle?: string, tone?: string, cells?: array<string, int|string>, actions: array<string, string>, actionLabels?: array<string, string>, unavailable?: array<string, string>, ...}
 */
final class ResourceList
{
    /**
     * Rows supply plain text cells, an optional title link, a status badge,
     * and action URLs keyed by the shared action definitions. Action URLs open
     * pages or token-protected POST confirmation forms. GET must never change data.
     * Use actionLabels to override shared action names and unavailable to explain disabled actions.
     * Each rows[].id is required when bulk is set.
     *
     * @param array{
     *     url: string, query?: string, filters: array<string, array{label: string, options: array<array-key, string>, value: int|string}>,
     *     views?: list<array{label: string, url: string, current: bool}>, columns: array<string, string>,
     *     actions: array<string, array<string, array{label: string, icon: string, key?: string}>>,
     *     size: string, paging: string, shortcuts: bool, summary: string, ...
     * } & (array{rows: list<Row & array{id?: int, ...}>, bulk?: null, ...}
     *     | array{rows: list<Row & array{id: int, ...}>, bulk: array{url: string, token: string, actions: array<string, string>}, ...}) $view
     *     Paging, page size and token fields are trusted XOOPS-rendered HTML; consumers authorize each action.
     * @param string $dirname Module directory for language overrides.
     * @throws \InvalidArgumentException If a bulk-selectable row has no integer ID.
     */
    public static function render(array $view, string $dirname = ''): string
    {
        static $bulkSequence = 0;
        $html = '';
        $escape = HtmlBuilder::escape(...);
        $labelText = static fn (string $key): string => AdminPresentation::label($dirname, $key);
        $translated = static fn (string $key): string => $escape($labelText($key));
        $bulk = $view['bulk'] ?? null;
        $selectable = $bulk !== null;
        $bulkId = $selectable ? 'mt-bulk-' . ++$bulkSequence : '';
        $actions = $view['actions'];
        $labels = $view['columns'];
        if (!empty($view['views'])) {
            $html .= '<nav class="mt-views" aria-label="' . $translated('SAVED_VIEWS') . '">';
            foreach ($view['views'] as $tab) {
                $html .= AdminPresentation::link($tab, 'mt-pill', $tab['current']);
            }
            $html .= '</nav>';
        }
        $filterUrl = Url::onSiteTarget($view['url'], '#');
        $html .= '<form method="get" class="mt-filters" action="' . $escape($filterUrl) . '">';
        $query = (string) parse_url($filterUrl, PHP_URL_QUERY);
        foreach (explode('&', $query) as $pair) {
            [$name, $value] = array_map(urldecode(...), array_pad(explode('=', $pair, 2), 2, ''));
            $key = explode('[', $name, 2)[0];
            if ($key !== '' && $key !== 'q' && !isset($view['filters'][$key])) {
                $html .= '<input type="hidden" name="' . $escape($name) . '" value="' . $escape($value) . '">';
            }
        }
        $html .= '<label>' . $translated('SEARCH') . ' <input type="search" name="q" value="' . $escape($view['query'] ?? '') . '"></label>';
        foreach ($view['filters'] as $name => $filter) {
            $html .= '<label>' . $escape($filter['label']) . ' <select name="' . $escape($name) . '">';
            foreach ($filter['options'] as $value => $label) {
                $html .= '<option value="' . $escape((string) $value) . '"'
                    . ((string) $value === (string) $filter['value'] ? ' selected' : '') . '>' . $escape($label) . '</option>';
            }
            $html .= '</select></label>';
        }
        $html .= '<button class="mt-button" type="submit">' . $translated('APPLY') . '</button></form>';
        $html .= '<div class="mt-page-controls">' . $view['size'] . $view['paging'] . '</div>';

        if ($selectable) {
            $html .= '<form id="' . $bulkId . '" method="post" action="' . $escape(Url::onSiteTarget($bulk['url'], '#')) . '">'
                . $bulk['token'] . '<div class="mt-bulk" hidden>'
                . '<strong data-selection-count aria-live="polite">' . $escape(sprintf($labelText('SELECTED'), '0')) . '</strong>'
                . '<label>' . $translated('ACTION') . ' <select name="operation" required><option value="">' . $translated('CHOOSE_ACTION') . '</option>';
            foreach ($bulk['actions'] as $key => $label) {
                $html .= '<option value="' . $escape($key) . '">' . $escape($label) . '</option>';
            }
            $html .= '</select></label><button type="submit" class="mt-button mt-primary">' . $translated('REVIEW') . '</button>'
                . '<button type="button" class="mt-button" data-clear-selection>' . $translated('CLEAR_SELECTION') . '</button></div></form>';
        }

        $html .= '<div class="mt-table-wrap"><table class="mt-table"><thead><tr>';
        if ($selectable) {
            $html .= '<th scope="col"><input type="checkbox" form="' . $bulkId . '" data-select-all aria-label="'
                . $translated('SELECT_VISIBLE') . '"></th>';
        }
        foreach ($labels as $label) {
            $html .= '<th scope="col">' . $escape($label) . '</th>';
        }
        $html .= '<th scope="col" class="mt-row-actions">' . $translated('ACTIONS') . '</th></tr></thead><tbody>';
        foreach ($view['rows'] as $row) {
            $html .= '<tr tabindex="0" data-admin-row>';
            if ($selectable) {
                if (!is_int($row['id'] ?? null)) {
                    throw new \InvalidArgumentException('Each bulk-selectable row requires an integer ID.');
                }
                $html .= '<td class="mt-row-select"><label><input aria-label="' . $escape(sprintf($labelText('SELECT_ROW'), $row['title']))
                    . '" name="ids[]" form="' . $bulkId . '" type="checkbox" value="' . $row['id'] . '"></label></td>';
            }
            foreach ($labels as $key => $label) {
                $value = $row['cells'][$key] ?? '';
                $html .= '<td data-label="' . $escape($label) . '">';
                if ($key === 'title') {
                    $html .= AdminPresentation::link(['url' => $row['url'], 'label' => $row['title']], 'mt-row-title');
                    if (!empty($row['subtitle'])) {
                        $html .= '<small class="mt-muted">' . $escape($row['subtitle']) . '</small>';
                    }
                } elseif ($key === 'status') {
                    $tone = $row['tone'] ?? 'neutral';
                    $html .= '<span class="mt-badge mt-badge-' . $escape($tone) . '">' . $escape((string) $value) . '</span>';
                } else {
                    $html .= $escape((string) $value);
                }
                $html .= '</td>';
            }
            $html .= '<td class="mt-row-actions"><details open><summary aria-label="' . $escape(sprintf($labelText('ROW_ACTIONS'), $row['title']))
                . '">⋯</summary><div class="mt-action-groups">';
            foreach ($actions as $group => $definitions) {
                $html .= '<div class="mt-action-group mt-group-' . $escape($group) . '">';
                foreach ($definitions as $key => $action) {
                    $url = Url::onSiteTarget($row['actions'][$key] ?? '', '#');
                    $name = $row['actionLabels'][$key] ?? $action['label'];
                    $label = sprintf($labelText('ACTION_FOR_ROW'), $name, $row['title']);
                    $shortcut = $view['shortcuts'] ? ($action['key'] ?? '') : '';
                    $tooltip = $label . ($shortcut === '' ? '' : ' (' . strtoupper($shortcut) . ')');
                    if ($url === '#') {
                        $tooltip .= '. ' . ($row['unavailable'][$key] ?? $labelText('UNAVAILABLE'));
                    }
                    $attributes = ' class="mt-icon-action" aria-label="' . $escape($label) . '" title="'
                        . $escape($tooltip)
                        . '" data-key="' . $escape(strtolower($shortcut)) . '"';
                    $html .= $url === '#'
                        ? '<span' . $attributes . ' role="link" aria-disabled="true" tabindex="0">' . AdminPresentation::icon($action['icon']) . '</span>'
                        : '<a' . $attributes . ' href="' . $escape($url) . '">' . AdminPresentation::icon($action['icon']) . '</a>';
                }
                $html .= '</div>';
            }
            $html .= '</div></details></td></tr>';
        }
        if ($view['rows'] === []) {
            $html .= '<tr><td colspan="' . (count($labels) + 1 + (int) $selectable) . '" class="mt-empty">' . $translated('NO_RECORDS') . '</td></tr>';
        }
        $html .= '</tbody></table></div><div class="mt-page-controls"><span>' . $escape($view['summary'])
            . '</span>' . $view['paging'] . '</div><span class="mt-live" data-list-message aria-live="polite"></span>';
        return $html;
    }
}
