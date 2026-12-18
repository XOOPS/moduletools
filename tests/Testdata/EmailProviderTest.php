<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Testdata;

use Faker\Factory;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Testdata\EmailProvider;

final class EmailProviderTest extends TestCase
{
    public function testGeneratesTenThousandUniqueEmailsAlwaysEndingInExampleInvalid(): void
    {
        $faker = Factory::create('en_US');
        $faker->seed(275);
        $provider = new EmailProvider($faker);

        $seen = [];
        for ($i = 0; $i < 10000; ++$i) {
            $email = $provider->generate();
            self::assertSame(1, substr_count($email, '@'), $email);
            [$local, $domain] = explode('@', $email, 2);
            self::assertSame(EmailProvider::DOMAIN, $domain, $email);
            self::assertMatchesRegularExpression('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/', $local, $email);
            self::assertArrayNotHasKey($email, $seen, "Duplicate email generated: $email");
            $seen[$email] = true;
        }

        self::assertCount(10000, $seen);
    }

    public function testSeededGenerationIsDeterministic(): void
    {
        $first = [];
        $faker1 = Factory::create('en_US');
        $faker1->seed(42);
        $p1 = new EmailProvider($faker1);
        for ($i = 0; $i < 25; ++$i) {
            $first[] = $p1->generate();
        }

        $second = [];
        $faker2 = Factory::create('en_US');
        $faker2->seed(42);
        $p2 = new EmailProvider($faker2);
        for ($i = 0; $i < 25; ++$i) {
            $second[] = $p2->generate();
        }

        self::assertSame($first, $second);
    }

    public function testRegisterExistingPreventsCollisionsAndRespectsMaxLength(): void
    {
        $provider = new EmailProvider();
        $seededFirst = $provider->generate(20);
        $provider->reset();
        self::assertSame($seededFirst, $provider->generate(20));
        $provider->reset();
        $provider->registerExisting([$seededFirst]);

        $next = $provider->generate(20);
        self::assertNotSame($seededFirst, $next);
        self::assertLessThanOrEqual(20, strlen($next));
        self::assertStringEndsWith('@' . EmailProvider::DOMAIN, $next);
    }

    public function testShortAddressesExhaustAndWiderColumnsStillWork(): void
    {
        $provider = new EmailProvider();
        $emails = [];
        for ($i = 0; $i < 36; ++$i) {
            $emails[] = $provider->generate(17);
        }
        self::assertCount(36, array_unique($emails));
        $this->expectException(\Xoops\ModuleTools\Testdata\GeneratorException::class);
        try {
            $provider->generate(17);
        } finally {
            self::assertSame(18, strlen($provider->generate(18)));
        }
    }

    public function testRejectsMaxLengthTooSmallForExampleInvalid(): void
    {
        $provider = new EmailProvider();

        $this->expectException(\InvalidArgumentException::class);
        $provider->generate(16);
    }
}
