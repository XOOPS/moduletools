<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Records;

use Xmf\Request;
use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\ModuleTools\Common\Output;
use Xoops\ModuleTools\Internal\Records\RecordForm;
use Xoops\ModuleTools\Internal\Records\Site;
use Xoops\ModuleTools\Internal\Records\Tags;

/**
 * The public pages: overview, list, one record, and the form.
 *
 * prepare() runs before the theme starts and may redirect. show() then gives
 * the template everything in one variable, so no name collides with the theme.
 */
final class PublicPage
{
    private const PER_PAGE = 10;

    /** @var array<string, mixed> */
    private array $view = [];

    private string $title = '';

    private string $description = '';

    /** One record is shown, so comments may follow it. */
    private bool $isRecord = false;

    public function __construct(private readonly ModuleHelper $helper)
    {
    }

    /** @return string template of the overview */
    public function overview(): string
    {
        $groups = [];
        foreach ($this->helper::PUBLIC_PAGES as $record => $page) {
            if (!$this->helper->allows('view', $record)) {
                continue;
            }
            $handler = $this->helper->getHandler($record);
            $criteria = $handler->visible();
            $count = $handler->getCount($criteria);
            $handler->sort($criteria);
            $criteria->setLimit(5);
            $groups[] = [
                'label' => $handler->record()::label(),
                'url' => $page,
                'count' => $count,
                'items' => array_map(static fn (Record $item): array => $item->card(), $handler->getObjects($criteria)),
            ];
        }
        $this->view = ['groups' => $groups];

        return $this->helper->dirname() . '_index.tpl';
    }

    /**
     * A page of the module's own code, with the menu and the look of the others.
     *
     * @param string $html safe HTML
     * @return string template
     */
    public function own(string $title, string $html): string
    {
        $this->title = $title;
        $this->view = ['own' => $html];

        return $this->helper->dirname() . '_own.tpl';
    }

    /** @return string template of the page that was asked for */
    public function records(string $record): string
    {
        $handler = $this->helper->getHandler($record);
        $id = Request::getInt($handler->keyName, 0);

        return match (Request::getCmd('op')) {
            'edit' => $this->edit($handler, $record, $id),
            'save' => $this->save($handler, $record, $id),
            'delete' => $this->delete($handler, $record, $id),
            default => $id > 0 ? $this->one($handler, $record, $id) : $this->list($handler, $record),
        };
    }

    public function showsRecord(): bool
    {
        return $this->isRecord;
    }

    public function show(\XoopsTpl $template): void
    {
        $menu = [];
        foreach ($this->helper::PUBLIC_PAGES as $record => $page) {
            if ($this->helper->allows('view', $record)) {
                $menu[] = ['label' => $this->helper::className($record)::label(), 'url' => $page, 'active' => basename(Request::getString('SCRIPT_NAME', '', 'SERVER')) === $page];
            }
        }
        $moduleName = (string) $this->helper->getModule()->getVar('name');
        $template->assign($this->helper->dirname(), ['menu' => $menu, 'module' => $moduleName, 'title' => $this->title] + $this->view);
        $template->assign('xoops_pagetitle', HtmlBuilder::escape($this->title === '' ? $moduleName : $this->title . ' - ' . $moduleName));
        if ($this->description !== '') {
            Output::metaDescription($this->description);
        }
        Site::addStylesheet($this->helper->url('assets/css/style.css'));
    }

    /** Title of a record that somebody comments on. Leaves the page when the visitor may not see it. */
    public function commentedTitle(string $record, int $id): string
    {
        $this->require('view', $record);

        return $this->visible($this->helper->getHandler($record), $record, $id)->name();
    }

    private function list(RecordHandler $handler, string $record): string
    {
        $this->require('view', $record);
        $class = $handler->record();
        $criteria = $handler->visible();
        $query = [];
        $filter = '';
        foreach ($class::fields() as $field) {
            $value = $field->link === '' || !$field->public ? 0 : Request::getInt($field->name, 0, 'GET');
            if ($value > 0) {
                $filter = $this->helper->getHandler($field->link)->publicTitle($value);
                if ($filter === '') {
                    // The list must not tell what belongs to a record that is hidden from this visitor.
                    $this->notFound($this->helper::PUBLIC_PAGES[$record]);
                }
                $criteria->add(new \Criteria($field->name, (string) $value));
                $query[$field->name] = $value;
            }
        }
        $total = $handler->getCount($criteria);
        $start = max(0, Request::getInt('start', 0, 'GET'));
        $handler->sort($criteria);
        $criteria->setLimit(self::PER_PAGE);
        $criteria->setStart($start);
        $this->title = $class::label() . ($filter === '' ? '' : ': ' . $filter);
        $this->view = [
            'own' => $handler->rules()->list(),
            'items' => array_map(static fn (Record $item): array => $item->card(), $handler->getObjects($criteria)),
            'total' => $total,
            'start' => $start,
            'limit' => self::PER_PAGE,
            'pages' => $this->helper::PUBLIC_PAGES[$record] . '?' . http_build_query([...$query, 'start' => '']) . '{start}',
            'add' => $this->helper->allows('submit', $record) ? $this->helper::PUBLIC_PAGES[$record] . '?' . http_build_query([...$query, 'op' => 'edit']) : '',
        ];

        return $this->helper->dirname() . '_list.tpl';
    }

    private function one(RecordHandler $handler, string $record, int $id): string
    {
        $this->require('view', $record);
        $item = $this->visible($handler, $record, $id);
        $handler->countView($item);
        $class = $handler->record();
        $texts = [];
        $facts = [];
        $image = '';
        foreach ($class::fields() as $field) {
            $value = $field->name === $class::titleField() || !$field->public || ($field->visible !== [] && !$handler->isPersonal()) || in_array($field->role, ['ip', 'internal', 'weight', 'updated'], true) ? '' : $item->show($field->name);
            if ($value === '') {
                continue;
            }
            if ($field->role === 'image' && $image === '') {
                $image = $value;
            } elseif ($field->type === 'longtext') {
                $texts[] = ['label' => $field->role === 'text' ? '' : $field->label, 'html' => $value];
            } else {
                $facts[] = ['label' => $field->label, 'html' => $value];
            }
        }
        $tags = Tags::links($item);
        if ($tags !== '') {
            $facts[] = ['label' => _CO_MTOOLS_RECORD_TAGS, 'html' => $tags];
        }
        $page = $this->helper::PUBLIC_PAGES[$record];
        $this->isRecord = true;
        $this->title = $item->name();
        $this->description = mb_strimwidth(trim(strip_tags($texts[0]['html'] ?? '')), 0, 160, '…');
        $this->view = [
            'label' => $class::label(),
            'url' => $page,
            'image' => $image,
            'texts' => $texts,
            'facts' => $facts,
            'own' => $handler->rules()->page($item),
            'related' => $this->related($handler, $id),
            'edit' => $this->helper->allows('edit', $record) ? $item::pageUrl($id) . '&op=edit' : '',
            'delete' => $this->helper->allows('delete', $record) ? $item::pageUrl($id) . '&op=delete' : '',
        ];

        return $this->helper->dirname() . '_show.tpl';
    }

    /** @return list<array{label: string, count: int, url: string, items: list<array<string, string>>}> records that link to this one */
    private function related(RecordHandler $handler, int $id): array
    {
        $related = [];
        foreach ($handler->linkedFrom($id) as $key => $link) {
            $record = explode('.', $key)[0];
            if (in_array($record, $this->helper::LINK_TABLES, true)) {
                array_push($related, ...$this->connected($link['handler'], $link['field'], $id));
            }
            if (!isset($this->helper::PUBLIC_PAGES[$record]) || !$this->helper->allows('view', $record) || !$link['handler']->record()::fields()[$link['field']]->public) {
                continue;
            }
            $criteria = $link['handler']->visible();
            $criteria->add(new \Criteria($link['field'], (string) $id));
            $count = $link['handler']->getCount($criteria);
            $link['handler']->sort($criteria);
            $criteria->setLimit(self::PER_PAGE);
            if ($count > 0) {
                $related[] = [
                    'label' => $link['handler']->record()::label(),
                    'count' => $count,
                    'url' => $this->helper::PUBLIC_PAGES[$record] . '?' . $link['field'] . '=' . $id,
                    'items' => array_map(static fn (Record $item): array => $item->card(), $link['handler']->getObjects($criteria)),
                ];
            }
        }

        return $related;
    }

    /**
     * Records on the other side of a table that only connects two others.
     *
     * @return list<array{label: string, count: int, url: string, items: list<array<string, string>>}>
     */
    private function connected(RecordHandler $links, string $from, int $id): array
    {
        $groups = [];
        foreach ($links->record()::fields() as $field) {
            if ($field->link === '' || !$field->public || $field->name === $from || !isset($this->helper::PUBLIC_PAGES[$field->link]) || !$this->helper->allows('view', $field->link)) {
                continue;
            }
            $open = $links->visible();
            $open->add(new \Criteria($from, (string) $id));
            $ids = array_map(static fn (Record $link): int => (int) $link->getVar($field->name, 'n'), $links->getObjects($open));
            if ($ids === []) {
                continue;
            }
            $handler = $this->helper->getHandler($field->link);
            $criteria = $handler->visible();
            $criteria->add(new \Criteria($handler->keyName, array_unique($ids), 'IN'));
            $count = $handler->getCount($criteria);
            $handler->sort($criteria);
            $criteria->setLimit(self::PER_PAGE);
            $items = array_map(static fn (Record $item): array => $item->card(), $handler->getObjects($criteria));
            if ($items !== []) {
                $groups[] = ['label' => $handler->record()::label(), 'count' => $count, 'url' => $this->helper::PUBLIC_PAGES[$field->link], 'items' => $items];
            }
        }

        return $groups;
    }

    private function edit(RecordHandler $handler, string $record, int $id): string
    {
        $this->require($id > 0 ? 'edit' : 'submit', $record);
        $this->requireOwn($handler, $id);
        $form = new RecordForm($handler, false);
        $item = $form->load($id);
        if ($item === null) {
            $this->notFound($this->helper::PUBLIC_PAGES[$record]);
        }
        if ($item->isNew()) {
            $this->preset($item);
        }

        return $this->form($form, $item, $this->helper::PUBLIC_PAGES[$record]);
    }

    /** A link such as "?op=edit&category=3" opens the form with the category filled in. */
    private function preset(Record $item): void
    {
        foreach ($item::fields() as $field) {
            $value = $field->link === '' ? 0 : Request::getInt($field->name, 0, 'GET');
            if ($value > 0 && $this->helper->getHandler($field->link)->publicTitle($value) !== '') {
                $item->setVar($field->name, $value);
            }
        }
    }

    private function save(RecordHandler $handler, string $record, int $id): string
    {
        $this->require($id > 0 ? 'edit' : 'submit', $record);
        $this->requireOwn($handler, $id);
        $page = $this->helper::PUBLIC_PAGES[$record];
        $form = new RecordForm($handler, false);
        // Checked again for the record that the form names.
        $mayStore = fn (Record $item): bool => $this->helper->allows($item->isNew() ? 'submit' : 'edit', $record)
            && ($item->isNew() || !$handler->isPersonal() || $handler->isVisible($item->id()));
        if ($form->save($mayStore)) {
            if ($id === 0 && $handler->reviewField() !== null) {
                redirect_header($page, 4, _CO_MTOOLS_RECORD_WAITING_SAVED);
            }
            redirect_header($id > 0 && $handler->isVisible($id) ? $handler->record()::pageUrl($id) : $page, 1, _CO_MTOOLS_RECORD_SAVED);
        }
        $item = $form->rejected();
        if ($item === null) {
            redirect_header($page, 3, _NOPERM);
        }

        return $this->form($form, $item, $page);
    }

    private function delete(RecordHandler $handler, string $record, int $id): string
    {
        $this->require('delete', $record);
        $this->requireOwn($handler, $id);
        $page = $this->helper::PUBLIC_PAGES[$record];
        $item = (new RecordForm($handler, false))->load($id);
        if ($item === null || $item->isNew()) {
            $this->notFound($page);
        }
        if (Request::getMethod() === 'POST') {
            $error = Site::tokenError();
            if ($error !== '') {
                redirect_header($page, 3, $error);
            }
            $links = $handler->linkedFrom($id);
            if ($links !== []) {
                redirect_header($item::pageUrl($id), 5, sprintf(_CO_MTOOLS_RECORD_STILL_LINKED, HtmlBuilder::escape($item->name()), array_sum(array_column($links, 'count'))));
            }
            redirect_header($page, 1, $handler->delete($item) ? _CO_MTOOLS_RECORD_DELETED : _CO_MTOOLS_RECORD_NOT_DELETED);
        }
        $this->title = $item->name();
        $this->view = [
            'question' => sprintf(_CO_MTOOLS_RECORD_CONFIRM_DELETE, $item->name()),
            'url' => $page,
            'key' => $handler->keyName,
            'id' => $id,
            'back' => $item::pageUrl($id),
        ];

        return $this->helper->dirname() . '_delete.tpl';
    }

    private function form(RecordForm $form, Record $item, string $page): string
    {
        $this->title = $item::label();
        $this->view = ['form' => $form->render($item, $page, $page)];

        return $this->helper->dirname() . '_form.tpl';
    }

    private function visible(RecordHandler $handler, string $record, int $id): Record
    {
        $criteria = $handler->visible();
        $criteria->add(new \Criteria($handler->keyName, (string) $id));

        return $handler->getObjects($criteria)[0] ?? $this->notFound($this->helper::PUBLIC_PAGES[$record]);
    }

    private function require(string $right, string $record): void
    {
        if (!$this->helper->allows($right, $record)) {
            $this->refuse();
        }
    }

    /** Members change only their own records, and a guest has none. */
    private function requireOwn(RecordHandler $handler, int $id): void
    {
        if ($handler->isPersonal() && (Site::user() === null || ($id > 0 && !$handler->isVisible($id)))) {
            $this->refuse();
        }
    }

    /** Leaves the page. Guests are asked to sign in. */
    private function refuse(): never
    {
        redirect_header(Site::user() === null ? XOOPS_URL . '/user.php' : 'index.php', 3, _NOPERM);
        exit;
    }

    private function notFound(string $page): never
    {
        redirect_header($page, 2, _CO_MTOOLS_RECORD_NOT_FOUND);
        exit;
    }
}
