<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Records;

/**
 * Describes one column: what it is for, and how it is stored.
 */
final readonly class Field
{
    /**
     * @param string                $type     text, longtext, number, decimal, switch, choice, user, time (Unix time), date or datetime
     * @param string                $role     title, text, image, file, owner, created, updated, published, expires, status, counter, weight, parent, ip, internal or empty
     * @param string                $link     class of the linked records, such as "Category"
     * @param array<int|string, string> $options  names of the values, for a choice or a status
     * @param list<string>          $visible  values with which visitors see a record; empty when the column hides nothing
     * @param list<string>          $waiting  values with which a record waits for a review; the first one is for new entries of visitors
     * @param bool                  $public   visitors may see the value
     * @param bool                  $limits   the record is closed when the linked one is closed
     * @param array{int|float, int|float} $range the smallest and the largest number
     * @param string                $write    who fills it in on public pages: everyone, new (only in a new record) or staff
     * @param string                $pattern  regular expression for a text
     */
    public function __construct(
        public string $name,
        public string $type,
        public string $label,
        public string $role = '',
        public bool $required = false,
        public string|int|float|null $default = null,
        public ?int $length = null,
        public string $link = '',
        public array $options = [],
        public array $visible = [],
        public array $waiting = [],
        public bool $list = false,
        public bool $nullable = false,
        public bool $public = true,
        public bool $limits = false,
        public array $range = [PHP_INT_MIN, PHP_INT_MAX],
        public string $write = 'everyone',
        public ?int $minLength = null,
        public string $pattern = '',
    ) {
    }

    /** The module fills these fields itself, so they never appear in a form. */
    public function isAutomatic(): bool
    {
        return in_array($this->role, ['created', 'updated', 'counter', 'ip', 'internal'], true);
    }

    public function isText(): bool
    {
        return $this->type === 'text' || $this->type === 'longtext';
    }
}
