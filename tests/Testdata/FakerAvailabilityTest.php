<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Testdata;

use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Testdata\FakerAvailability;

final class FakerAvailabilityTest extends TestCase
{
    public function testFakerIsLoadableInDevEnvironmentAndSupportsExpectedLocales(): void
    {
        self::assertTrue(FakerAvailability::isAvailable());
        self::assertTrue(FakerAvailability::supportsTextLocale('en_US'));
        self::assertTrue(FakerAvailability::supportsTextLocale('ar_EG'));
        self::assertFalse(FakerAvailability::supportsTextLocale('en_GB'));
        self::assertFalse(FakerAvailability::supportsTextLocale('invalid'));
        self::assertFalse(FakerAvailability::supportsTextLocale('../en_US'));
    }

    public function testSupportedLocalesFiltersOutUnsupportedAndMalformedEntries(): void
    {
        $filtered = FakerAvailability::supportedLocales([
            'english' => 'en_US',
            'arabic'  => 'ar_EG',
            'british' => 'en_GB',
            'bad'     => 'not-a-locale',
            ''        => 'en_US',
        ]);

        self::assertSame([
            'english' => 'en_US',
            'arabic'  => 'ar_EG',
        ], $filtered);
    }

    public function testReturnsFalseWithoutThrowingWhenFakerIsAbsent(): void
    {
        $availability = new FakerAvailability(static fn (string $class): bool => false);

        self::assertFalse($availability->isLoadable());
        self::assertFalse($availability->hasTextProvider('en_US'));
        self::assertSame([], $availability->filterSupportedLocales(['english' => 'en_US']));
    }

    public function testReturnsFalseWithoutThrowingWhenClassProbeThrows(): void
    {
        $availability = new FakerAvailability(static function (string $class): bool {
            throw new \RuntimeException('Autoloader failure for ' . $class);
        });

        self::assertFalse($availability->isLoadable());
        self::assertFalse($availability->hasTextProvider('en_US'));
    }
}
