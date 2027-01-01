<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Records;

use Xmf\Request;
use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\ModuleTools\Admin\ModuleWorkspace;
use Xoops\ModuleTools\Admin\Workspace;
use Xoops\ModuleTools\Common\StandardConfig;
use Xoops\ModuleTools\Common\TestdataButtons;
use Xoops\ModuleTools\Internal\AdminPresentation;
use Xoops\ModuleTools\Internal\Records\RecordForm;
use Xoops\ModuleTools\Internal\Records\RightsTable;
use Xoops\ModuleTools\Internal\Records\Site;

/**
 * The administration pages, drawn in the shared ModuleTools workspace.
 */
final readonly class AdminPage
{
    private ModuleWorkspace $workspace;

    public function __construct(private ModuleHelper $helper, \XoopsUser $user)
    {
        self::useTheme((string) $helper->getConfig('adminTheme', ''));
        $pages = ['home' => ['label' => _CO_MTOOLS_RECORD_OVERVIEW, 'url' => 'index.php', 'kind' => 'home', 'icon' => 'house']];
        foreach ($helper::RECORDS as $page => $record) {
            $pages[$page] = ['label' => $helper::className($record)::label(), 'url' => $page . '.php', 'kind' => 'list', 'icon' => 'table-list'];
        }
        if ($helper::PUBLIC_PAGES !== []) {
            $pages['permissions'] = ['label' => _CO_MTOOLS_RECORD_PERMISSIONS, 'url' => 'permissions.php', 'kind' => 'settings', 'icon' => 'lock'];
        }
        $pages['about'] = ['label' => _CO_MTOOLS_RECORD_ABOUT, 'url' => 'about.php', 'kind' => 'tools', 'icon' => 'circle-info'];
        $this->workspace = new ModuleWorkspace($helper, $user, $pages);
    }

    /**
     * The preference "adminTheme" of a module can name another admin theme than the one of the site.
     *
     * @legacy-global-accessor
     */
    private static function useTheme(string $theme): void
    {
        if ($theme === '' || $theme === StandardConfig::SITE || preg_match('/^\w+$/D', $theme) !== 1 || !is_file(XOOPS_ROOT_PATH . "/modules/system/themes/{$theme}/{$theme}.php")) {
            return;
        }
        // Templates are looked up by this setting, and the frame of the page asks the other one.
        $GLOBALS['xoopsConfig']['cpanel'] = $theme;
        \xoops_load('cpanel', 'system');
        \XoopsSystemCpanel::getInstance()->loadGui($theme);
    }

    /** What waits for a review, numbers, the newest and the most read records, and the sample-data buttons. */
    public function home(): void
    {
        $waiting = [];
        $numbers = [];
        $recent = [];
        $read = [];
        foreach ($this->helper::RECORDS as $page => $record) {
            $handler = $this->helper->getHandler($record);
            $class = $handler->record();
            $numbers[$class::label()] = $handler->getCount();
            $review = $handler->reviewField();
            $count = $handler->countWaiting();
            if ($review !== null && $count > 0) {
                $waiting[] = [
                    'label' => sprintf(_CO_MTOOLS_RECORD_WAITING_FOR, $class::label()),
                    'url' => $page . '.php?' . http_build_query([$review->name => $review->waiting[0]]),
                    'icon' => 'clipboard-check',
                    'detail' => (string) $count,
                ];
            }
            foreach ($handler->mostRead(5) as $item) {
                $read[] = ['name' => $item->name(), 'url' => $page . '.php?op=edit&id=' . $item->id(), 'count' => (int) $item->getVar($handler->readField()->name ?? '', 'n')];
            }
            $date = $class::withRole('created', 'published')[0] ?? null;
            if ($date !== null && $date->type === 'time') {
                array_push($recent, ...ModuleWorkspace::recent($handler, $date->name, static fn (\XoopsObject $item): array => [
                    'label' => $item instanceof Record ? $item->name() : '',
                    'url' => $page . '.php?op=edit&id=' . (int) $item->getVar($class::key(), 'n'),
                    'status' => $class::label(),
                    'tone' => 'neutral',
                    'author' => '',
                ]));
            }
        }
        $hasReads = array_filter($this->helper::RECORDS, fn (string $record): bool => $this->helper->getHandler($record)->readField() !== null) !== [];
        usort($read, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);
        usort($recent, static fn (array $a, array $b): int => $b['timestamp'] <=> $a['timestamp']);
        $this->workspace->header();
        if (is_file($this->helper->path('testdata/index.php'))) {
            echo TestdataButtons::renderHtml($this->helper, (int) $this->helper->getConfig('displaySampleButton'));
        }
        $this->workspace->home($waiting, $numbers, array_slice($recent, 0, 8), $this->health() . ($hasReads ? $this->mostRead(array_slice($read, 0, 5)) : ''));
        $this->workspace->footer();
    }

    /** @param list<array{name: string, url: string, count: int}> $records */
    private function mostRead(array $records): string
    {
        $lines = '';
        foreach ($records as $record) {
            $lines .= '<div class="mt-line"><a href="' . HtmlBuilder::escape($record['url']) . '">' . HtmlBuilder::escape($record['name']) . '</a><span class="mt-muted">' . $record['count'] . '</span></div>';
        }

        return '<h2 style="margin-block-start: 1.2rem">' . _CO_MTOOLS_RECORD_MOST_READ . '</h2>'
            . ($lines === '' ? '<p class="mt-muted">' . _CO_MTOOLS_RECORD_NO_READS . '</p>' : $lines);
    }

    private function health(): string
    {
        $folder = XOOPS_UPLOAD_PATH . '/' . $this->helper->dirname();
        // The folder is created with the first upload.
        $isReady = is_writable(is_dir($folder) ? $folder : XOOPS_UPLOAD_PATH);

        return '<p>' . HtmlBuilder::escape($isReady ? _CO_MTOOLS_RECORD_FOLDER_READY : sprintf(_CO_MTOOLS_RECORD_FOLDER_CLOSED, $folder)) . '</p>';
    }

    /** List, form and deletion for one table. */
    public function records(string $record): void
    {
        $handler = $this->helper->getHandler($record);
        $form = new RecordForm($handler, true);
        $page = (string) array_search($record, $this->helper::RECORDS, true) . '.php';
        $id = Request::getInt('id', Request::getInt($handler->keyName, 0));
        $isPost = Request::getMethod() === 'POST';

        switch (Request::getCmd('op')) {
            case 'save':
                if ($isPost && $form->save(static fn (Record $item): bool => true)) {
                    redirect_header($page, 1, _CO_MTOOLS_RECORD_SAVED);
                }
                $this->form($form, $form->rejected() ?? $form->load($id), $page);
                break;
            case 'edit':
                $this->form($form, $form->load($id), $page);
                break;
            case 'approve':
                $this->approve($handler, $isPost ? $form->load($id) : null, $page);
                break;
            case 'delete':
                $this->delete($handler, $form->load($id), $page, $isPost);
                break;
            default:
                $this->list($handler, $page);
        }
    }

    public function permissions(): void
    {
        $page = (new RightsTable($this->helper))->page();
        $this->workspace->header();
        echo $page;
        $this->workspace->footer();
    }

    public function about(): void
    {
        $this->workspace->header();
        echo Workspace::moduleAbout($this->helper->getModule());
        $this->workspace->footer();
    }

    /** Answers the shared search, styles and settings of the workspace. */
    public function endpoint(): void
    {
        $this->workspace->endpoint();
    }

    private function form(RecordForm $form, ?Record $record, string $page): void
    {
        if ($record === null) {
            redirect_header($page, 2, _CO_MTOOLS_RECORD_NOT_FOUND);
        }
        $this->workspace->header(form: true);
        echo $form->render($record, $page, $page);
        $this->workspace->footer();
    }

    private function approve(RecordHandler $handler, ?Record $record, string $page): void
    {
        if ($record === null) {
            redirect_header($page, 2, _CO_MTOOLS_RECORD_NOT_FOUND);
        }
        $error = Site::tokenError();
        if ($error !== '') {
            redirect_header($page, 3, $error);
        }
        redirect_header($page, 1, $handler->approve($record) ? _CO_MTOOLS_RECORD_SAVED : _CO_MTOOLS_RECORD_NOT_SAVED);
    }

    private function delete(RecordHandler $handler, ?Record $record, string $page, bool $isPost): void
    {
        if ($record === null || $record->isNew()) {
            redirect_header($page, 2, _CO_MTOOLS_RECORD_NOT_FOUND);
        }
        $links = $handler->linkedFrom($record->id());
        if ($links !== []) {
            redirect_header($page, 5, sprintf(_CO_MTOOLS_RECORD_STILL_LINKED, HtmlBuilder::escape($record->name()), array_sum(array_column($links, 'count'))));
        }
        if ($isPost && Request::getInt('ok', 0, 'POST') === 1) {
            $error = Site::tokenError();
            if ($error !== '') {
                redirect_header($page, 3, $error);
            }
            redirect_header($page, 1, $handler->delete($record) ? _CO_MTOOLS_RECORD_DELETED : _CO_MTOOLS_RECORD_NOT_DELETED);
        }
        $this->workspace->header();
        xoops_confirm(['op' => 'delete', 'id' => $record->id(), 'ok' => 1], $page, sprintf(_CO_MTOOLS_RECORD_CONFIRM_DELETE, HtmlBuilder::escape($record->name())), _DELETE);
        $this->workspace->footer();
    }

    private function list(RecordHandler $handler, string $page): void
    {
        $class = $handler->record();
        $criteria = new \CriteriaCompo();
        $columns = ['title' => ['label' => isset($class::fields()[$class::titleField()]) ? $class::fields()[$class::titleField()]->label : $class::label(), 'field' => $class::titleField()]];
        $filters = [];
        foreach ($class::fields() as $field) {
            if (!$field->list || $field->name === $class::titleField()) {
                continue;
            }
            $columns[$field->name] = ['label' => $field->label, 'field' => $field->name];
            if ($field->link !== '') {
                $value = Request::getInt($field->name, 0, 'GET');
                $filters[$field->name] = [
                    'label' => $field->label,
                    'options' => ['0' => _CO_MTOOLS_RECORD_ALL] + $this->helper->getHandler($field->link)->options(),
                    'value' => $value,
                ];
                if ($value > 0) {
                    $criteria->add(new \Criteria($field->name, (string) $value));
                }
            } elseif ($field->options !== []) {
                $value = Request::getString($field->name, '', 'GET');
                $value = isset($field->options[$value]) ? $value : '';
                $filters[$field->name] = ['label' => $field->label, 'options' => ['' => _CO_MTOOLS_RECORD_ALL] + $field->options, 'value' => $value];
                if ($value !== '') {
                    $criteria->add(new \Criteria($field->name, $value));
                }
            }
        }
        $review = $handler->countWaiting() > 0 ? $handler->reviewField() : null;
        $actions = $review === null ? [] : ['approve' => ['label' => _CO_MTOOLS_RECORD_APPROVE, 'icon' => 'circle-check', 'post' => true]];
        $add = ['label' => sprintf(_CO_MTOOLS_RECORD_ADD_RECORD, $class::label()), 'url' => $page . '?op=edit', 'icon' => 'plus', 'primary' => true];
        $this->workspace->header([$add]);
        if (!Workspace::isModern($this->helper)) {
            // The header of the classic look has no place for buttons.
            echo '<div class="mt-page-actions">', AdminPresentation::link($add, 'mt-button mt-primary'), '</div>';
        }
        $this->workspace->queryTable(
            $handler,
            $criteria,
            $class::key(),
            $columns,
            static function (\XoopsObject $item) use ($columns, $page, $review): array {
                assert($item instanceof Record);
                $cells = [];
                foreach (array_diff_key($columns, ['title' => true]) as $name => $column) {
                    $cells[$name] = html_entity_decode(strip_tags($item->show($name, true)), ENT_QUOTES | ENT_HTML5);
                }
                $url = $page . '?id=' . $item->id() . '&op=';
                $isWaiting = $review !== null && in_array((string) $item->getVar($review->name, 'n'), $review->waiting, true);

                return ['id' => $item->id(), 'title' => $item->name(), 'url' => $url . 'edit', 'cells' => $cells, 'actions' => ['edit' => $url . 'edit', 'delete' => $url . 'delete'] + ($isWaiting ? ['approve' => $url . 'approve'] : [])];
            },
            ['record' => $actions + ['edit' => ['label' => _EDIT, 'icon' => 'pen'], 'delete' => ['label' => _DELETE, 'icon' => 'trash']]],
            $filters,
            url: $page,
        );
        $this->workspace->footer();
    }
}
