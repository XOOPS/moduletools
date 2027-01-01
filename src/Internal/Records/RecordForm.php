<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal\Records;

use Xmf\Request;
use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\ModuleTools\Admin\ObjectController;
use Xoops\ModuleTools\Records\Field;
use Xoops\ModuleTools\Records\Record;
use Xoops\ModuleTools\Records\RecordHandler;

/**
 * Shows, checks and saves the form of a record, in the administration and on
 * public pages alike.
 *
 * @internal
 */
final class RecordForm
{
    /** @var list<string> */
    private array $errors = [];

    private ?Record $record = null;

    /** Whether this person may save the record that was sent. */
    private bool $isAllowed = false;

    public function __construct(private readonly RecordHandler $handler, private readonly bool $isAdmin)
    {
    }

    /** Loads a record, or null when there is none with this number. */
    public function load(int $id): ?Record
    {
        $record = $id > 0 ? $this->handler->get($id) : $this->handler->create();

        return $record instanceof Record && ($id === 0 || !$record->isNew()) ? $record : null;
    }

    /**
     * Saves the posted form. After an error the typed values stay in the form.
     *
     * @param callable(Record): bool $mayStore
     */
    public function save(callable $mayStore): bool
    {
        \xoops_load('XoopsMediaUploader');
        PictureInput::dropUnused();
        self::nameUploads();
        $this->isAllowed = false;
        $authorize = function (\XoopsObject $record) use ($mayStore): bool {
            assert($record instanceof Record);
            $this->handler->valuesBeforeForm = $this->isAdmin ? null : array_map(
                static fn (Field $field): string => (string) $record->getVar($field->name, 'n'),
                $record::fields(),
            );
            $record->prepareForm($this->isAdmin);
            $this->record = $record;

            return $this->isAllowed = $mayStore($record);
        };
        $controller = new ObjectController($this->handler);
        $this->handler->isForm = true;
        try {
            if ($controller->storeFromDefaultForm('', '', null, authorize: $authorize, userSide: true) !== false) {
                if ($this->record !== null) {
                    Tags::save($this->record);
                }

                return true;
            }
        } catch (\RuntimeException $problem) {
            if ($this->record !== null) {
                // Not about the form: something failed while the record was saved, or after it.
                throw $problem;
            }
            // The form was open for too long. Show it again with the typed values.
            $record = $this->load(Request::getInt($this->handler->keyName, 0, 'POST'));
            if ($record !== null && $authorize($record)) {
                $controller->postDataToObject($record);
                $this->handler->rules()->posted($record);
                $record->setErrors(_CO_MTOOLS_RECORD_EXPIRED);
            }
        } finally {
            $this->handler->isForm = false;
            $this->handler->valuesBeforeForm = null;
        }
        PictureInput::forgetCopies();
        if ($this->record !== null && $this->isAllowed) {
            $this->errors = $this->record->getErrors();
        }
        $this->errors = $this->errors === [] ? [_NOPERM] : $this->errors;

        return false;
    }

    /** Two files of the same name must not replace each other. */
    private static function nameUploads(): void
    {
        foreach ($_FILES as $field => $file) {
            if (is_string($file['name']) && $file['name'] !== '') {
                $_FILES[$field]['name'] = bin2hex(random_bytes(4)) . '-' . $file['name'];
            }
        }
    }

    /** The record with the values that could not be saved, or null when this person may not change it. */
    public function rejected(): ?Record
    {
        return $this->isAllowed ? $this->record : null;
    }

    /** The browser shows its own calendar for these fields, in the language of the person. */
    private static function calendar(Field $field, Record $record, bool $isRequired): \XoopsFormLabel
    {
        $value = (string) $record->getVar($field->name, 'n');
        $time = $value === '' || str_starts_with($value, '0000') ? false : strtotime($value);
        $isDay = $field->type === 'date';
        // Seconds are shown only when there are some, so that they are not lost.
        $hasSeconds = $time !== false && !$isDay && date('s', $time) !== '00';
        $shown = $time === false ? '' : date($isDay ? 'Y-m-d' : ($hasSeconds ? 'Y-m-d\TH:i:s' : 'Y-m-d\TH:i'), $time);

        return new \XoopsFormLabel($field->label, '<input class="form-control" style="border: 1px solid #aab; border-radius: .3rem; padding: .25rem .5rem; inline-size: auto"'
            . ' type="' . ($isDay ? 'date' : 'datetime-local') . '" name="' . $field->name . '" id="' . $field->name . '" value="' . $shown . '"'
            . ($hasSeconds ? ' step="1"' : '') . ($isRequired ? ' required' : '') . ' aria-label="' . HtmlBuilder::escape($field->label) . '">', $field->name);
    }

    /** The element for a file has its name inside a tray. */
    private static function nameOf(object $element): string
    {
        if ($element instanceof \XoopsFormElementTray) {
            foreach ($element->getElements() as $inner) {
                if ($inner instanceof \XoopsFormFile) {
                    return (string) $inner->getName(false);
                }
            }
        }

        return $element instanceof \XoopsFormElement ? (string) $element->getName(false) : '';
    }

    private static function addBeforeButtons(\XoopsForm $form, \XoopsFormElement $element): void
    {
        $at = count($form->_elements);
        foreach ($form->_elements as $i => $other) {
            if (is_object($other) && ($other instanceof \XoopsFormButton || $other instanceof \XoopsFormElementTray && $other->getCaption() === '')) {
                $at = $i;
                break;
            }
        }
        array_splice($form->_elements, $at, 0, [$element]);
    }

    public function render(Record $record, string $action, string $cancel): string
    {
        \xoops_load('XoopsFormLoader');
        $record->prepareForm($this->isAdmin);
        $record->showDatesInForm();
        $title = $record->isNew()
            ? sprintf(_CO_MTOOLS_RECORD_ADD_RECORD, $record::label())
            : sprintf(_CO_MTOOLS_RECORD_EDIT_RECORD, HtmlBuilder::escape($record->name()));
        $errors = $this->errors === [] ? '' : '<div class="errorMsg alert alert-danger" role="alert">' . implode('<br>', array_map(HtmlBuilder::escape(...), $this->errors)) . '</div>';

        $form = $record->getForm($title, 'save', $action, cancelAction: $cancel);
        foreach ($form->_elements as $i => $element) {
            if (!is_object($element)) {
                continue;
            }
            $name = self::nameOf($element);
            $field = $record::fields()[$name] ?? null;
            $own = $this->handler->rules()->control($name, $record)
                ?? match (true) {
                    $field === null => null,
                    in_array($field->type, ['date', 'datetime', 'time'], true) => self::calendar($field, $record, (bool) $element->_required),
                    $field->role === 'image' => PictureInput::element($field, $record),
                    $field->type === 'longtext' => Editor::element($field, $record, $this->isAdmin),
                    default => null,
                };
            if ($own !== null) {
                $own->_required = $element->_required;
                $form->_elements[$i] = $own;
            }
        }

        $tags = Tags::element($record);
        if ($tags !== null) {
            self::addBeforeButtons($form, $tags);
        }

        return $errors . $form->render();
    }
}
