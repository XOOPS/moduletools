<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Records;

use Xoops\ModuleTools\Internal\Records\OpenLink;
use Xoops\ModuleTools\Internal\Records\PictureInput;
use Xoops\ModuleTools\Internal\Records\Site;
use Xoops\ModuleTools\Internal\Records\Tags;
use Xoops\ModuleTools\Persistence\PersistableHandler;

/**
 * Loads and saves the records of one table.
 *
 * @method list<Record> getObjects(?\CriteriaElement $criteria = null, bool $id_as_key = false, bool $as_object = true)
 */
abstract class RecordHandler extends PersistableHandler
{
    /** @var array<int, string> titles that were already read */
    private array $titles = [];

    /** @var array<int, bool> records that were already checked */
    private array $visible = [];

    private ?Rules $rules = null;

    /** A form is being saved, so own form elements have to be read. */
    public bool $isForm = false;

    /**
     * Values that the record had before a visitor sent the form; null for every other way of saving.
     *
     * @internal
     * @var array<string, string>|null
     */
    public ?array $valuesBeforeForm = null;

    /** @param class-string<Record> $record */
    public function __construct(\XoopsDatabase $db, private readonly string $record)
    {
        parent::__construct($db, $record::shortName(), $record::key(), $record::titleField(), false, $record::helper()->dirname(), $record::table(), $record);
        $this->_itemname = strtolower($record::shortName());
        $this->setUploaderConfig(
            mimeTypes: ['image/jpeg', 'image/png', 'image/gif', 'image/webp', ...($record::withRole('file') === [] ? [] : ['application/pdf', 'application/zip', 'text/plain'])],
            maxFileSize: 5_000_000,
            maxWidth: 6000,
            maxHeight: 6000,
        );
    }

    /**
     * Checks the values, fills the automatic fields and saves.
     */
    public function insert(\XoopsObject $object, $force = true)
    {
        assert($object instanceof Record);
        $before = $this->isForm ? $this->valuesBeforeForm : null;
        $this->valuesBeforeForm = null;
        if ($this->isForm) {
            $this->isForm = false;
            PictureInput::read($object);
            $this->rules()->posted($object);
        }
        $empty = [];
        foreach ($this->record::fields() as $field) {
            $this->fill($object, $field);
            if (!$this->check($object, $field)) {
                $empty[] = $field->name;
            }
        }
        if ($before !== null) {
            $this->checkOffered($object, $before);
        }
        $this->checkOrder($object);
        if ($object->hasError()) {
            return false;
        }
        $lock = $this->rules()->lock($object);
        if ($lock !== '' && !$this->lock($lock)) {
            $object->setErrors(_CO_MTOOLS_RECORD_BUSY);

            return false;
        }
        try {
            foreach ($this->rules()->check($object) as $problem) {
                $object->setErrors($problem);
            }
            if ($object->hasError()) {
                return false;
            }
            $isNew = $object->isNew();
            $id = $this->store($object, $empty, $force);
            if ((bool) $id) {
                $this->titles = [];
                $this->visible = [];
                $this->rules()->saved($object, $isNew);
            }

            return $id;
        } finally {
            if ($lock !== '') {
                $this->unlock($lock);
            }
        }
    }

    public function helper(): ModuleHelper
    {
        return $this->record::helper();
    }

    /** What the module's own code adds to this table. */
    public function rules(): Rules
    {
        if ($this->rules === null) {
            $class = substr($this->record, 0, (int) strrpos($this->record, '\\')) . '\\Own\\' . $this->record::shortName() . 'Rules';
            $this->rules = is_subclass_of($class, Rules::class) ? new $class() : new Rules();
        }

        return $this->rules;
    }

    /** @param list<string> $empty columns that have to become NULL */
    private function store(Record $object, array $empty, mixed $force): mixed
    {
        // The object layer counts bytes, so "ü" would count twice. check() has counted characters.
        $lengths = array_column($object->vars, 'maxlength');
        $names = array_keys($object->vars);
        foreach ($names as $name) {
            $object->vars[$name]['maxlength'] = null;
        }
        try {
            $id = parent::insert($object, $force);
        } finally {
            foreach (array_combine($names, $lengths) as $name => $length) {
                $object->vars[$name]['maxlength'] = $length;
            }
        }
        if ($id && $empty !== [] && !$object->isNew()) {
            // The object layer cannot write NULL.
            $columns = implode(', ', array_map(static fn (string $name): string => "`{$name}` = NULL", $empty));
            if ($this->db->exec("UPDATE `{$this->table}` SET {$columns} WHERE `{$this->keyName}` = " . (int) $id) === false) {
                $object->setErrors($this->db->error());

                return false;
            }
        }

        return $id;
    }

    /**
     * Refuses to delete a record that others still link to.
     */
    public function delete(\XoopsObject $object, $force = false)
    {
        assert($object instanceof Record);
        $id = $object->id();
        if ($this->linkedFrom($id) !== [] || !parent::delete($object, $force)) {
            return false;
        }
        if ($this->helper()::COMMENTED === $this->record::shortName()) {
            xoops_comment_delete((int) $this->helper()->getModule()->getVar('mid'), $id);
        }
        Tags::forget($object);
        $this->rules()->deleted($object);

        return true;
    }

    /**
     * Records of other tables that link to this one.
     *
     * @return array<string, array{handler: self, field: string, count: int}> by class and field
     */
    public function linkedFrom(int $id): array
    {
        $found = [];
        foreach ($this->helper()::RECORDS as $name) {
            /** @var class-string<Record> $class */
            $class = $this->helper()::className($name);
            foreach ($class::fields() as $field) {
                if ($field->link !== $this->record::shortName()) {
                    continue;
                }
                $handler = $this->helper()->getHandler($name);
                $count = $handler->getCount(new \Criteria($field->name, (string) $id));
                if ($count > 0) {
                    $found["{$name}.{$field->name}"] = ['handler' => $handler, 'field' => $field->name, 'count' => $count];
                }
            }
        }

        return $found;
    }

    /** @return class-string<Record> */
    public function record(): string
    {
        return $this->record;
    }

    /**
     * Titles of some records as plain text.
     *
     * @param array<int> $ids
     * @return array<int, string>
     */
    public function titles(array $ids): array
    {
        $missing = array_diff(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)), array_keys($this->titles));
        if ($missing !== []) {
            foreach ($this->getObjects(new \Criteria($this->keyName, $missing, 'IN')) as $record) {
                $this->titles[$record->id()] = $record->name();
            }
        }

        return array_intersect_key($this->titles, array_flip($ids));
    }

    /**
     * Title of a record as plain text, or nothing when this visitor may not see
     * it. A table without a public page has no rights of its own, so its names
     * belong to the records that link to them.
     */
    public function publicTitle(int $id): string
    {
        return $this->isOpen() && $this->isVisible($id) ? $this->titles([$id])[$id] ?? '' : '';
    }

    /** Whether this visitor may read the table at all. */
    public function isOpen(): bool
    {
        $record = $this->record::shortName();

        return !isset($this->helper()::PUBLIC_PAGES[$record]) || $this->helper()->allows('view', $record);
    }

    /** @return array<int, string> titles in alphabetical order, for choice fields; only an administrator gets hidden records */
    public function options(bool $isAdmin = true): array
    {
        $options = [];
        foreach ($this->getObjects($isAdmin ? null : $this->visible()) as $record) {
            $options[$record->id()] = $record->name();
        }
        natcasesort($options);

        return $options;
    }

    /**
     * What this visitor may see: with a public status, published, not expired,
     * and not in a closed category.
     *
     * @param list<string> $above classes that already limit this one, so a circle of links ends
     */
    public function visible(array $above = []): \CriteriaCompo
    {
        $criteria = new \CriteriaCompo();
        if ($this->isPersonal()) {
            // Their owner sees them in every state, and nobody else does.
            $owner = $this->record::withRole('owner')[0] ?? null;
            $criteria->add(new \Criteria($owner === null ? $this->keyName : $owner->name, Site::user() === null ? [] : [Site::userId()], 'IN'));

            return $criteria;
        }
        foreach ($this->record::fields() as $field) {
            if ($field->visible !== []) {
                $criteria->add(self::oneOf($field->name, $field->visible));
            }
        }
        foreach ($this->record::withRole('published') as $field) {
            $criteria->add(new \Criteria($field->name, $this->now($field), '<='));
        }
        foreach ($this->record::withRole('expires') as $field) {
            $end = new \CriteriaCompo(new \Criteria($field->name, $this->now($field), '>'));
            if ($field->type === 'time') {
                $end->add(new \Criteria($field->name, '0'), 'OR');
            } elseif ($field->nullable) {
                $end->add(new \Criteria($field->name, '', 'IS NULL'), 'OR');
            }
            $criteria->add($end);
        }
        $above[] = $this->record::shortName();
        foreach ($this->record::fields() as $field) {
            if ($field->limits && !in_array($field->link, $above, true)) {
                $criteria->add(new OpenLink($field->name, $this->helper()->getHandler($field->link), $above));
            }
        }

        return $criteria;
    }

    /** Whether each member has to do only with the own records. */
    public function isPersonal(): bool
    {
        return in_array($this->record::shortName(), $this->helper()::PERSONAL, true);
    }

    public function isVisible(int $id): bool
    {
        if (!isset($this->visible[$id])) {
            $criteria = $this->visible();
            $criteria->add(new \Criteria($this->keyName, (string) $id));
            $this->visible[$id] = $this->getCount($criteria) > 0;
        }

        return $this->visible[$id];
    }

    /** The column whose values let a record wait for a review, or null when nothing waits. */
    public function reviewField(): ?Field
    {
        return array_values(array_filter($this->record::fields(), static fn (Field $field): bool => $field->waiting !== []))[0] ?? null;
    }

    /** Number of records that wait for a review. */
    public function countWaiting(): int
    {
        $field = $this->reviewField();

        return $field === null ? 0 : $this->getCount(self::oneOf($field->name, $field->waiting));
    }

    /** Makes a waiting record public. */
    public function approve(Record $record): bool
    {
        $field = $this->reviewField();
        if ($field === null || !in_array((string) $record->getVar($field->name, 'n'), $field->waiting, true)) {
            return false;
        }
        $record->setVar($field->name, $field->visible[0]);

        return (bool) $this->insert($record);
    }

    /** The column that counts how often a record was read, or null. */
    public function readField(): ?Field
    {
        return array_values(array_filter($this->record::withRole('counter'), static fn (Field $field): bool => preg_match('/(counter|hits|views|reads)$/', $field->name) === 1))[0] ?? null;
    }

    /**
     * What visitors read most.
     *
     * @return list<Record>
     */
    public function mostRead(int $limit): array
    {
        $field = $this->readField();
        if ($field === null) {
            return [];
        }
        $criteria = $this->visible();
        $criteria->add(new \Criteria($field->name, '0', '>'));
        $criteria->setSort($field->name);
        $criteria->setOrder('DESC');
        $criteria->setLimit($limit);

        return $this->getObjects($criteria);
    }

    /** Newest first, or in the order that the administrator set. */
    public function sort(\CriteriaElement $criteria): void
    {
        $weight = $this->record::withRole('weight')[0] ?? null;
        $date = $this->record::withRole('starts')[0] ?? $this->record::withRole('published', 'created')[0] ?? null;
        $criteria->setSort($weight->name ?? $date->name ?? $this->keyName);
        $criteria->setOrder($weight === null ? 'DESC' : 'ASC');
    }

    public function countView(Record $record): void
    {
        $field = $this->readField();
        if ($field !== null) {
            $this->db->exec("UPDATE `{$this->table}` SET `{$field->name}` = `{$field->name}` + 1 WHERE `{$this->keyName}` = " . $record->id());
        }
    }

    private function fill(Record $record, Field $field): void
    {
        $isNew = $record->isNew();
        $isEmpty = in_array($record->getVar($field->name, 'n'), [null, '', 0, '0'], true);
        if ($field->role === 'updated' || ($field->role === 'created' && $isNew) || ($field->role === 'published' && $isEmpty)) {
            $record->setVar($field->name, $this->now($field));
        } elseif ($field->role === 'owner' && $isNew && $isEmpty && Site::user() !== null) {
            $record->setVar($field->name, Site::userId());
        } elseif ($field->role === 'ip' && $isNew && $field->type === 'text') {
            $record->setVar($field->name, (string) \Xmf\IPAddress::fromRequest()->asReadable());
        }
    }

    /** @return bool false when the column has to become NULL */
    private function check(Record $record, Field $field): bool
    {
        // getVar() would make 0 from a text and from an emptied number.
        $value = $record->vars[$field->name]['value'];
        if ($field->link !== '') {
            $id = (int) $value;
            if ($value === null && !$field->nullable) {
                $record->setVar($field->name, 0);
            }
            if ($id === 0 && $field->required) {
                $record->setErrors(sprintf(_CO_MTOOLS_RECORD_REQUIRED, $field->label));
            } elseif ($id !== 0 && $this->helper()->getHandler($field->link)->titles([$id]) === []) {
                $record->setErrors(sprintf(_CO_MTOOLS_RECORD_UNKNOWN, $field->label));
            }

            return true;
        }
        // The default of a time is often 0, which means that there is none.
        if ($value === null || $value === '' || ($field->type === 'time' && $field->required && (string) $value === '0')) {
            return $this->checkEmpty($record, $field);
        }
        if ($field->length !== null && mb_strlen((string) $value) > $field->length) {
            $record->setErrors(sprintf(_XOBJ_ERR_SHORTERTHAN, $field->label, $field->length));
        }
        if ($field->minLength !== null && mb_strlen((string) $value) < $field->minLength) {
            $record->setErrors(sprintf(_CO_MTOOLS_RECORD_TOO_SHORT, $field->label, $field->minLength));
        }
        $isValid = match ($field->type) {
            'number' => filter_var($value, FILTER_VALIDATE_INT) !== false,
            'decimal' => is_numeric($value),
            'time' => is_numeric($value) || strtotime((string) $value) !== false,
            'date', 'datetime' => strtotime((string) $value) !== false,
            'choice' => isset($field->options[(string) $value]),
            default => $field->pattern === '' || preg_match($field->pattern, (string) $value) === 1,
        };
        if (!$isValid) {
            $record->setErrors(sprintf(_CO_MTOOLS_RECORD_INVALID, $field->label));
        } elseif (($field->type === 'number' || $field->type === 'decimal') && ($value < $field->range[0] || $value > $field->range[1])) {
            $record->setErrors(sprintf(_CO_MTOOLS_RECORD_RANGE, $field->label, $field->range[0], $field->range[1]));
        } elseif ($field->type === 'time' && !is_numeric($value)) {
            $record->setVar($field->name, userTimeToServerTime((int) strtotime((string) $value), Site::timeZone()));
        } elseif ($field->type === 'date' || $field->type === 'datetime') {
            $record->setVar($field->name, date($field->type === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s', (int) strtotime((string) $value)));
        }

        return true;
    }

    /**
     * An emptied field must not keep its old value without a word, and a column
     * that cannot be empty needs a value.
     */
    private function checkEmpty(Record $record, Field $field): bool
    {
        $isAsked = $field->required && !$field->isAutomatic();
        if ($field->isText()) {
            if ($isAsked && ($record->isNew() || $record->vars[$field->name]['changed'] === true)) {
                $record->setErrors(sprintf(_CO_MTOOLS_RECORD_REQUIRED, $field->label));
            } elseif (!$field->nullable && $record->vars[$field->name]['value'] === null) {
                $record->setVar($field->name, '');
            }

            return true;
        }
        if ($field->nullable && !$isAsked) {
            $record->vars[$field->name]['changed'] = false;

            return false;
        }
        if ($isAsked) {
            $record->setErrors(sprintf(_CO_MTOOLS_RECORD_REQUIRED, $field->label));
        } else {
            $isCount = !in_array($field->type, ['switch', 'user', 'time'], true);
            $record->setVar($field->name, $isCount ? $field->default ?? 0 : 0);
        }

        return true;
    }

    /**
     * A visitor may choose only what the form offers. A value that the record had
     * already stays, for example a link to a record that is closed by now.
     *
     * @param array<string, string> $before
     */
    private function checkOffered(Record $record, array $before): void
    {
        foreach ($this->record::fields() as $field) {
            $value = (string) $record->vars[$field->name]['value'];
            if ($record->hasError() || in_array($value, ['', '0', $before[$field->name] ?? ''], true)) {
                continue;
            }
            if ($field->link !== '' && $this->helper()->getHandler($field->link)->publicTitle((int) $value) === '') {
                $record->setErrors(sprintf(_CO_MTOOLS_RECORD_UNKNOWN, $field->label));
            } elseif (($field->type === 'switch' && $value !== '1') || ($field->options !== [] && $field->visible === [] && !isset($field->options[$value]))) {
                $record->setErrors(sprintf(_CO_MTOOLS_RECORD_INVALID, $field->label));
            }
        }
    }

    /** Something cannot be over before it begins. */
    private function checkOrder(Record $record): void
    {
        $start = $this->record::withRole('starts')[0] ?? null;
        $end = $this->record::withRole('ends')[0] ?? null;
        if ($start === null || $end === null || $record->hasError()) {
            return;
        }
        $times = array_map(static function (Field $field) use ($record): int {
            $value = $record->vars[$field->name]['value'];

            return is_numeric($value) ? (int) $value : (int) strtotime((string) $value);
        }, [$start, $end]);
        if ($times[1] !== 0 && $times[1] < $times[0]) {
            $record->setErrors(sprintf(_CO_MTOOLS_RECORD_END_FIRST, $end->label, $start->label));
        }
    }

    private function lock(string $name): bool
    {
        /** @var \XoopsMySQLDatabase $db */
        $db = $this->db;
        $result = $db->query('SELECT GET_LOCK(' . $db->quote($this->lockName($name)) . ', 10)');
        $row = $db->isResultSet($result) ? $db->fetchRow($result) : false;

        return $row !== false && (int) $row[0] === 1;
    }

    private function unlock(string $name): void
    {
        $this->db->query('SELECT RELEASE_LOCK(' . $this->db->quote($this->lockName($name)) . ')');
    }

    /** Locks belong to the whole database server, so the name holds the site. The server allows 64 characters. */
    private function lockName(string $name): string
    {
        return hash('sha256', XOOPS_DB_NAME . '.' . XOOPS_DB_PREFIX . '.' . $this->helper()->dirname() . '.' . $name);
    }

    /** @param list<string> $values */
    private static function oneOf(string $column, array $values): \CriteriaCompo
    {
        $criteria = new \CriteriaCompo();
        foreach ($values as $value) {
            $criteria->add(new \Criteria($column, $value), 'OR');
        }

        return $criteria;
    }

    private function now(Field $field): string|int
    {
        return match ($field->type) {
            'date' => date('Y-m-d'),
            'datetime' => date('Y-m-d H:i:s'),
            default => time(),
        };
    }
}
