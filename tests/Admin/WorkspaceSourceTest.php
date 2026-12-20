<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Admin;

use PHPUnit\Framework\TestCase;

final class WorkspaceSourceTest extends TestCase
{
    public function testPackageTextIsUtf8WithoutDoubleEncoding(): void
    {
        $root = dirname(__DIR__, 2);
        $files = [$root . '/CHANGELOG.md'];
        foreach (['src', 'resources'] as $directory) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $directory));
            foreach ($iterator as $file) {
                if ($file->isFile() && in_array($file->getExtension(), ['php', 'css', 'js', 'json', 'md', 'tpl'], true)) {
                    $files[] = $file->getPathname();
                }
            }
        }

        $invalid = [];
        foreach ($files as $path) {
            $text = (string) file_get_contents($path);
            if (
                !mb_check_encoding($text, 'UTF-8') || str_starts_with($text, "\xEF\xBB\xBF")
                || preg_match('/\xC3\xA2(?:\xE2\x80|\xE2\x82|\xC2)/', $text) === 1
            ) {
                $invalid[] = substr($path, strlen($root) + 1);
            }
        }

        self::assertSame([], $invalid);
    }
}
