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

#[CoversClass(FieldSpec::class)]
#[CoversClass(FieldMap::class)]
#[CoversClass(Generator::class)]
final class WithProviderTest extends TestCase
{
    private const PICTURES = '{with: {field: name, values: {"Apple Pie": "pie.webp", "Greek Salad": "salad.webp", "7": ""}}}';

    private static function yaml(string $image, string $name = '{choice: ["Apple Pie", "Greek Salad", 7]}'): string
    {
        return <<<YAML
            format: 1
            module: demo
            locales: {english: en_US}
            tables:
              - name: demo_dish
                key: id
                rows: count
                fields:
                  name: {$name}
                  image: {$image}
            YAML;
    }

    private static function writer(int $length): InMemoryRowWriter
    {
        $column = static fn (string $name, string $type, string $extra = ''): ColumnInfo => ColumnInfo::fromShowColumnsRow(['Field' => $name, 'Type' => $type, 'Null' => 'NO', 'Default' => null, 'Extra' => $extra]);
        $writer = new InMemoryRowWriter();
        $writer->defineTable('demo_dish', ['id' => $column('id', 'int unsigned', 'auto_increment'), 'name' => $column('name', 'varchar(50)'), 'image' => $column('image', "varchar({$length})")], 'id', 'InnoDB');

        return $writer;
    }

    public function testEveryRecordGetsTheValueThatGoesWithItsName(): void
    {
        if (!FakerAvailability::isAvailable()) {
            self::markTestSkipped('Faker is not installed.');
        }
        $writer = self::writer(50);
        (new Generator($writer))->generate(FieldMap::fromYaml(self::yaml(self::PICTURES)), new GenerationRequest('demo', 40, 'english', seed: 5));

        $pairs = array_unique(array_map(static fn (array $row): string => $row['name'] . '|' . $row['image'], $writer->rows('demo_dish')));
        sort($pairs);
        self::assertSame(['7|', 'Apple Pie|pie.webp', 'Greek Salad|salad.webp'], $pairs);
    }

    public function testAValueThatIsTooLongIsRefusedBeforeAnythingIsWritten(): void
    {
        if (!FakerAvailability::isAvailable()) {
            self::markTestSkipped('Faker is not installed.');
        }
        $this->expectException(GeneratorException::class);
        $this->expectExceptionMessage('demo_dish.image');
        (new Generator(self::writer(5)))->generate(FieldMap::fromYaml(self::yaml(self::PICTURES)), new GenerationRequest('demo', 1, 'english'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function wrong(): iterable
    {
        $choice = '{choice: ["A", "B"]}';
        yield 'a value is missing' => ['{with: {field: name, values: {"A": "a"}}}', $choice];
        yield 'a field that is not there' => ['{with: {field: title, values: {"A": "a", "B": "b"}}}', $choice];
        yield 'a field without a list' => ['{with: {field: name, values: {"A": "a"}}}', '{text: 20}'];
        yield 'no values' => ['{with: {field: name, values: {}}}', $choice];
        yield 'another key' => ['{with: {field: name, values: {"A": "a", "B": "b"}, more: 1}}', $choice];
        yield 'a list as value' => ['{with: {field: name, values: {"A": ["a"], "B": "b"}}}', $choice];
        yield 'only a word' => ['{with: name}', $choice];
    }

    #[DataProvider('wrong')]
    public function testWrongDescriptionsAreRefused(string $image, string $name): void
    {
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml(self::yaml($image, $name));
    }
}
