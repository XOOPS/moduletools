<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Admin;

use Xmf\Request;
use Xoops\Helpers\Service\Url;
use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\ModuleTools\Internal\AdminPresentation;
use Xoops\ModuleTools\Internal\Presentation\SortControlBuilder;

/**
 * Render a paged list of module-owned records and actions.
 *
 * @api Stable Common-tier API
 *      In 1.x, array shapes may gain optional keys and enum values. Existing keys and their meaning do not change.
 *
 * @phpstan-type Row array{title: string, url: string, subtitle?: string, thumbnail?: string, tone?: string, cells?: array<string, int|string>, actions: array<string, string>, actionLabels?: array<string, string>, unavailable?: array<string, string>, ...}
 */
final class ResourceList
{
    /**
     * Apply the selected server sort before fetching records. The keys are public header names,
     * the values are trusted SQL column identifiers available in the module query.
     * Only declare columns that can be ordered by the values shown in their cells.
     *
     * @param array<string, string> $columns Header key to field or qualified field.
     * @return array{columns: list<string>, column: string, order: 'asc'|'desc'} Pass to render as sorting.
     * @throws \InvalidArgumentException If an identifier, default column, or default direction is invalid.
     */
    public static function sort(
        \CriteriaElement $criteria,
        array $columns,
        string $idField,
        string $defaultColumn,
        string $defaultOrder = 'asc',
    ): array {
        if (!isset($columns[$defaultColumn]) || !in_array($defaultOrder, ['asc', 'desc'], true)) {
            throw new \InvalidArgumentException('The default sort must be a declared column and direction.');
        }
        foreach (array_merge(array_values($columns), [$idField]) as $field) {
            if (preg_match('/\A[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)?\z/', $field) !== 1) {
                throw new \InvalidArgumentException('Sort fields must be column identifiers.');
            }
        }
        $requested = Request::getCmd('sort', $defaultColumn, 'GET');
        $column = isset($columns[$requested]) ? $requested : $defaultColumn;
        $direction = strtolower(Request::getCmd('order', $defaultOrder, 'GET'));
        $order = $requested === $column && in_array($direction, ['asc', 'desc'], true) ? $direction : $defaultOrder;
        $field = $columns[$column];
        $criteria->setSort($field === $idField ? $field : $field . ' ' . strtoupper($order) . ', ' . $idField);
        $criteria->setOrder(strtoupper($order));
        return ['columns' => array_keys($columns), 'column' => $column, 'order' => $order];
    }

    /**
     * Load one page of records, also when the selected column shows a value derived from a field,
     * such as the name of a related record or whether an action is available. Declare such a column
     * in sort() with its field, set the page limits on the criteria, and describe the shown values here.
     * Every matching ID and field value is read to order a derived column; only the page is loaded as objects.
     *
     * @param array{columns: list<string>, column: string, order: 'asc'|'desc'} $sorting Result of sort().
     * @param string $idField Integer ID field of the records.
     * @param array<string, array{field: string, values: array<array-key, int|string>}> $derived
     *     Header key to the field and the shown value or rank for each field value. Unknown values sort first.
     * @return list<\XoopsObject>
     */
    public static function records(
        \XoopsPersistableObjectHandler $handler,
        \CriteriaElement $criteria,
        array $sorting,
        string $idField,
        array $derived = [],
    ): array {
        $column = $derived[$sorting['column']] ?? null;
        if ($column === null) {
            return array_values($handler->getObjects($criteria));
        }
        $matching = clone $criteria;
        $matching->setLimit(0);
        $matching->setStart(0);
        $matching->setSort($idField);
        $matching->setOrder('ASC');
        $keys = [];
        foreach ($handler->getAll($matching, array_values(array_unique([$idField, $column['field']])), false, false) as $row) {
            $keys[(int) $row[$idField]] = $column['values'][$row[$column['field']]] ?? '';
        }
        $ids = array_keys($keys);
        $direction = $sorting['order'] === 'desc' ? -1 : 1;
        usort($ids, static fn (int $a, int $b): int => $direction * (
            (is_int($keys[$a]) && is_int($keys[$b]) ? $keys[$a] <=> $keys[$b] : strnatcasecmp((string) $keys[$a], (string) $keys[$b]))
            ?: $a <=> $b
        ));
        $limit = (int) $criteria->getLimit();
        $ids = array_slice($ids, (int) $criteria->getStart(), $limit > 0 ? $limit : null);
        if ($ids === []) {
            return [];
        }
        $pageCriteria = new \CriteriaCompo($matching);
        $pageCriteria->add(new \Criteria($idField, $ids, 'IN'));
        $records = array_fill_keys($ids, null);
        foreach ($handler->getObjects($pageCriteria) as $record) {
            $records[(int) $record->getVar($idField, 'n')] = $record;
        }
        return array_values(array_filter($records));
    }

    /**
     * Rows supply plain text cells, an optional title link, a status badge,
     * and action URLs keyed by the shared action definitions. Action URLs open
     * pages or token-protected POST confirmation forms. GET must never change data.
     * Set post on an action that changes data right away, such as copying a record or switching a state:
     * it becomes a button that posts postToken and the values of the action URL. The controller checks the token.
     * All actions of a list share one token, because the session keeps every token that a page creates.
     * Use actionLabels to override shared action names and unavailable to explain disabled actions.
     * Each rows[].id is required when bulk is set.
     *
     * @param array{
     *     url: string, query?: string, filters: array<string, array{label: string, options: array<array-key, string>, value: int|string}>,
     *     views?: list<array{label: string, url: string, current: bool}>, columns: array<string, string>,
     *     actions: array<string, array<string, array{label: string, icon: string, key?: string, post?: bool}>>, postToken?: string,
     *     sorting?: array{columns: list<string>, column: string, order: 'asc'|'desc', rows?: int},
     *     steps?: array<string, array{label: string, icon: string, key?: string}>,
     *     size: string, paging: string, shortcuts: bool, summary: string, ...
     * } & (array{rows: list<Row & array{id?: int, ...}>, bulk?: null, ...}
     *     | array{rows: list<Row & array{id: int, ...}>, bulk: array{url: string, token: string, actions: array<string, string>}, ...}) $view
     *     Paging, page size and token fields are trusted XOOPS-rendered HTML; consumers authorize each action.
     *     Pass the effective page size as sorting.rows to include it explicitly in sort URLs.
     *     A step whose key is in sorting.columns gets a sortable heading too.
     * @param string $dirname Module directory for language overrides.
     * @throws \InvalidArgumentException If a bulk-selectable row has no integer ID or a post action has no token.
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
        $postToken = '';
        if (in_array(true, array_column(array_merge(...array_values(array_map(array_values(...), $actions))), 'post'), true)) {
            if (($view['postToken'] ?? '') === '') {
                throw new \InvalidArgumentException('Row actions that post require a security token.');
            }
            // The token repeats in each row, so it must not carry an element ID.
            $postToken = (string) preg_replace('/\sid="[^"]*"/', '', $view['postToken']);
        }
        $labels = $view['columns'];
        $sorting = $view['sorting'] ?? null;
        $steps = $view['steps'] ?? [];
        $filters = $view['filters'];
        if ($sorting !== null) {
            unset($filters['sort'], $filters['order']);
        }
        if (!empty($view['views'])) {
            $html .= '<nav class="mt-views" aria-label="' . $translated('SAVED_VIEWS') . '">';
            foreach ($view['views'] as $tab) {
                $html .= AdminPresentation::link($tab, 'mt-pill', $tab['current']);
            }
            $html .= '</nav>';
        }
        $filterUrl = Url::onSiteTarget($view['url'], '#');
        $html .= '<div class="mt-toolbar"><form method="get" class="mt-filters" action="' . $escape($filterUrl) . '">';
        $query = (string) parse_url($filterUrl, PHP_URL_QUERY);
        foreach (explode('&', $query) as $pair) {
            [$name, $value] = array_map(urldecode(...), array_pad(explode('=', $pair, 2), 2, ''));
            $key = explode('[', $name, 2)[0];
            if (
                $key !== '' && $key !== 'q' && !isset($filters[$key])
                && ($sorting === null || !in_array($key, ['start', 'sort', 'order'], true))
            ) {
                $html .= '<input type="hidden" name="' . $escape($name) . '" value="' . $escape($value) . '">';
            }
        }
        $html .= '<label>' . $translated('SEARCH') . ' <input type="search" name="q" value="' . $escape($view['query'] ?? '') . '"></label>';
        if ($sorting !== null) {
            foreach (['sort' => $sorting['column'], 'order' => $sorting['order']] as $name => $value) {
                $html .= '<input type="hidden" name="' . $name . '" value="' . $escape($value) . '">';
            }
        }
        foreach ($filters as $name => $filter) {
            $html .= '<label>' . $escape($filter['label']) . ' <select name="' . $escape($name) . '">';
            foreach ($filter['options'] as $value => $label) {
                $html .= '<option value="' . $escape((string) $value) . '"'
                    . ((string) $value === (string) $filter['value'] ? ' selected' : '') . '>' . $escape($label) . '</option>';
            }
            $html .= '</select></label>';
        }
        $html .= '<button class="mt-button" type="submit">' . $translated('APPLY') . '</button></form>';
        $html .= '<div class="mt-page-controls">' . $view['size'] . $view['paging'] . '</div></div>';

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

        $html .= '<div class="mt-table-wrap"><table class="mt-table' . ($sorting === null ? '' : ' mt-table-sortable')
            . '"><thead><tr>';
        if ($selectable) {
            $html .= '<th scope="col"><input type="checkbox" form="' . $bulkId . '" data-select-all aria-label="'
                . $translated('SELECT_VISIBLE') . '"></th>';
        }
        $sortParameters = ['q' => $view['query'] ?? '', 'start' => 0];
        foreach ($filters as $name => $filter) {
            $sortParameters[$name] = $filter['value'];
        }
        if (isset($sorting['rows'])) {
            $sortParameters['rows'] = $sorting['rows'];
        }
        $heading = static function (string $key, string $label, string $class) use ($sorting, $filterUrl, $sortParameters, $escape): string {
            if ($sorting === null || !in_array($key, $sorting['columns'], true)) {
                return '<th scope="col"' . ($class === '' ? '' : ' class="' . $class . '"') . '>' . $escape($label) . '</th>';
            }
            $active = $sorting['column'] === $key;
            $ascending = $sorting['order'] === 'asc';
            $order = $active && $ascending ? 'desc' : 'asc';
            $icon = $active ? ($ascending ? 'arrow-up' : 'arrow-down') : 'sort';
            $aria = $active ? ' aria-sort="' . ($ascending ? 'ascending' : 'descending') . '"' : '';
            $sortUrl = $filterUrl === '#' ? '#' : SortControlBuilder::url($filterUrl, $sortParameters, $key, $order);
            return '<th scope="col" class="' . trim('mt-sort-column ' . $class) . '"' . $aria . '><a class="mt-sort" href="'
                . $escape($sortUrl) . '">' . $escape($label) . AdminPresentation::icon($icon) . '</a></th>';
        };
        foreach ($labels as $key => $label) {
            $html .= $heading($key, $label, '');
        }
        foreach ($steps as $key => $step) {
            $html .= $heading($key, $step['label'], 'mt-step');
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
                $fullText = $key === 'title' ? $row['title'] : (string) $value;
                $html .= '<td data-label="' . $escape($label) . '"'
                    . ($fullText === '' ? '' : ' title="' . $escape($fullText) . '"') . '>';
                if ($key === 'title') {
                    $thumbnail = self::thumbnailSource($row['thumbnail'] ?? '');
                    if ($thumbnail !== '') {
                        $html .= '<img class="mt-row-thumbnail" src="' . $escape($thumbnail)
                            . '" width="48" height="36" alt="" loading="lazy">';
                    }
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
            foreach ($steps as $key => $action) {
                $html .= '<td class="mt-step">' . self::action($row, $key, $action, $view['shortcuts'], $labelText) . '</td>';
            }
            $html .= '<td class="mt-row-actions"><details open><summary aria-label="' . $escape(sprintf($labelText('ROW_ACTIONS'), $row['title']))
                . '">⋯</summary><div class="mt-action-groups">';
            if ($steps !== []) {
                $html .= '<div class="mt-action-group mt-mobile-steps">';
                foreach ($steps as $key => $action) {
                    $html .= self::action($row, $key, $action, $view['shortcuts'], $labelText, true);
                }
                $html .= '</div>';
            }
            foreach ($actions as $group => $definitions) {
                $html .= '<div class="mt-action-group mt-group-' . $escape($group) . '">';
                foreach ($definitions as $key => $action) {
                    $html .= self::action($row, $key, $action, $view['shortcuts'], $labelText, postToken: $postToken);
                }
                $html .= '</div>';
            }
            $html .= '</div></details></td></tr>';
        }
        if ($view['rows'] === []) {
            $html .= '<tr><td colspan="' . (count($labels) + count($steps) + 1 + (int) $selectable) . '" class="mt-empty">' . $translated('NO_RECORDS') . '</td></tr>';
        }
        $html .= '</tbody></table></div><div class="mt-page-controls"><span>' . $escape($view['summary'])
            . '</span>' . $view['paging'] . '</div><span class="mt-live" data-list-message aria-live="polite"></span>';
        return $html;
    }

    private static function thumbnailSource(string $target): string
    {
        if (Url::onSiteTarget($target, '#') === '#') {
            return '';
        }

        $path = parse_url($target, PHP_URL_PATH);
        if (!is_string($path) || trim($path, '/') === '') {
            return '';
        }

        // Validate each decoding pass before encoded separators can change the path structure.
        $decoded = $path;
        while (true) {
            if (!Url::isLocalPath($decoded) || preg_match('~(?:^|/)\.\.(?:/|\z)|%(?:2f|5c)~i', $decoded)) {
                return '';
            }
            $next = rawurldecode($decoded);
            if ($next === $decoded) {
                break;
            }
            $decoded = $next;
        }

        if (str_starts_with($path, '/')) {
            $base = defined('XOOPS_URL') ? rtrim((string) parse_url(XOOPS_URL, PHP_URL_PATH), '/') : '';
            if (!str_starts_with($path, $base . '/')) {
                return '';
            }
        }

        return $target;
    }

    /**
     * @param Row $row
     * @param array{label: string, icon: string, key?: string, post?: bool} $action
     * @param callable(string): string $labelText
     */
    private static function action(
        array $row,
        string $key,
        array $action,
        bool $shortcuts,
        callable $labelText,
        bool $showLabel = false,
        string $postToken = '',
    ): string {
        $escape = HtmlBuilder::escape(...);
        $url = Url::onSiteTarget($row['actions'][$key] ?? '', '#');
        $name = $row['actionLabels'][$key] ?? $action['label'];
        $label = sprintf($labelText('ACTION_FOR_ROW'), $name, $row['title']);
        $shortcut = $shortcuts ? ($action['key'] ?? '') : '';
        $tooltip = $label . ($shortcut === '' ? '' : ' (' . strtoupper($shortcut) . ')');
        if ($url === '#') {
            $tooltip .= '. ' . ($row['unavailable'][$key] ?? $labelText('UNAVAILABLE'));
        }
        $attributes = ' class="mt-icon-action" aria-label="' . $escape($label) . '" title="' . $escape($tooltip)
            . '" data-key="' . $escape(strtolower($shortcut)) . '"';
        $content = AdminPresentation::icon($action['icon']);
        if ($showLabel) {
            $content .= '<span class="mt-step-label" aria-hidden="true">' . $escape($name) . '</span>';
        }
        if ($url !== '#' && $postToken !== '' && ($action['post'] ?? false)) {
            $fields = '';
            foreach (array_filter(explode('&', (string) parse_url($url, PHP_URL_QUERY))) as $pair) {
                [$field, $value] = array_map(urldecode(...), array_pad(explode('=', $pair, 2), 2, ''));
                $fields .= '<input type="hidden" name="' . $escape($field) . '" value="' . $escape($value) . '">';
            }
            return '<form class="mt-post-action" method="post" action="' . $escape($url) . '">' . $postToken . $fields
                . '<button type="submit"' . $attributes . '>' . $content . '</button></form>';
        }
        return $url === '#'
            ? '<span' . $attributes . ' role="link" aria-disabled="true" tabindex="0">' . $content . '</span>'
            : '<a' . $attributes . ' href="' . $escape($url) . '">' . $content . '</a>';
    }
}
