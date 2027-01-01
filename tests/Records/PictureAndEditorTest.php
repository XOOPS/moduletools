<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Records;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Common\StandardConfig;
use Xoops\ModuleTools\Internal\Records\Editor;
use Xoops\ModuleTools\Internal\Records\PictureInput;
use Xoops\ModuleTools\Internal\Records\Tags;

/** The forms themselves are checked by ModuleCreator on a running site. */
#[CoversClass(PictureInput::class)]
#[CoversClass(Editor::class)]
#[CoversClass(Tags::class)]
#[CoversClass(StandardConfig::class)]
final class PictureAndEditorTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function addresses(): iterable
    {
        yield 'image manager, file' => ['/uploads/images/img5a.jpg', true];
        yield 'image manager, older' => ['/uploads/img 5a.PNG', true];
        yield 'image manager, database' => ['/image.php?id=12', true];
        yield 'sample of a module' => ['/modules/recipes/assets/images/samples/pie.webp', true];
        yield 'program of a module' => ['/modules/recipes/assets/images/a.php', false];
        yield 'another folder of a module' => ['/modules/recipes/admin/a.png', false];
        yield 'an uploaded file' => ['1a2b3c4d-pie.jpg', false];
        yield 'another folder' => ['/uploads/../mainfile.php', false];
        yield 'hidden folder' => ['/uploads/.git/a.png', false];
        yield 'another ending' => ['/uploads/a.php', false];
        yield 'another page' => ['/user.php?op=logout', false];
        yield 'more than a number' => ['/image.php?id=12&x=1', false];
        yield 'a line more' => ["/image.php?id=12\n", false];
        yield 'another site' => ['//example.com/uploads/a.png', false];
    }

    #[Test]
    #[DataProvider('addresses')]
    public function onlyPicturesOfTheImageManagerAreOnThisSite(string $value, bool $isOne): void
    {
        self::assertSame($isOne, PictureInput::isOnThisSite($value));
    }

    #[Test]
    public function aTextOfAnHtmlEditorIsRecognized(): void
    {
        self::assertTrue(Editor::isHtml("<p>One</p>\n<ul><li>Two</li></ul>\n"));
        self::assertFalse(Editor::isHtml('Use <p> for a paragraph.'));
        self::assertFalse(Editor::isHtml('[b]Bold[/b]'));
        self::assertFalse(Editor::isHtml('<script>alert(1)</script>'));
        self::assertFalse(Editor::isHtml(''));
    }

    #[Test]
    public function tagsKnowTheirTableByANumberThatStays(): void
    {
        self::assertSame(Tags::table('Recipe'), Tags::table('Recipe'));
        self::assertNotSame(Tags::table('Recipe'), Tags::table('Category'));
        self::assertGreaterThan(0, Tags::table('Recipe'));
        self::assertLessThanOrEqual(0x7FFFFFFF, Tags::table('Category'));
    }

    #[Test]
    public function modulesThatAskForNothingGetNoNewPreferences(): void
    {
        $module = [];
        StandardConfig::append($module, 'demo');
        self::assertSame(['socialBookmarks', 'displaySampleButton', 'displayDeveloperTools'], array_column($module['config'], 'name'));

        $module = [];
        StandardConfig::append($module, 'demo', ['usetag']);
        self::assertSame('_MI_DEMO_USE_TAG', $module['config'][0]['title']);
        self::assertArrayNotHasKey('options', $module['config'][0]);
    }
}
