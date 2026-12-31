<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Internal;

use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Internal\ModuleRequirements;

final class ModuleRequirementsTest extends TestCase
{
    public function testASuffixOfTheRunningVersionDoesNotCount(): void
    {
        $html = ModuleRequirements::render('8.4', '4.0.0', '8.4.29', '4.0.0-Alpha1');

        self::assertSame(2, substr_count($html, 'data-fits="1"'));
        self::assertStringContainsString('Minimum PHP required: 8.4 (your version is 8.4.29)', $html);
        self::assertStringContainsString('Minimum XOOPS required: 4.0.0 (your version is 4.0.0-Alpha1)', $html);
    }

    public function testAnOlderXoopsIsMarked(): void
    {
        $html = ModuleRequirements::render('8.4', '4.0.0', '8.4.29', '2.8.0-Beta2');

        self::assertMatchesRegularExpression('/data-fits="1".*Minimum PHP.*data-fits="0".*Minimum XOOPS/s', $html);
        self::assertSame(1, substr_count($html, 'data-fits="0"'));
    }

    public function testLinesThatThePageHasAlreadyAreNotRepeated(): void
    {
        $health = '<p>Minimum PHP required: 8.4 (your version is 8.4.29)</p>';

        self::assertStringNotContainsString('Minimum PHP', ModuleRequirements::render('8.4', '2.8.0', '8.4.29', '2.8.0', $health));
        self::assertSame('', ModuleRequirements::render('8.4', '', '8.4.29', '2.8.0', $health));
        self::assertSame('', ModuleRequirements::render('', '', '8.4.29', '2.8.0'));
    }
}