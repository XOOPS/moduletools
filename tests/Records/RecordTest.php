<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Records;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Internal\Records\Rights;
use Xoops\ModuleTools\Records\Field;
use Xoops\ModuleTools\Records\ModuleHelper;
use Xoops\ModuleTools\Records\Record;
use Xoops\ModuleTools\Tests\Records\Fixture\Dish;
use Xoops\ModuleTools\Tests\Records\Fixture\Helper;

/** What pages, forms and the database do is checked by ModuleCreator on a running site. */
#[CoversClass(Record::class)]
#[CoversClass(ModuleHelper::class)]
#[CoversClass(Field::class)]
#[CoversClass(Rights::class)]
final class RecordTest extends TestCase
{
    #[Test]
    public function theHelperFindsTheClassesBesideIt(): void
    {
        self::assertSame(Dish::class, Helper::className('Dish'));
    }

    /** @return iterable<string, array{string}> */
    public static function wrongNames(): iterable
    {
        yield 'not listed' => ['Helper'];
        yield 'no record' => ['Stray'];
        yield 'a path' => ['Fixture\\Dish'];
        yield 'nothing' => [''];
    }

    #[Test]
    #[DataProvider('wrongNames')]
    public function theHelperRefusesOtherClasses(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Helper::className($name);
    }

    #[Test]
    public function aRecordWithoutAHelperSaysWhatIsMissing(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('has to extend ' . ModuleHelper::class);

        $lost = new class () extends Record {
            public function __construct()
            {
            }

            public static function table(): string
            {
                return '';
            }

            public static function key(): string
            {
                return '';
            }

            public static function titleField(): string
            {
                return '';
            }

            public static function label(): string
            {
                return '';
            }

            public static function fields(): array
            {
                return [];
            }
        };

        $lost::helper();
    }

    #[Test]
    public function fieldsAreFoundByTheirPurpose(): void
    {
        self::assertSame('Dish', Dish::shortName());
        self::assertSame(['secret', 'published'], array_column(Dish::withRole('created', 'published'), 'name'));
        self::assertSame('published', Dish::publicRole('created', 'published')?->name, 'a hidden field is no answer for visitors');
        self::assertNull(Dish::publicRole('owner'));
        self::assertTrue(Dish::fields()['hits']->isAutomatic());
        self::assertFalse(Dish::fields()['name']->isAutomatic());
    }

    #[Test]
    public function namesOfRightsFitIntoTheColumnOfTheCore(): void
    {
        self::assertSame('view_dish', Rights::name('view', 'Dish'));
        $long = str_repeat('Long', 20);
        self::assertLessThanOrEqual(50, strlen(Rights::name('submit', $long)));
        self::assertNotSame(Rights::name('submit', $long . 'A'), Rights::name('submit', $long . 'B'));
    }

    #[Test]
    public function everySharedTextExists(): void
    {
        $code = '';
        foreach ([...(array) glob(dirname(__DIR__, 2) . '/src/Records/*.php'), ...(array) glob(dirname(__DIR__, 2) . '/src/Internal/Records/*.php')] as $file) {
            $code .= file_get_contents((string) $file);
        }
        preg_match_all('/_CO_MTOOLS_RECORD_[A-Z_]+[A-Z]\b/', $code, $names);
        require_once dirname(__DIR__, 2) . '/resources/language/english/records.php';

        self::assertGreaterThan(30, count(array_unique($names[0])));
        self::assertSame([], array_values(array_filter(array_unique($names[0]), static fn (string $name): bool => !defined($name))));
    }
}
