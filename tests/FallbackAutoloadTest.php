<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests;

use Composer\Autoload\ClassLoader;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class FallbackAutoloadTest extends TestCase
{
    private string $fixture;
    private \Closure $loader;

    protected function setUp(): void
    {
        $this->fixture = sys_get_temp_dir() . '/moduletools-autoload-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->fixture . '/src', 0700, true));
        $bootstrap = $this->fixture . '/src/fallback_autoload.php';
        self::assertTrue(copy(dirname(__DIR__) . '/src/fallback_autoload.php', $bootstrap));
        $before = spl_autoload_functions();
        require_once $bootstrap;
        $after = spl_autoload_functions();
        self::assertSame($before, array_slice($after, 0, -1));
        $loader = end($after);
        self::assertInstanceOf(\Closure::class, $loader);
        $this->loader = $loader;
        require_once $bootstrap;
        self::assertSame($after, spl_autoload_functions());
    }

    protected function tearDown(): void
    {
        spl_autoload_unregister($this->loader);
        foreach (glob($this->fixture . '/src/*.php') ?: [] as $file) {
            unlink($file);
        }
        foreach (glob($this->fixture . '/*.php') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->fixture . '/src');
        rmdir($this->fixture);
    }

    public function testLoadsNewClassWithinSrc(): void
    {
        $path = $this->fixture . '/src/FallbackFixture.php';
        file_put_contents($path, '<?php namespace Xoops\ModuleTools; class FallbackFixture {}');
        $class = 'Xoops\\ModuleTools\\FallbackFixture';
        self::assertTrue(class_exists($class));
        self::assertSame(realpath($path), (new ReflectionClass($class))->getFileName());
    }

    public function testIgnoresOtherNamespaces(): void
    {
        file_put_contents($this->fixture . '/src/ForeignFixture.php', '<?php namespace Other\ModuleTools; class ForeignFixture {}');
        ($this->loader)('Other\\ModuleTools\\ForeignFixture');
        self::assertFalse(class_exists('Other\\ModuleTools\\ForeignFixture', false));
    }

    public function testRefusesTraversal(): void
    {
        file_put_contents($this->fixture . '/Outside.php', '<?php throw new \RuntimeException("Outside src");');
        ($this->loader)('Xoops\\ModuleTools\\..\\Outside');
        self::assertFalse(class_exists('Xoops\\ModuleTools\\..\\Outside', false));
    }

    public function testRefusesSymlinkLeavingSrc(): void
    {
        $outside = $this->fixture . '/Outside.php';
        file_put_contents($outside, '<?php namespace Xoops\ModuleTools; class LinkedFixture {}');
        if (!function_exists('symlink') || !@symlink($outside, $this->fixture . '/src/LinkedFixture.php')) {
            self::markTestSkipped('Cannot create a file symlink on this platform.');
        }
        self::assertFalse(class_exists('Xoops\\ModuleTools\\LinkedFixture'));
    }

    public function testLoadsThroughLinkedSourceAndRefusesLinkedDirectoryOutsideIt(): void
    {
        $source = $this->fixture . '/src';
        $linkedSource = $this->fixture . '/linked-src';
        $escape = $source . '/External';
        $outside = $this->fixture . '/outside';
        self::assertTrue(mkdir($outside));
        $outsideFile = $outside . '/EscapedFixture.php';
        $insideFile = $source . '/JunctionFixture.php';
        file_put_contents($outsideFile, '<?php namespace Xoops\ModuleTools\External; class EscapedFixture {}');
        file_put_contents($insideFile, '<?php namespace Xoops\ModuleTools; class JunctionFixture {}');

        $sourceLinked = $escapeLinked = false;
        $loader = null;
        try {
            $sourceLinked = self::linkDirectory($linkedSource, $source);
            $escapeLinked = self::linkDirectory($escape, $outside);
            if (!$sourceLinked || !$escapeLinked) {
                self::markTestSkipped('Cannot create directory links on this filesystem.');
            }
            self::assertSame(realpath($insideFile), realpath($linkedSource . '/JunctionFixture.php'));
            $resolvedOutside = realpath($outsideFile);
            self::assertIsString($resolvedOutside);
            self::assertSame($resolvedOutside, realpath($linkedSource . '/External/EscapedFixture.php'));

            require $linkedSource . '/fallback_autoload.php';
            $loaders = spl_autoload_functions();
            $loader = end($loaders);
            self::assertInstanceOf(\Closure::class, $loader);
            self::assertNotSame($this->loader, $loader);

            $insideClass = 'Xoops\\ModuleTools\\JunctionFixture';
            $loader($insideClass);
            self::assertTrue(class_exists($insideClass, false));
            self::assertSame(realpath($insideFile), (new ReflectionClass($insideClass))->getFileName());

            $outsideClass = 'Xoops\\ModuleTools\\External\\EscapedFixture';
            $loader($outsideClass);
            self::assertFalse(class_exists($outsideClass, false));
        } finally {
            if ($loader instanceof \Closure && $loader !== $this->loader) {
                spl_autoload_unregister($loader);
            }
            foreach ([$linkedSource => $sourceLinked, $escape => $escapeLinked] as $path => $linked) {
                if ($linked) {
                    PHP_OS_FAMILY === 'Windows' ? rmdir($path) : unlink($path);
                }
            }
            unlink($outsideFile);
            rmdir($outside);
        }
    }

    private static function linkDirectory(string $link, string $target): bool
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return function_exists('symlink') && @symlink($target, $link);
        }

        if (!function_exists('exec')) {
            return false;
        }
        exec('mklink /J ' . escapeshellarg($link) . ' ' . escapeshellarg($target) . ' 2>&1', $output, $status);
        return $status === 0;
    }

    public function testAuthoritativeComposerEntryWins(): void
    {
        $class = 'Xoops\\ModuleTools\\KnownFixture';
        $path = $this->fixture . '/KnownFixture.php';
        file_put_contents($path, '<?php namespace Xoops\ModuleTools; class KnownFixture {}');
        file_put_contents($this->fixture . '/src/KnownFixture.php', '<?php throw new \RuntimeException("Composer was bypassed");');

        $composer = new ClassLoader();
        $composer->setClassMapAuthoritative(true);
        $composer->addClassMap([$class => $path]);
        $composer->register(true);
        try {
            self::assertTrue(class_exists($class));
            self::assertSame(realpath($path), (new ReflectionClass($class))->getFileName());
        } finally {
            $composer->unregister();
        }
    }
}
