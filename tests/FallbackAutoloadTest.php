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
