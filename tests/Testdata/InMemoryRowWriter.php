<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Testdata;

use Xoops\ModuleTools\Testdata\ColumnInfo;
use Xoops\ModuleTools\Testdata\GeneratorException;
use Xoops\ModuleTools\Testdata\RowWriterInterface;

/**
 * In-memory RowWriterInterface implementation for deterministic unit tests without a database.
 */
final class InMemoryRowWriter implements RowWriterInterface
{
    /** @var array<string, array<string, ColumnInfo>> */
    private array $schemas = [];

    /** @var array<string, ?string> */
    private array $engines = [];

    /** @var array<string, list<array<string, mixed>>> */
    private array $rows = [];

    /** @var array<string, int> */
    private array $autoIncrement = [];

    /** @var array<string, string> */
    private array $primaryKeys = [];

    /** @var list<string> */
    private array $operations = [];

    private bool $inTransaction = false;

    /** @var null|array{rows: array<string, list<array<string, mixed>>>, autoIncrement: array<string, int>} */
    private ?array $snapshot = null;

    public ?int $failOnInsertNumber = null;
    private int $insertCounter = 0;

    public ?string $failOnClearTable = null;

    public bool $rollBackReturnsFalse = false;

    /**
     * @param array<string, ColumnInfo> $columns
     */
    public function defineTable(
        string $table,
        array $columns,
        ?string $primaryKey = null,
        ?string $engine = 'INNODB',
    ): void {
        $this->schemas[$table] = $columns;
        $this->engines[$table] = $engine;
        $this->rows[$table] = [];
        $this->autoIncrement[$table] = 1;
        if (null !== $primaryKey) {
            $this->primaryKeys[$table] = $primaryKey;
        }
    }

    /**
     * @param list<array<string, mixed>> $initialRows
     */
    public function seedRows(string $table, array $initialRows): void
    {
        $key = $this->primaryKeys[$table] ?? null;
        foreach ($initialRows as $row) {
            $this->rows[$table][] = $row;
            if (null !== $key && isset($row[$key]) && is_int($row[$key])) {
                $this->autoIncrement[$table] = max($this->autoIncrement[$table], $row[$key] + 1);
            }
        }
    }

    /**
     * @return array<string, ColumnInfo>
     */
    public function getTableColumns(string $table): array
    {
        if (!isset($this->schemas[$table])) {
            throw new GeneratorException("Unknown table $table.");
        }

        return $this->schemas[$table];
    }

    public function getStorageEngine(string $table): ?string
    {
        return $this->engines[$table] ?? null;
    }

    public function assertNoDeleteCascade(string $table): bool
    {
        return true;
    }

    public function beginTransaction(): void
    {
        $this->inTransaction = true;
        $this->snapshot = [
            'rows'          => $this->rows,
            'autoIncrement' => $this->autoIncrement,
        ];
        $this->operations[] = 'BEGIN';
    }

    public function commit(): void
    {
        $this->inTransaction = false;
        $this->snapshot = null;
        $this->operations[] = 'COMMIT';
    }

    public function rollBack(): bool
    {
        $this->operations[] = 'ROLLBACK';
        if ($this->rollBackReturnsFalse) {
            return false;
        }
        if (null !== $this->snapshot) {
            $this->rows = $this->snapshot['rows'];
            $this->autoIncrement = $this->snapshot['autoIncrement'];
        }
        $this->inTransaction = false;
        $this->snapshot = null;

        return true;
    }

    public function clearTable(string $table): void
    {
        if ($this->failOnClearTable === $table) {
            throw new GeneratorException("Injected clear failure on $table.");
        }
        $this->operations[] = "CLEAR:$table";
        $this->rows[$table] = [];
    }

    /**
     * @param array<string, mixed> $values
     */
    public function insertRow(string $table, array $values): int
    {
        ++$this->insertCounter;
        if (null !== $this->failOnInsertNumber && $this->insertCounter === $this->failOnInsertNumber) {
            throw new GeneratorException("Injected insert failure #$this->insertCounter on $table.");
        }

        $id = $this->autoIncrement[$table] ?? 1;
        $this->autoIncrement[$table] = $id + 1;

        $stored = $values;
        $key = $this->primaryKeys[$table] ?? null;
        if (null !== $key) {
            $stored = [$key => $id] + $values;
        }
        $this->rows[$table][] = $stored;
        $this->operations[] = "INSERT:$table:$id";

        return $id;
    }

    /** @var list<int> */
    public array $candidateBatchSizes = [];

    /**
     * @param list<string> $candidates
     * @return list<string>
     */
    public function availableValues(string $table, string $column, array $candidates): array
    {
        $this->candidateBatchSizes[] = count($candidates);
        $fold = $this->schemas[$table][$column]->comparesCaseInsensitively();
        $values = array_column($this->rows[$table], $column);
        if ($fold) {
            $values = array_map(strtolower(...), $values);
        }

        return array_values(array_filter(
            $candidates,
            static fn (string $value): bool => !in_array($fold ? strtolower($value) : $value, $values, true),
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(string $table): array
    {
        return $this->rows[$table] ?? [];
    }

    /**
     * @return list<string>
     */
    public function operations(): array
    {
        return $this->operations;
    }

    public function inTransaction(): bool
    {
        return $this->inTransaction;
    }
}
