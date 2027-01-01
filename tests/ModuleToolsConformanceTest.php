<?php
/**
 * ModuleTools runtime, renderer and filesystem conformance cases.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Tests
 * @package   ModuleTools
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Utility\Filesystem;
use Xoops\ModuleTools\Bootstrap;
use Xoops\ModuleTools\Common\DirectoryChecker;
use Xoops\ModuleTools\Common\FileChecker;
use Xoops\ModuleTools\Common\SocialBookmarks;
use Xoops\ModuleTools\Internal\PackageLanguage;
use Xoops\ModuleTools\Internal\PathContainment;
use Xoops\ModuleTools\Internal\Presentation\PackageTemplate;
use Xoops\ModuleTools\Internal\SampleFolders;

final class ModuleToolsConformanceTest extends TestCase
{
    private function temporaryDirectory(): string
    {
        $base = realpath(sys_get_temp_dir());
        if ($base === false || !@mkdir($dir = $base . '/moduletools-conformance-' . bin2hex(random_bytes(8)), 0700)) {
            self::markTestSkipped('Cannot create a fixture directory under the system temporary directory.');
        }
        return $dir;
    }

    public function testPublishedVersionsAndRuntimeCompatibility(): void
    {
        self::assertSame('1.15.0', Bootstrap::VERSION);
        self::assertSame('1.11.0', Bootstrap::API_VERSION);
        self::assertSame('1.11.0', Bootstrap::apiVersion());
        $ready = Bootstrap::checkRuntime('1.8.0', '1.11.0');
        self::assertSame(['ok' => true, 'errors' => [], 'module_version' => '1.15.0', 'api_version' => '1.11.0'], $ready);
        $future = Bootstrap::checkRuntime('1.12.0', '1.9.3');
        self::assertFalse($future['ok']);
        self::assertSame(['1.15.0', '1.11.0'], [$future['module_version'], $future['api_version']]);
        self::assertCount(1, $future['errors']);
        self::assertStringContainsString('1.12.0', $future['errors'][0]);
    }

    /** Exercise the real loader with distinguishable site and English catalogs. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testLabelLoadsTheSiteCatalogOnlyWhenTheConsumerHasNoLabel(): void
    {
        $dir = $this->temporaryDirectory();
        try {
            mkdir($dir . '/src/Internal', 0700, true);
            $classFile = '/src/Internal/PackageLanguage.php';
            copy(dirname(__DIR__) . $classFile, $dir . $classFile);
            foreach (['english', 'french'] as $language) {
                $catalog = $dir . '/resources/language/' . $language;
                mkdir($catalog, 0700, true);
                file_put_contents($catalog . '/common.php', "<?php define('_CO_MTOOLS_SAMPLE_LABEL', '$language');");
            }
            require_once $dir . $classFile;
            $GLOBALS['xoopsConfig']['language'] = 'french';
            define('_CO_CONSUMER_SAMPLE_LABEL', '_CO_CONSUMER_SAMPLE_LABEL');
            self::assertSame('_CO_CONSUMER_SAMPLE_LABEL', PackageLanguage::label('CONSUMER', 'SAMPLE_LABEL', 'fallback'));
            self::assertFalse(defined('_CO_MTOOLS_SAMPLE_LABEL'));
            self::assertSame('french', PackageLanguage::label('OTHER', 'SAMPLE_LABEL', 'fallback'));
            self::assertSame('_CO_CONSUMER_SAMPLE_LABEL', PackageLanguage::label('CONSUMER', 'SAMPLE_LABEL', 'fallback'));
            self::assertSame('fallback', PackageLanguage::label('OTHER', 'SAMPLE_MISSING', 'fallback'));
        } finally {
            self::assertTrue(Filesystem::deleteDirectory($dir));
        }
    }

    public function testBothCheckersRefuseInvalidModesAndAcceptOctalStringAndIntegerModes(): void
    {
        $dir = $this->temporaryDirectory();
        $file = $dir . '/note';
        $folder = $dir . '/folder';
        try {
            mkdir($folder);
            file_put_contents($file, 'fixture');
            if (!function_exists('chmod') || !@chmod($folder, 0700) || !@chmod($file, 0600)) {
                self::markTestSkipped('Cannot set modes on files and directories on the temporary filesystem.');
            }
            foreach (['0755' => 0755, '0777' => 0777] as $input => $expected) {
                self::assertSame($expected, PathContainment::normalizeMode($input));
            }
            self::assertSame(0, PathContainment::normalizeMode('0000'));
            self::assertSame(0, PathContainment::normalizeMode(0));
            self::assertSame(0777, PathContainment::normalizeMode(0777));
            foreach (['0750', 0700] as $valid) {
                self::assertTrue(DirectoryChecker::setDirectoryPermissions($folder, $valid, $dir));
                self::assertTrue(FileChecker::setFilePermissions($file, $valid, $dir));
                if (DIRECTORY_SEPARATOR === '/') {
                    clearstatcache();
                    self::assertSame(\is_int($valid) ? $valid : 0750, fileperms($folder) & 0777);
                    self::assertSame(\is_int($valid) ? $valid : 0750, fileperms($file) & 0777);
                }
            }
            foreach ([-1, 01000, '1000', '0788', '755x', ' 755', 7.5, true, null, []] as $bad) {
                self::assertNull(PathContainment::normalizeMode($bad));
                self::assertFalse(DirectoryChecker::createDirectory($dir . '/unexpected', $bad, $dir));
                self::assertDirectoryDoesNotExist($dir . '/unexpected');
                self::assertFalse(DirectoryChecker::setDirectoryPermissions($folder, $bad, $dir));
                self::assertFalse(FileChecker::setFilePermissions($file, $bad, $dir));
            }
        } finally {
            self::assertTrue(Filesystem::deleteDirectory($dir));
        }
    }

    public function testTemplateSelectionChecksTheModuleResourceThenFallsBackToThePackage(): void
    {
        $tpl = new class {
            public array $calls = [];
            public bool $exists = true;
            public function templateExists(string $resource): bool
            {
                $this->calls[] = $resource;
                return $this->exists;
            }
        };
        $name = 'moduletools_common_breadcrumb.tpl';
        self::assertSame('db:news_common.tpl', PackageTemplate::resolve($tpl, 'news_common.tpl', $name));
        $tpl->exists = false;
        $fallback = PackageTemplate::resolve($tpl, 'news_common.tpl', $name);
        self::assertStringStartsWith('file:', $fallback);
        self::assertFileExists(substr($fallback, 5));
        self::assertSame(realpath(dirname(__DIR__) . '/resources/templates/' . $name), realpath(substr($fallback, 5)));
        self::assertSame(['db:news_common.tpl', 'db:news_common.tpl'], $tpl->calls);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testEverySamplePairRequiresWebmasterAndSafePaths(bool $reportFiles): void
    {
        require_once XOOPS_ROOT_PATH . '/kernel/user.php';
        $dir = $this->temporaryDirectory();
        try {
            $source = $dir . '/source';
            mkdir($source);
            file_put_contents($source . '/note', 'sample');
            $good = [$source, $dir . '/accepted'];
            $badSource = [$source . '/../source', $dir . '/from-unsafe'];
            $badTarget = [$source, $source . '/../to-unsafe'];
            $pairs = [$badSource, $good, $badTarget];
            $written = [];
            $onFile = $reportFiles ? static function (string $path) use (&$written): void {
                $written[] = realpath($path);
            } : null;
            $user = new \XoopsUser();
            $user->setGroups([XOOPS_GROUP_USERS]);
            foreach ([null, $user] as $caller) {
                $GLOBALS['xoopsUser'] = $caller;
                self::assertSame($pairs, SampleFolders::copy($pairs, onFile: $onFile));
                self::assertSame(['.', '..', 'source'], scandir($dir));
                self::assertSame([], $written);
            }
            $user->setGroups([XOOPS_GROUP_ADMIN]);
            self::assertSame([$badSource, $badTarget], SampleFolders::copy($pairs, onFile: $onFile));
            self::assertSame('sample', file_get_contents($good[1] . '/note'));
            self::assertSame($reportFiles ? [realpath($good[1] . '/note')] : [], $written);
            self::assertDirectoryDoesNotExist($badSource[1]);
            self::assertDirectoryDoesNotExist($dir . '/to-unsafe');
        } finally {
            self::assertTrue(Filesystem::deleteDirectory($dir));
        }
    }

    /** Inspect the emitted attribute before an HTML parser decodes it. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSocialBookmarkEscapesTheShareHrefExactlyOnce(): void
    {
        $html = SocialBookmarks::render('https://example.org/news?a=1&b=2', 'A & B', ['email']);
        self::assertStringContainsString(
            'href="mailto:?subject=A%20%26%20B&amp;body=https%3A%2F%2Fexample.org%2Fnews%3Fa%3D1%26b%3D2"',
            $html,
        );
    }
}
