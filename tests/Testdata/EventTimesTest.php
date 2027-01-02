<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Testdata;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Testdata\ColumnInfo;
use Xoops\ModuleTools\Testdata\FakerAvailability;
use Xoops\ModuleTools\Testdata\FieldMap;
use Xoops\ModuleTools\Testdata\FieldMapException;
use Xoops\ModuleTools\Testdata\FieldSpec;
use Xoops\ModuleTools\Testdata\GenerationRequest;
use Xoops\ModuleTools\Testdata\Generator;
use Xoops\ModuleTools\Testdata\GeneratorException;

/** Events begin at a usual time and end some time later. */
#[CoversClass(FieldSpec::class)]
#[CoversClass(FieldMap::class)]
#[CoversClass(Generator::class)]
final class EventTimesTest extends TestCase
{
    private static function map(string $start, string $end): FieldMap
    {
        return FieldMap::fromYaml(<<<YAML
            format: 1
            module: demo
            locales: {english: en_US}
            tables:
              - name: demo_event
                key: id
                rows: count
                fields:
                  start: {$start}
                  end: {$end}
            YAML);
    }

    public function testEventsBeginAtTheseTimesAndEndLater(): void
    {
        if (!FakerAvailability::isAvailable()) {
            self::markTestSkipped('Faker is not installed.');
        }
        $column = static fn (string $name, string $extra = ''): ColumnInfo => ColumnInfo::fromShowColumnsRow(['Field' => $name, 'Type' => 'int unsigned', 'Null' => 'NO', 'Default' => null, 'Extra' => $extra]);
        $writer = new InMemoryRowWriter();
        $writer->defineTable('demo_event', ['id' => $column('id', 'auto_increment'), 'start' => $column('start'), 'end' => $column('end')], 'id', 'InnoDB');
        $zone = date_default_timezone_get();
        date_default_timezone_set('America/New_York');
        try {
            $map = self::map('{date: ["+1 days", "+90 days", ["10:00", "19:30"]]}', '{after: {minutes: [60, 120], field: start}}');
            (new Generator($writer))->generate($map, new GenerationRequest('demo', 60, 'english', seed: 3));
            $rows = $writer->rows('demo_event');
            $times = array_unique(array_map(static fn (array $row): string => date('H:i:s', (int) $row['start']), $rows));
        } finally {
            date_default_timezone_set($zone);
        }
        sort($times);
        $lengths = array_unique(array_map(static fn (array $row): int => (int) $row['end'] - (int) $row['start'], $rows));
        sort($lengths);

        self::assertSame(['10:00:00', '19:30:00'], $times);
        self::assertSame([3600, 7200], $lengths);
    }

    public function testAnEndThatDoesNotFitIsRefusedBeforeAnythingIsWritten(): void
    {
        if (!FakerAvailability::isAvailable()) {
            self::markTestSkipped('Faker is not installed.');
        }
        $column = static fn (string $name, string $type, string $extra = ''): ColumnInfo => ColumnInfo::fromShowColumnsRow(['Field' => $name, 'Type' => $type, 'Null' => 'NO', 'Default' => null, 'Extra' => $extra]);
        $writer = new InMemoryRowWriter();
        $writer->defineTable('demo_event', ['id' => $column('id', 'int', 'auto_increment'), 'start' => $column('start', 'int'), 'end' => $column('end', 'int')], 'id', 'InnoDB');

        $this->expectException(GeneratorException::class);
        (new Generator($writer))->generate(self::map('{date: [2147483600, 2147483647]}', '{after: {field: start, minutes: [1]}}'), new GenerationRequest('demo', 1, 'english', seed: 3));
    }

    /** @return iterable<string, array{string, string}> */
    public static function wrong(): iterable
    {
        $start = '{date: ["+1 days", "+90 days"]}';
        yield 'no such time' => ['{date: ["+1 days", "+90 days", ["24:00"]]}', '0'];
        yield 'no times' => ['{date: ["+1 days", "+90 days", []]}', '0'];
        yield 'a word' => ['{date: ["+1 days", "+90 days", "noon"]}', '0'];
        yield 'after nothing' => [$start, '{after: {field: begin, minutes: [60]}}'];
        yield 'after no date' => ['5', '{after: {field: start, minutes: [60]}}'];
        yield 'before' => [$start, '{after: {field: start, minutes: [-60]}}'];
        yield 'no minutes' => [$start, '{after: {field: start, minutes: []}}'];
    }

    #[DataProvider('wrong')]
    public function testWrongDescriptionsAreRefused(string $start, string $end): void
    {
        $this->expectException(FieldMapException::class);
        self::map($start, $end);
    }
}
