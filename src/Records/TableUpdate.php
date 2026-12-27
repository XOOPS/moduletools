<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Records;

/**
 * Brings the tables of an installed module up to sql/mysql.sql. It creates what
 * is missing: tables, columns and indexes. It never deletes or changes a column,
 * and says what a person has to decide.
 */
final class TableUpdate
{
    /** One part of a table: texts in quotes and lists in brackets may contain commas. */
    private const PART = <<<'REGEX'
        /`(?<name>\w+)`\s+(?<column>(?:'(?:[^'\\]|''|\\.)*'|\((?:'(?:[^'\\]|''|\\.)*'|[^()'])*\)|[^,'()])+)|PRIMARY KEY\s*\([^)]*\)|(?<unique>UNIQUE\s+)?KEY\s+`(?<index>\w+)`\s*\((?<fields>[^)]*)\)/s
        REGEX;

    /** @var list<string> what was done, and what is left to do, as HTML */
    private array $messages = [];

    /** @var list<string> tables that did not exist, without prefix */
    private array $created = [];

    /** False when something is left to do. */
    private bool $isComplete = true;

    public function __construct(private readonly \XoopsDatabase $db)
    {
        ModuleHelper::loadTexts();
    }

    /** @return list<string> new tables, without prefix */
    public function created(): array
    {
        return $this->created;
    }

    /** @return list<string> safe HTML for the page of the update */
    public function messages(): array
    {
        return $this->messages;
    }

    /** Whether the database now has everything, and nobody has to decide anything. */
    public function isComplete(): bool
    {
        return $this->isComplete;
    }

    /**
     * @param array<string, array<string, list<string>>> $formerly earlier names of columns, by table without prefix and column
     */
    public function run(string $sql, array $formerly = []): void
    {
        preg_match_all('/CREATE TABLE `(\w+)` \((.*?)\n\) (ENGINE=[^;]*);/s', str_replace("\r\n", "\n", $sql), $tables, PREG_SET_ORDER);
        foreach ($tables as [, $name, $body, $options]) {
            $table = $this->db->prefix($name);
            $columns = $this->rows('SHOW FULL COLUMNS FROM `' . $table . '`', 'Field');
            if ($columns === []) {
                if ($this->do("CREATE TABLE `{$table}` ({$body}\n) {$options}", sprintf(_CO_MTOOLS_RECORD_TABLE_CREATED, $name))) {
                    $this->created[] = $name;
                }
                continue;
            }
            preg_match_all(self::PART, $body, $parts, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
            $this->columns($table, array_filter($parts, static fn (array $part): bool => isset($part['name'])), $columns, $formerly[$name] ?? []);
            $this->indexes($table, array_filter($parts, static fn (array $part): bool => isset($part['index'])));
            if (preg_match('/PRIMARY KEY\s*\([^)]*\)/', $body, $key) === 1 && !isset($this->rows('SHOW INDEX FROM `' . $table . '`', 'Key_name')['primary'])) {
                $this->do("ALTER TABLE `{$table}` ADD {$key[0]}", sprintf(_CO_MTOOLS_RECORD_INDEX_ADDED, $table, 'PRIMARY'));
            }
        }
    }

    /**
     * @param array<array<string|null>> $parts
     * @param array<string, array<string, string|null>> $existing
     * @param array<string, list<string>> $formerly
     */
    private function columns(string $table, array $parts, array $existing, array $formerly): void
    {
        $before = $existing;
        $previous = '';
        foreach ($parts as $part) {
            $name = (string) $part['name'];
            $definition = trim((string) $part['column']);
            $current = $existing[strtolower($name)] ?? null;
            unset($existing[strtolower($name)]);
            if ($current === null) {
                // Records that exist already have no date, so the column must allow that.
                $new = preg_match('/^(DATE|DATETIME|TIMESTAMP) NOT NULL$/i', $definition) === 1 ? str_replace(' NOT NULL', ' NULL', $definition) : $definition;
                $isAdded = $this->do("ALTER TABLE `{$table}` ADD COLUMN `{$name}` {$new}" . ($previous === '' ? ' FIRST' : " AFTER `{$previous}`"), sprintf(_CO_MTOOLS_RECORD_COLUMN_ADDED, $table, $name));
                // The newest of the earlier names has the current values.
                $old = array_values(array_filter(array_reverse($formerly[$name] ?? []), static fn (string $old): bool => isset($before[strtolower($old)])))[0] ?? null;
                if ($isAdded && $old !== null) {
                    $this->takeOver($table, $before[strtolower($old)], $name);
                    unset($existing[strtolower($old)]);
                }
            } elseif (!self::isSameType($definition, (string) $current['Type'])) {
                $this->remains(sprintf(_CO_MTOOLS_RECORD_COLUMN_DIFFERS, $table, $name, (string) $current['Type']), "ALTER TABLE `{$table}` MODIFY `{$name}` {$definition}");
            } elseif ($current['Null'] === 'NO' && preg_match('/\bNOT\s+NULL\b/i', $definition) !== 1) {
                // Records without this value could not be saved. The other way round does no harm.
                $this->remains(sprintf(_CO_MTOOLS_RECORD_COLUMN_DIFFERS, $table, $name, $current['Type'] . ' NOT NULL'), "ALTER TABLE `{$table}` MODIFY `{$name}` {$definition}");
            }
            $previous = $name;
        }
        foreach ($existing as $column) {
            // Without a value for it, the database would refuse every new record.
            if ($column['Null'] === 'NO' && $column['Default'] === null && !str_contains((string) $column['Extra'], 'auto_increment')) {
                $this->remains(sprintf(_CO_MTOOLS_RECORD_COLUMN_LEFT, $table, (string) $column['Field']), self::allowEmpty($table, $column));
            }
        }
    }

    /**
     * Copies the values of a renamed column. The old one stays with its values,
     * but it no longer has to be filled in.
     *
     * @param array<string, string|null> $old
     */
    private function takeOver(string $table, array $old, string $name): void
    {
        $this->do("UPDATE `{$table}` SET `{$name}` = `{$old['Field']}` WHERE `{$old['Field']}` IS NOT NULL", sprintf(_CO_MTOOLS_RECORD_VALUES_COPIED, $table, (string) $old['Field'], $name));
        if ($old['Null'] === 'NO' && $old['Default'] === null) {
            $this->do(self::allowEmpty($table, $old), sprintf(_CO_MTOOLS_RECORD_OLD_OPTIONAL, $table, (string) $old['Field']));
        }
    }

    /** @param array<string, string|null> $column */
    private static function allowEmpty(string $table, array $column): string
    {
        $collation = (string) ($column['Collation'] ?? '');
        $letters = $collation === '' ? '' : ' CHARACTER SET ' . strtok($collation, '_') . " COLLATE {$collation}";

        return "ALTER TABLE `{$table}` MODIFY `{$column['Field']}` {$column['Type']}{$letters} NULL";
    }

    /** @param array<array<string|null>> $parts */
    private function indexes(string $table, array $parts): void
    {
        $existing = $this->rows('SHOW INDEX FROM `' . $table . '`', 'Key_name');
        foreach ($parts as $part) {
            if (!isset($existing[strtolower((string) $part['index'])])) {
                $this->do("ALTER TABLE `{$table}` ADD " . trim((string) $part[0]), sprintf(_CO_MTOOLS_RECORD_INDEX_ADDED, $table, (string) $part['index']));
            }
        }
    }

    /** A type without a size, such as DECIMAL, gets its usual one from the database. */
    private static function isSameType(string $wanted, string $current): bool
    {
        $wanted = self::type($wanted);
        $current = self::type($current);

        return $wanted === $current || (!str_contains($wanted, '(') && $wanted === (string) preg_replace('/\(.*\)/', '', $current));
    }

    /** "int(11)" of MariaDB and "int" of MySQL are the same type, and MariaDB stores JSON as a text. */
    private static function type(string $definition): string
    {
        preg_match("/^\w+(?:\s*\((?:'(?:[^'\\\\]|''|\\\\.)*'|[^()'])*\))?(?:\s+unsigned)?/i", trim($definition), $match);
        $type = $match[0] ?? '';

        // The values of an ENUM may differ only in capital letters.
        return preg_match('/^(enum|set)\s*(.*)$/is', $type, $list) === 1
            ? strtolower($list[1]) . $list[2]
            : (string) preg_replace(['/(int|year)\s*\(\d+\)/', '/^(decimal)\s*\((\d+)\)/', '/\s+/', '/^json$/'], ['$1', '$1($2,0)', ' ', 'longtext'], strtolower($type));
    }

    private function do(string $statement, string $message): bool
    {
        try {
            $isDone = $this->db->exec($statement) !== false;
        } catch (\Throwable) {
            $isDone = false;
        }
        if ($isDone) {
            $this->messages[] = htmlspecialchars($message, ENT_QUOTES);
        } else {
            $this->remains(sprintf(_CO_MTOOLS_RECORD_TABLE_FAILED, $this->db->error()), $statement);
        }

        return $isDone;
    }

    private function remains(string $message, string $statement): void
    {
        $this->isComplete = false;
        $this->messages[] = '<strong>' . htmlspecialchars($message, ENT_QUOTES) . '</strong> <code>' . htmlspecialchars($statement, ENT_QUOTES) . '</code>';
    }

    /** @return array<string, array<string, string|null>> by name in lower case; empty when there is no such table */
    private function rows(string $query, string $key): array
    {
        /** @var \XoopsMySQLDatabase $db */
        $db = $this->db;
        $rows = [];
        try {
            $result = $db->query($query);
        } catch (\Throwable) {
            return [];
        }
        while ($db->isResultSet($result) && ($row = $db->fetchArray($result)) !== false) {
            $rows[strtolower((string) $row[$key])] = $row;
        }

        return $rows;
    }
}
