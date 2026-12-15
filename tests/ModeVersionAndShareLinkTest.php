<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests;

use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Common\DirectoryChecker;
use Xoops\ModuleTools\Common\SocialBookmarks;
use Xoops\ModuleTools\Internal\VersionString;

/**
 * @category  Test
 * @package   ModuleTools
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class ModeVersionAndShareLinkTest extends TestCase
{
    public function testDirectoryModesAndVersionNormalization(): void
    {
        $root = sys_get_temp_dir() . '/mt-mode-' . bin2hex(random_bytes(6));
        mkdir($root);
        try {
            self::assertFalse(DirectoryChecker::createDirectory($root . '/bad', '978', $root));
            self::assertFalse(DirectoryChecker::createDirectory($root . '/bad', 01777, $root));
            self::assertDirectoryDoesNotExist($root . '/bad');
            self::assertTrue(DirectoryChecker::createDirectory($root . '/ok', '0700', $root));
            if (DIRECTORY_SEPARATOR === '/') {
                self::assertSame(0700, fileperms($root . '/ok') & 0777);
            }
        } finally {
            if (is_dir($root . '/ok')) {
                rmdir($root . '/ok');
            }
            rmdir($root);
        }
        self::assertSame('2.72', VersionString::normalize('272'));
        self::assertSame('0.0.0', VersionString::normalize(''));
        self::assertSame('1.4.0', VersionString::normalize('1.4.0-RC1'));
        self::assertStringContainsString('mailto:?subject=A%20B&amp;body=https%3A%2F%2Fexample.org',
            SocialBookmarks::render('https://example.org', 'A B', ['email']));
    }

    public function testEveryShareBarCarriesItsStyleAndTheCopyListenerGuard(): void
    {
        // A bar built and never shown must not leave the next one without its assets.
        SocialBookmarks::render('https://example.org/a', 'A');
        $bar = SocialBookmarks::render('https://example.org/b', 'B', ['copy']);
        self::assertStringContainsString('<style>', $bar);
        self::assertStringContainsString('href="https://example.org/b"', $bar);
        self::assertStringContainsString(trim((string) file_get_contents(dirname(__DIR__) . '/resources/social-bookmarks.js')), $bar);
        self::assertStringContainsString('if(!window.mtoolsCopy){window.mtoolsCopy=1;', $bar);
        self::assertStringContainsString('data-mtools-copy="https://example.org/b"', $bar);
    }

    public function testAUrlThatIsNotHttpGivesACopyLinkWithNothingToCopy(): void
    {
        $bar = SocialBookmarks::render('javascript:alert(1)', 'A', ['copy', 'email']);
        self::assertStringContainsString('class="mtools-share mtools-share-copy" title="Copy link"', $bar);
        self::assertStringNotContainsString('data-mtools-copy=', $bar);
        self::assertStringNotContainsString('javascript:', $bar);
        self::assertStringContainsString('<a href="" class="mtools-share mtools-share-email"', $bar);
    }
}
