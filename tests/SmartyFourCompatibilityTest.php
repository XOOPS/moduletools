<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * XOOPS 2.7.5 ships Smarty 4, whose only class is the global \Smarty.
 * The development setup installs Smarty 5, so a reference to a Smarty 5
 * class such as \Smarty\Smarty passes the other tests but fails on a site.
 * This test keeps such references out of the library source.
 *
 * @category  Test
 * @package   ModuleTools
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class SmartyFourCompatibilityTest extends TestCase
{
    #[Test]
    public function theSourceUsesNoSmartyFiveClassNames(): void
    {
        $source = \dirname(__DIR__) . '/src';
        $files  = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS)
        );
        $found = [];
        foreach ($files as $file) {
            if ('php' !== $file->getExtension()) {
                continue;
            }
            $lines = \file($file->getPathname()) ?: [];
            foreach ($lines as $number => $line) {
                if (1 === \preg_match('/(?:\\\\|\buse\s+)Smarty\\\\[A-Z]/', $line)) {
                    $found[] = \substr($file->getPathname(), \strlen($source) + 1) . ':' . ($number + 1);
                }
            }
        }

        self::assertSame([], $found, 'Smarty 5 class names break XOOPS 2.7.5 (Smarty 4): ' . \implode(', ', $found));
    }
}
