<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal\Records;

use Xoops\ModuleTools\Records\RecordHandler;

/**
 * Leaves out records whose category, or other record they belong to, is closed
 * for this visitor. A record without a category stays.
 *
 * @internal
 */
final class OpenLink extends \CriteriaElement
{
    /** @param list<string> $above */
    public function __construct(private readonly string $field, private readonly RecordHandler $target, private readonly array $above)
    {
    }

    public function render(?\XoopsDatabase $db = null): string
    {
        $all = "SELECT `{$this->target->keyName}` FROM `{$this->target->table}`";
        $rules = ["`{$this->field}` IS NULL", "`{$this->field}` NOT IN ({$all})"];
        if ($this->target->isOpen()) {
            $rules[] = "`{$this->field}` IN ({$all} " . $this->target->visible($this->above)->renderWhere() . ')';
        }

        return '(' . implode(' OR ', $rules) . ')';
    }
}
