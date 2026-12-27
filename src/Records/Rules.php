<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Records;

/**
 * What a table needs beyond its fields. Nothing happens here: write a class with
 * the name of the records and "Rules" in the folder class/Own, for example
 *
 *     namespace XoopsModules\Recipes\Own;
 *     final class RecipeRules extends \Xoops\ModuleTools\Records\Rules { ... }
 *
 * and replace only the methods that you need. ModuleCreator never writes into
 * class/Own. Own texts go into locale/en/own.php and are loaded when the file is there.
 */
class Rules
{
    /**
     * Problems that forbid to save the record, as sentences for the person.
     * The values are checked already.
     *
     * @return list<string>
     */
    public function check(Record $record): array
    {
        return [];
    }

    /** An own form element in place of the usual one, or null. posted() then reads what was sent. */
    public function control(string $field, Record $record): ?\XoopsFormElement
    {
        return null;
    }

    /** Sets the values of own form elements, after the form was sent and before the values are checked. */
    public function posted(Record $record): void
    {
    }

    /**
     * Records with the same name here are saved one after the other, so that
     * check() cannot be overtaken by somebody else. A name counts for all tables
     * of the module. Empty for no waiting.
     */
    public function lock(Record $record): string
    {
        return '';
    }

    /** After the record was saved. */
    public function saved(Record $record, bool $isNew): void
    {
    }

    /** After the record was deleted. */
    public function deleted(Record $record): void
    {
    }

    /** Safe HTML for the public page of a record, below its fields. */
    public function page(Record $record): string
    {
        return '';
    }

    /** Safe HTML above the public list of the records. */
    public function list(): string
    {
        return '';
    }
}
