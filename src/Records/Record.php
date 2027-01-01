<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Records;

use Xmf\FilterInput;
use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\ModuleTools\Internal\Records\Editor;
use Xoops\ModuleTools\Internal\Records\PictureInput;
use Xoops\ModuleTools\Object\DynamicObject;

/**
 * One record. The class of each table only describes its fields; forms,
 * saving and display follow from that description.
 */
abstract class Record extends DynamicObject
{
    private const TAGS = [
        'a', 'b', 'blockquote', 'br', 'code', 'div', 'em', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'i', 'img', 'li', 'ol',
        'p', 'pre', 'small', 'span', 'strong', 'sub', 'sup', 'table', 'tbody', 'td', 'th', 'thead', 'tr', 'u', 'ul',
    ];

    private const ATTRIBUTES = ['alt', 'class', 'colspan', 'height', 'href', 'rowspan', 'src', 'title', 'width'];

    /** @var array<string, true> records whose title is being put together from the records they link to */
    private static array $inProgress = [];

    public function __construct()
    {
        parent::__construct();
        $this->initVar(static::key(), XOBJ_DTYPE_INT, null, false, null, '', '', '', '', false, true, false);
        foreach (static::fields() as $field) {
            $this->define($field);
        }
        $this->titleField = static::titleField();
    }

    /** Name of the table without prefix. */
    abstract public static function table(): string;

    /** Column with the number of the record. */
    abstract public static function key(): string;

    /** Column that names the record in lists and links. */
    abstract public static function titleField(): string;

    abstract public static function label(): string;

    /** @return array<string, Field> all columns except the key */
    abstract public static function fields(): array;

    /** The helper of the module, which lies beside the classes of its records. */
    public static function helper(): ModuleHelper
    {
        $class = substr(static::class, 0, (int) strrpos(static::class, '\\')) . '\\Helper';
        if (!is_subclass_of($class, ModuleHelper::class)) {
            throw new \LogicException($class . ' has to extend ' . ModuleHelper::class . '.');
        }

        return $class::getInstance();
    }

    /** @return list<Field> */
    public static function withRole(string ...$roles): array
    {
        return array_values(array_filter(static::fields(), static fn (Field $field): bool => in_array($field->role, $roles, true)));
    }

    /** The first field with one of these roles that visitors may see. */
    public static function publicRole(string ...$roles): ?Field
    {
        return array_values(array_filter(static::withRole(...$roles), static fn (Field $field): bool => $field->public))[0] ?? null;
    }

    /** Title as plain text; records without one are known by their number. */
    public function name(): string
    {
        $title = static::titleField() === static::key() ? '' : trim(strip_tags((string) $this->getVar(static::titleField(), 'n')));

        return $title === '' ? static::label() . $this->linkedTitle() : mb_strimwidth($title, 0, 120, '…');
    }

    /** A record without a title is known by the first record it links to, or by its number. */
    private function linkedTitle(): string
    {
        $me = static::class . ' ' . $this->id();
        // Records without a title may link to each other in a circle.
        if (!isset(self::$inProgress[$me])) {
            self::$inProgress[$me] = true;
            try {
                foreach (static::fields() as $field) {
                    $target = $field->link === '' || !$field->public ? null : static::helper()::className($field->link);
                    if ($target !== null && $target::titleField() !== $target::key()) {
                        $title = static::helper()->getHandler($field->link)->publicTitle((int) $this->getVar($field->name, 'n'));
                        if ($title !== '') {
                            return ': ' . $title;
                        }
                    }
                }
            } finally {
                unset(self::$inProgress[$me]);
            }
        }

        return ' ' . $this->id();
    }

    /** Value of a field as safe HTML. Visitors see no linked records that are hidden from them. */
    public function show(string $name, bool $isAdmin = false): string
    {
        $field = static::fields()[$name];
        $value = $this->getVar($name, 'n');
        if ($value === null || $value === '' || ((int) $value === 0 && in_array($field->type, ['time', 'date', 'datetime', 'user'], true))) {
            return '';
        }

        return match (true) {
            $field->type === 'user' => \XoopsUserUtility::getUnameFromId((int) $value, false, true),
            $field->link !== '' => $this->showLink($field, (int) $value, $isAdmin),
            $field->role === 'image' => $this->showImage((string) $value),
            $field->role === 'file' => $this->showFile((string) $value),
            $field->type === 'time' => formatTimestamp((int) $value, 'm'),
            // These columns hold a wall-clock time, which is the same for every reader.
            $field->type === 'date' => date(_SHORTDATESTRING, (int) strtotime((string) $value)),
            $field->type === 'datetime' => date(_DATESTRING, (int) strtotime((string) $value)),
            $field->type === 'switch' => (int) $value === 1 ? _YES : _NO,
            $field->options !== [] => HtmlBuilder::escape($field->options[(string) $value] ?? (string) $value),
            $field->type === 'longtext' => $this->showText((string) $value),
            default => HtmlBuilder::escape((string) $value),
        };
    }

    /**
     * What a list or a block shows of this record, as plain text.
     *
     * @return array{title: string, url: string, text: string, image: string, date: string}
     */
    public function card(): array
    {
        $text = static::publicRole('text');
        $image = static::publicRole('image');
        $date = static::publicRole('starts') ?? static::publicRole('published', 'created');
        $source = $image === null ? '' : (string) $this->getVar($image->name, 'n');

        return [
            'title' => $this->name(),
            'url' => static::pageUrl($this->id()),
            'text' => $text === null ? '' : html_entity_decode(strip_tags(str_replace('<br', ' <br', $this->show($text->name))), ENT_QUOTES | ENT_HTML5),
            'image' => $source === '' ? '' : $this->fileUrl($source),
            'date' => $date === null ? '' : $this->show($date->name),
        ];
    }

    /** Name of the member who owns the record, as plain text; empty for guests. */
    public function author(): string
    {
        $owner = static::publicRole('owner');
        $id = $owner === null ? 0 : (int) $this->getVar($owner->name, 'n');

        return $id === 0 ? '' : html_entity_decode(\XoopsUserUtility::getUnameFromId($id), ENT_QUOTES | ENT_HTML5);
    }

    /** Address of an uploaded image, an image on another site, or one of the image manager. */
    public function fileUrl(string $value): string
    {
        if (PictureInput::isOnThisSite($value)) {
            return XOOPS_URL . str_replace(' ', '%20', $value);
        }

        return preg_match('~^https?://~i', $value) === 1 ? $value : $this->getImageDir() . rawurlencode($value);
    }

    /** Prepares the form elements that depend on other records. */
    public function prepareForm(bool $isAdmin): void
    {
        $this->setVarInfo(static::titleField(), 'size', 80);
        foreach (static::fields() as $field) {
            $isClosed = $field->write === 'staff' || $field->role === 'owner' || ($field->write === 'new' && !$this->isNew());
            if (!$isAdmin && ($isClosed || ($field->link !== '' && !static::helper()->allows('view', $field->link)))) {
                $this->hideFieldFromForm($field->name);
            } elseif ($field->visible !== [] && !$isAdmin) {
                // Only the administration decides what visitors see.
                $this->hideFieldFromForm($field->name);
                if ($this->isNew()) {
                    $this->setVar($field->name, $field->waiting[0] ?? $field->visible[0]);
                }
            } elseif ($field->options !== [] && $field->type !== 'choice') {
                // An old value without a name must not change unnoticed.
                $value = (string) $this->getVar($field->name, 'n');
                $this->setControl($field->name, ['name' => 'select', 'options' => $field->options + [$value => $value]]);
            } elseif ($field->link !== '') {
                $options = static::helper()->getHandler($field->link)->options($isAdmin);
                $current = (int) $this->getVar($field->name, 'n');
                if ($current > 0 && !isset($options[$current])) {
                    $options += array_fill_keys([$current], '#' . $current);
                }
                if ($field->link === self::shortName()) {
                    unset($options[$this->id()]);
                }
                $this->setControl($field->name, ['name' => 'select', 'options' => ['0' => '---'] + $options]);
            } elseif ($field->type === 'user' && !$isAdmin) {
                $this->hideFieldFromForm($field->name);
            }
        }
    }

    /** Address of the public page of a record. */
    public static function pageUrl(int $id): string
    {
        return static::helper()->url((static::helper()::PUBLIC_PAGES[static::shortName()] ?? 'index.php') . '?' . static::key() . '=' . $id);
    }

    /** Turns stored times into text that a person can edit; no date stays empty. */
    public function showDatesInForm(): void
    {
        foreach (static::fields() as $field) {
            $value = $this->getVar($field->name, 'n');
            if ($field->type === 'time' && is_numeric($value)) {
                $this->setVar($field->name, (int) $value === 0 ? '' : formatTimestamp((int) $value, 'Y-m-d H:i:s'));
            }
        }
    }

    /** Class name without namespace, as the handlers are called. */
    public static function shortName(): string
    {
        return substr((string) strrchr('\\' . static::class, '\\'), 1);
    }

    private function define(Field $field): void
    {
        $type = match ($field->type) {
            'text' => XOBJ_DTYPE_TXTBOX,
            'longtext' => XOBJ_DTYPE_TXTAREA,
            'number', 'switch', 'user' => XOBJ_DTYPE_INT,
            default => XOBJ_DTYPE_OTHER,
        };
        $isShown = !$field->isAutomatic();
        $this->initVar($field->name, $type, $field->default, $field->required && $isShown, $field->length, '', '', $field->label, '', false, true, $isShown);
        $control = match (true) {
            $field->type === 'user' => 'user',
            $field->role === 'image' => 'image',
            $field->role === 'file' => 'file',
            $field->type === 'switch' => 'yesno',
            $field->type === 'choice' => ['name' => 'select', 'options' => $field->options],
            default => null,
        };
        if ($control !== null) {
            $this->setControl($field->name, $control);
        }
    }

    private function showLink(Field $field, int $id, bool $isAdmin): string
    {
        $handler = static::helper()->getHandler($field->link);
        $title = $isAdmin ? $handler->titles([$id])[$id] ?? '' : $handler->publicTitle($id);
        if ($title === '' || !isset(static::helper()::PUBLIC_PAGES[$field->link]) || !static::helper()->allows('view', $field->link)) {
            return HtmlBuilder::escape($title);
        }

        return '<a href="' . HtmlBuilder::escape(static::helper()::className($field->link)::pageUrl($id)) . '">' . HtmlBuilder::escape($title) . '</a>';
    }

    /** Old modules store HTML and say so in the column "dohtml". Only harmless tags are shown. */
    private function showText(string $value): string
    {
        $isHtml = isset($this->vars['dohtml']) ? (int) $this->getVar('dohtml', 'n') === 1 : Editor::isHtml($value);
        if ($isHtml) {
            $value = (string) FilterInput::getInstance(self::TAGS, self::ATTRIBUTES)->process($value);
        }
        $hasBreaks = isset($this->vars['dobr']) ? (int) $this->getVar('dobr', 'n') === 1 : !$isHtml || isset($this->vars['dohtml']);

        return \MyTextSanitizer::getInstance()->displayTarea($value, $isHtml ? 1 : 0, 1, 1, 1, $hasBreaks ? 1 : 0);
    }

    private function showImage(string $value): string
    {
        return '<img class="img-fluid" src="' . HtmlBuilder::escape($this->fileUrl($value)) . '" alt="' . HtmlBuilder::escape($this->name()) . '" loading="lazy">';
    }

    private function showFile(string $value): string
    {
        return '<a href="' . HtmlBuilder::escape($this->fileUrl($value)) . '" rel="nofollow">' . HtmlBuilder::escape($value) . '</a>';
    }
}
