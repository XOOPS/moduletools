<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Records\Fixture;

/** One table with the given columns, or none. Remembers what was to be changed. */
final class TableDatabase extends \XoopsDatabase
{
    /** @var list<string> */
    public array $statements = [];

    /**
     * @param array<string, array{string, string, string|null, string}> $columns type, null, default and extra by name
     * @param list<string> $indexes
     */
    public function __construct(private readonly array $columns = [], private readonly array $indexes = [])
    {
    }

    public function prefix(string $name = ''): string
    {
        return 'x_' . $name;
    }

    /** @return \ArrayIterator<int, array<string, string|null>> */
    public function query(string $sql, ?int $limit = \null, ?int $start = \null): \ArrayIterator
    {
        $rows = [];
        if (str_starts_with($sql, 'SHOW FULL COLUMNS')) {
            foreach ($this->columns as $name => [$type, $null, $default, $extra]) {
                $rows[] = ['Field' => $name, 'Type' => $type, 'Collation' => str_starts_with($type, 'varchar') ? 'utf8mb4_general_ci' : null, 'Null' => $null, 'Default' => $default, 'Extra' => $extra];
            }
        } else {
            $rows = array_map(static fn (string $name): array => ['Key_name' => $name], $this->indexes);
        }

        return new \ArrayIterator($rows);
    }

    public function isResultSet(mixed $result): bool
    {
        return $result instanceof \ArrayIterator;
    }

    /**
     * @param \ArrayIterator<int, array<string, string|null>> $result
     * @return array<string, string|null>|false
     */
    public function fetchArray(\ArrayIterator $result): array|false
    {
        $row = $result->valid() ? $result->current() : false;
        $result->next();

        return $row;
    }

    public function exec(string $sql): int
    {
        $this->statements[] = $sql;

        return 0;
    }

    public function error(): string
    {
        return '';
    }
}
