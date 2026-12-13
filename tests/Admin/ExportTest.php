<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Admin\Export;

final class ExportTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function cells(): iterable
    {
        yield 'formula' => ['=HYPERLINK("http://evil")', "'=HYPERLINK(\"http://evil\")"];
        yield 'plus' => ['+cmd|calc', "'+cmd|calc"];
        yield 'at' => ['@SUM(1)', "'@SUM(1)"];
        yield 'tab' => ["\t=1", "'\t=1"];
        yield 'line feed' => ["\n=1", "'\n=1"];
        yield 'carriage return' => ["\r=1", "'\r=1"];
        yield 'crlf' => ["\r\n=1", "'\r\n=1"];
        yield 'ordinary multiline text' => ["hello\nworld", "hello\nworld"];
        yield 'negative number stays numeric' => ['-12.5', '-12.5'];
        yield 'positive sign is still a formula' => ['+1', "'+1"];
        yield 'positive exponent is still a formula' => ['+1e3', "'+1e3"];
        yield 'formula after leading spaces' => [' =1+2', "' =1+2"];
        yield 'at after leading spaces' => ['  @SUM(1)', "'  @SUM(1)"];
        yield 'text after leading spaces' => ['  hello', '  hello'];
        yield 'unsigned number' => ['1e3', '1e3'];
        yield 'plain text' => ['hello', 'hello'];
        yield 'empty' => ['', ''];
    }

    #[DataProvider('cells')]
    public function testNeutralisesSpreadsheetFormulaPrefixes(string $input, string $expected): void
    {
        $method = new \ReflectionMethod(Export::class, 'csvCell');

        self::assertSame($expected, $method->invoke(null, $input));
    }
}
