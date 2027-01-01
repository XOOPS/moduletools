<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Admin;

use Xmf\Module\Admin;
use Xmf\Module\Helper;
use Xmf\Request;
use Xoops\ModuleTools\Common\AdminPagination;
use Xoops\ModuleTools\Common\Output;
use Xoops\ModuleTools\Common\ConfiguredUploadFolders;
use Xoops\ModuleTools\Common\TestdataButtons;
use Xoops\ModuleTools\Internal\AdminPresentation;
use Xoops\ModuleTools\Internal\ModuleRequirements;

/**
 * Connect a module's existing control-panel pages to the shared workspace.
 *
 * @phpstan-import-type Row from ResourceList
 */
final class ModuleWorkspace
{
    private bool $opened = false;
    private bool $classicOpened = false;
    private bool $form = false;
    private readonly bool $modern;
    private readonly Workspace $workspace;
    private readonly string $route;
    private readonly string $workspaceId;
    private readonly bool $shortcuts;

    /**
     * @param array<string, array{label: string, url: string, kind: 'home'|'list'|'form'|'settings'|'tools', icon: string}> $pages
     * @param ?string $endpoint Address of a file that calls endpoint(). The default is admin/workspace-tools.php of the module.
     */
    public function __construct(private readonly Helper $helper, \XoopsUser $user, private readonly array $pages, private readonly ?string $endpoint = null)
    {
        $this->modern = Workspace::isModern($helper);
        $this->route = basename(Request::getString('SCRIPT_NAME', 'index.php', 'SERVER'), '.php');
        $module = $helper->getModule();
        $this->workspaceId = (string) $module->getVar('dirname', 'n');
        $this->shortcuts = (bool) $helper->getConfig('admin_shortcuts');
        $this->workspace = new Workspace(
            $module,
            $user,
            $pages,
            $endpoint ?? $helper->url('admin/workspace-tools.php'),
            $this->shortcuts,
        );
    }

    public function modern(): bool
    {
        return $this->modern;
    }

    /** @param list<array{label: string, url: string, icon?: string, primary?: bool}> $actions */
    public function header(array $actions = [], bool $form = false, ?string $active = null): void
    {
        if ($this->opened || $this->classicOpened) {
            return;
        }
        $this->announce();
        \xoops_cp_header();
        if (!$this->modern) {
            echo '<link rel="stylesheet" href="'
                . \Xoops\Helpers\Utility\HtmlBuilder::escape($this->helper->url('admin/workspace-tools.php?asset=classic'))
                . '"><div class="mt-classic">';
            $this->classicOpened = true;
            return;
        }
        $key = $active !== null && isset($this->pages[$active]) ? $active : ($this->route === 'index' ? 'home' : $this->route);
        $page = $this->pages[$key] ?? $this->pages['home'];
        echo $this->workspace->open($key, $page['label'], '', $actions);
        if ($form) {
            echo '<div class="mt-form-frame">';
        }
        $this->opened = true;
        $this->form = $form;
    }

    /**
     * The header of XOOPS 2.8 starts the shared administration for old modules. This module does it itself.
     *
     * @legacy-global-accessor
     */
    private function announce(): void
    {
        $GLOBALS['moduleWorkspace'] = $this;
    }

    /**
     * The start of the shared administration, for a page that has sent its header already: old modules
     * call ModuleAdmin::displayNavigation() there.
     */
    public function begin(?string $active): string
    {
        if (!$this->modern || $this->opened || $this->classicOpened) {
            return '';
        }
        $this->opened = true;
        $key = $active !== null && isset($this->pages[$active]) ? $active : ($this->route === 'index' ? 'home' : $this->route);
        $page = $this->pages[$key] ?? $this->pages['home'];

        return $this->workspace->open($key, $page['label']);
    }

    /** The end of a page that begin() has started. The caller sends the footer. */
    public function end(): void
    {
        if ($this->opened) {
            self::displayTemplate();
            echo ($this->form ? '</div>' : '') . $this->workspace->close();
            $this->opened = false;
        }
    }

    public function navigation(Admin $admin, string $script): void
    {
        if (!$this->modern) {
            $admin->displayNavigation($script);
        }
    }

    /**
     * Render the existing view inside the workspace. Core normally prepends its
     * content template before any markup echoed by the module.
     */
    public function footer(): void
    {
        if ($this->opened) {
            self::displayTemplate();
            if ($this->form) {
                echo '</div>';
            }
            echo $this->workspace->close();
            $this->opened = false;
        } elseif ($this->classicOpened) {
            self::displayTemplate();
            echo '</div>';
            $this->classicOpened = false;
        }
        \xoops_cp_footer();
    }

    /** @legacy-global-accessor */
    private static function displayTemplate(): void
    {
        $template = $GLOBALS['xoopsOption']['template_main'] ?? '';
        if (is_string($template) && $template !== '') {
            $GLOBALS['xoopsTpl']->display(str_contains($template, ':') ? $template : 'db:' . $template);
            unset($GLOBALS['xoopsOption']['template_main']);
            $GLOBALS['xoTheme']->contentTemplate = '';
        }
    }

    /**
     * The start page. It also shows min_php and min_xoops of xoops_version.php.
     *
     * @param list<array{label: string, url: string, count?: int, icon?: string, detail?: string}> $attention
     * @param array<string, int> $numbers
     * @param list<array{label: string, url: string, status: string, tone: 'neutral'|'success'|'warning'|'danger', author: string, timestamp: int, date: string, action?: array{label: string, url: string, icon?: string, count?: int, detail?: string}}>|null $activity
     */
    public function home(array $attention, array $numbers, ?array $activity, string $health): void
    {
        $module = $this->helper->getModule();
        $needs = static fn (string $key): string => is_scalar($value = $module->getInfo($key)) ? trim((string) $value) : '';
        $xoops = trim(str_ireplace('XOOPS', '', XOOPS_VERSION));
        echo $this->workspace->home(
            $attention,
            $numbers,
            $activity,
            ModuleRequirements::render($needs('min_php'), $needs('min_xoops'), PHP_VERSION, $xoops, $health) . $health,
        );
    }

    /**
     * Read and render one filtered page using the module's handler.
     *
     * @param array<string, array{label: string, field: string}> $columns
     * @param callable(\XoopsObject): Row $row
     * @param array<string, array<string, array{label: string, icon: string, key?: string, post?: bool}>> $actions
     * @param array<string, array{label: string, options: array<array-key, string>, value: int|string}> $filters
     * @param array<string, array{field: string, values: array<array-key, int|string>}> $derived
     * @param array{url: string, token: string, actions: array<string, string>}|null $bulk
     */
    public function queryTable(
        \XoopsPersistableObjectHandler $handler,
        \CriteriaCompo $criteria,
        string $idField,
        array $columns,
        callable $row,
        array $actions,
        array $filters = [],
        array $derived = [],
        int $default = 20,
        ?string $url = null,
        ?array $bulk = null,
    ): void {
        $url ??= $this->route . '.php';
        $query = mb_substr(trim(Request::getString('q', '', 'GET')), 0, 100);
        if ($query !== '' && isset($columns['title'])) {
            $criteria->add(new \Criteria($columns['title']['field'], '%' . $query . '%', 'LIKE'));
        }
        $fields = array_map(static fn (array $column): string => $column['field'], $columns);
        $sort = ResourceList::sort($criteria, ['newest' => $idField] + $fields, $idField, 'newest', 'desc');
        $sort['columns'] = array_keys($columns);
        $limit = AdminPagination::limit('workspace:' . $this->workspaceId . ':' . $url, $default);
        $page = AdminPagination::state((int) $handler->getCount($criteria), $limit, Request::getInt('start', 0, 'GET'));
        $criteria->setStart($page->offset());
        $criteria->setLimit($limit);
        $params = ['q' => $query, 'sort' => $sort['column'], 'order' => $sort['order']];
        foreach ($filters as $key => $filter) {
            $params[$key] = $filter['value'];
        }
        echo ResourceList::render([
            'url' => $url, 'query' => $query, 'filters' => $filters, 'columns' => array_map(static fn (array $col): string => $col['label'], $columns),
            'sorting' => $sort + ['rows' => $limit], 'rows' => array_map($row, ResourceList::records($handler, $criteria, $sort, $idField, $derived)),
            'actions' => $actions, 'postToken' => $this->postToken($actions), 'bulk' => $bulk, 'size' => AdminPagination::control($url, $params, $limit, $default),
            'paging' => AdminPagination::links($page, $url, $params), 'shortcuts' => $this->shortcuts, 'summary' => '',
        ]);
    }

    /**
     * Create a security token only for lists with actions that change data.
     *
     * @param array<string, array<string, array{label: string, icon: string, key?: string, post?: bool}>> $actions
     * @legacy-global-accessor
     */
    private function postToken(array $actions): string
    {
        foreach ($actions as $group) {
            if (in_array(true, array_column($group, 'post'), true)) {
                return $GLOBALS['xoopsSecurity']->getTokenHTML();
            }
        }
        return '';
    }

    /**
     * Render a controller's already-loaded records. Use query-level pagination for large lists.
     *
     * @param array<string, string> $columns Header labels in display order.
     * @param list<Row & array{id: int, sortValues?: array<string, int|string>}> $rows
     * @param array<string, array<string, array{label: string, icon: string, key?: string, post?: bool}>> $actions
     */
    public function arrayTable(array $columns, array $rows, array $actions, int $default = 20, ?string $url = null): void
    {
        $url ??= $this->route . '.php';
        $query = mb_substr(trim(Request::getString('q', '', 'GET')), 0, 100);
        if ($query !== '') {
            $rows = array_values(array_filter($rows, static fn (array $row): bool =>
                mb_stripos(implode(' ', [$row['title'], ...array_values($row['cells'] ?? [])]), $query) !== false));
        }
        $sort = Request::getCmd('sort', '', 'GET');
        $sort = isset($columns[$sort]) ? $sort : '';
        $order = Request::getCmd('order', $sort === '' ? 'desc' : 'asc', 'GET') === 'desc' ? 'desc' : 'asc';
        $direction = $order === 'desc' ? -1 : 1;
        $key = static fn (array $row): int|string => $row['sortValues'][$sort]
            ?? match ($sort) {
                'title' => $row['title'],
                '' => $row['id'],
                default => $row['cells'][$sort] ?? '',
            };
        usort($rows, static function (array $a, array $b) use ($key, $direction): int {
            $left = $key($a);
            $right = $key($b);
            $comparison = is_int($left) && is_int($right)
                ? $left <=> $right
                : strnatcasecmp((string) $left, (string) $right);
            return $direction * ($comparison ?: $a['id'] <=> $b['id']);
        });
        $limit = AdminPagination::limit('workspace:' . $this->workspaceId . ':' . $url, $default);
        $page = AdminPagination::state(count($rows), $limit, Request::getInt('start', 0, 'GET'));
        $params = ['q' => $query, 'sort' => $sort, 'order' => $order];
        echo ResourceList::render([
            'url' => $url, 'query' => $query, 'filters' => [], 'columns' => $columns,
            'sorting' => ['columns' => array_keys($columns), 'column' => $sort, 'order' => $order, 'rows' => $limit],
            'rows' => array_slice($rows, $page->offset(), $limit), 'actions' => $actions, 'postToken' => $this->postToken($actions),
            'size' => AdminPagination::control($url, $params, $limit, $default),
            'paging' => AdminPagination::links($page, $url, $params), 'shortcuts' => $this->shortcuts, 'summary' => '',
        ]);
    }

    /**
     * @param callable(\XoopsObject): array{label: string, url: string, status: string, tone: 'neutral'|'success'|'warning'|'danger', author: string} $describe
     * @return list<array{label: string, url: string, status: string, tone: 'neutral'|'success'|'warning'|'danger', author: string, timestamp: int, date: string}>
     */
    public static function recent(\XoopsPersistableObjectHandler $handler, string $dateField, callable $describe): array
    {
        $criteria = new \CriteriaCompo(new \Criteria($dateField, 0, '>'));
        $criteria->setSort($dateField);
        $criteria->setOrder('DESC');
        $criteria->setLimit(5);

        $rows = [];
        foreach ($handler->getObjects($criteria) as $record) {
            $timestamp = (int) $record->getVar($dateField, 'n');
            $rows[] = $describe($record) + ['timestamp' => $timestamp, 'date' => \formatTimestamp($timestamp, 's')];
        }
        return $rows;
    }

    public function endpoint(): void
    {
        $asset = Request::getCmd('asset', '', 'GET');
        if ($asset !== '') {
            $resource = $this->workspace->asset($asset);
            if ($resource === null) {
                Output::sendResponse('text/plain', status: 404);
            } else {
                Output::sendResponse($resource['type'] . '; charset=UTF-8', $resource['body'], ['ETag' => $resource['etag']]);
            }
            return;
        }
        if (Request::getInt('search', 0, 'GET') === 1) {
            Output::sendResponse('application/json; charset=UTF-8', $this->workspace->search(Request::getString('q', '', 'GET')));
            return;
        }
        if (Request::getInt('appearance', 0, 'GET') === 1) {
            if (Request::getMethod() === 'POST') {
                $result = $this->workspace->applySiteLook(self::security());
                \redirect_header('index.php', 2, $result['message']);
                return;
            }
            $form = $this->workspace->siteLookForm(self::security());
            if ($form !== null) {
                $this->header();
                echo $form;
                $this->footer();
                return;
            }
        }
        if (($this->pages['tools']['url'] ?? null) === 'workspace-tools.php') {
            // The buttons for the upload folders. They end here when they have done something.
            $this->uploadFolders()->handle();
        }
        if (($this->pages['tools']['url'] ?? null) === 'workspace-tools.php' && Request::getMethod() === 'GET') {
            if (!$this->modern) {
                \redirect_header('index.php', 0);
                return;
            }
            $this->header(active: 'tools');
            $this->renderTools();
            $this->footer();
            return;
        }
        Output::sendResponse('text/plain', status: 404);
    }

    /** @return array{label: string, url: string, kind: 'tools', icon: string} */
    public static function toolsPage(): array
    {
        return [
            'label' => AdminPresentation::label('', 'TOOLS'),
            'url' => 'workspace-tools.php',
            'kind' => 'tools',
            'icon' => 'screwdriver-wrench',
        ];
    }

    public function renderTools(): void
    {
        $cards = [];
        if ($this->helper->getConfig('displaySampleButton') && is_file($this->helper->path('testdata/index.php'))) {
            $cards[] = [
                'label' => AdminPresentation::label('', 'SAMPLE_DATA'),
                'icon' => 'database',
                'html' => TestdataButtons::renderHtml($this->helper, 1, false),
            ];
        }
        $folders = $this->uploadFolders()->render();
        if ($folders !== '') {
            $cards[] = [
                'label' => AdminPresentation::label('', 'UPLOAD_FOLDERS'),
                'icon' => 'folder',
                'html' => $folders,
            ];
        }
        echo $this->workspace->tools($cards);
    }

    /** A module that shows its tools on a page of its own handles the buttons in index.php, as before. */
    private function uploadFolders(): ConfiguredUploadFolders
    {
        $own = ($this->pages['tools']['url'] ?? null) === 'workspace-tools.php';

        return new ConfiguredUploadFolders($this->helper->path(''), $own ? 'workspace-tools.php' : 'index.php');
    }

    /** @legacy-global-accessor */
    private static function security(): \XoopsSecurity
    {
        return $GLOBALS['xoopsSecurity'];
    }
}
