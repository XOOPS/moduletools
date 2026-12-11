<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Common\LetterChoice;

/**
 * LetterChoice reads SCRIPT_NAME through Xmf\Request (filtered; missing
 * gives '') instead of the raw $_SERVER value. A URL passed in is used as given.
 *
 * @category  Test
 * @package   ModuleTools
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversClass(LetterChoice::class)]
final class LetterChoiceScriptNameTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $server = [];

    protected function setUp(): void
    {
        $this->server = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
    }

    private static function choice(?string $url = null): LetterChoice
    {
        $helper = new class {
            public function path(string $path): string
            {
                return '/nonexistent/' . $path;
            }
        };
        $handler = new class {
            public string $identifierName = 'title';
        };

        return new LetterChoice($helper, $handler, new \stdClass(), 'title', ['a', 'b'], 'letter', $url);
    }

    private static function url(LetterChoice $choice): mixed
    {
        return (new \ReflectionProperty(LetterChoice::class, 'url'))->getValue($choice);
    }

    #[Test]
    public function theScriptNameIsTheDefaultUrl(): void
    {
        $_SERVER['SCRIPT_NAME'] = '/modules/news/index.php';
        self::assertSame('/modules/news/index.php', self::url(self::choice()));
    }

    #[Test]
    public function aGivenUrlWins(): void
    {
        $_SERVER['SCRIPT_NAME'] = '/modules/news/index.php';
        self::assertSame('/modules/news/letters.php', self::url(self::choice('/modules/news/letters.php')));
    }

    #[Test]
    public function aMissingScriptNameGivesEmpty(): void
    {
        unset($_SERVER['SCRIPT_NAME']);
        self::assertSame('', self::url(self::choice()));
    }

    #[Test]
    public function markupInTheScriptNameIsFiltered(): void
    {
        $_SERVER['SCRIPT_NAME'] = '/index.php"><script>alert(1)</script>';
        self::assertStringNotContainsString('<script>', (string) self::url(self::choice()));
    }

    #[Test]
    public function aNonStringScriptNameGivesEmpty(): void
    {
        $_SERVER['SCRIPT_NAME'] = ['x'];
        self::assertSame('', self::url(self::choice()));
    }
}
