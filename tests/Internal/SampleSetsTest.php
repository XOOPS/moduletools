<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Internal;

use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Utility\Filesystem;
use Xoops\ModuleTools\Common\TestdataSample;
use Xoops\ModuleTools\Internal\SampleDataStore;
use Xoops\ModuleTools\Internal\SampleFolders;
use Xoops\ModuleTools\Internal\SampleSetForm;
use Xoops\ModuleTools\Internal\SampleSets;

/**
 * @category  Test
 * @package   ModuleTools
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class SampleSetsTest extends TestCase
{
    private const ID = 'english/Exports-2026-12-16-14-12-01-abc01234';
    private string $tmp;
    private string $root;
    private SampleSets $sets;
    private SampleSetForm $form;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/mt-sets-' . bin2hex(random_bytes(8));
        $this->root = $this->tmp . '/testdata';
        mkdir($this->root . '/english/shipped', 0755, true);
        mkdir($this->root . '/arabic');
        mkdir($this->root . '/uploads');
        foreach (['english', 'english/shipped', 'arabic', 'uploads'] as $set) {
            file_put_contents($this->root . '/' . $set . '/items.yml', "- id: 1\n- id: 2\n");
        }
        $this->sets = new SampleSets($this->root, $this->tmp);
        $this->form = new SampleSetForm('demo', new class {
            private array $tokens = [];

            public function createToken(int $timeout, string $name): string
            {
                return $this->tokens[$name] = 'valid';
            }

            public function check(bool $clear, string $value, string $name): bool
            {
                if (($this->tokens[$name] ?? '') !== $value) {
                    return false;
                }
                unset($this->tokens[$name]);
                return true;
            }
        });
    }

    protected function tearDown(): void
    {
        Filesystem::deleteDirectory($this->tmp);
    }

    private function export(): string
    {
        $dir = $this->root . '/' . self::ID;
        $stage = $this->root . '/english/.partial';
        mkdir($stage);
        file_put_contents($stage . '/items.yml', "- id: 42\n");
        $this->sets->publish($stage, $dir, $this->sets->stageManifest($stage, 'My <set>', '2.0 RC1'));
        return $dir;
    }

    public function testFailedPublicationRemovesOnlyItsOwnReceipt(): void
    {
        $this->export();
        $before = glob($this->tmp . '/*.sha256');
        self::assertCount(1, $before);
        $stage = $this->root . '/english/.partial';
        mkdir($stage);
        file_put_contents($stage . '/items.yml', "- id: 42\n");
        $occupied = $this->root . '/english/shipped';
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unable to publish the sample export.');
        try {
            $this->sets->publish($stage, $occupied, $this->sets->stageManifest($stage, 'Test', '2.0'));
        } finally {
            self::assertSame($before, glob($this->tmp . '/*.sha256'));
            self::assertTrue($this->sets->resolve(self::ID)['local']);
            self::assertSame("- id: 1\n- id: 2\n", file_get_contents($occupied . '/items.yml'));
        }
    }

    public function testFirstExportIsAvailableWithoutCreatingTheDirectoryOnRead(): void
    {
        $path = $this->root . '/arabic/testdata';
        $catalog = new SampleSets($path, $this->tmp);
        $html = $this->form->render($catalog, 'english', 'index.php');
        self::assertStringContainsString('value="export"', $html);
        self::assertStringNotContainsString('value="import"', $html);
        self::assertFileDoesNotExist($path);

        file_put_contents($path, 'invalid');
        $this->expectException(\RuntimeException::class);
        (new SampleSets($path, $this->tmp))->scan();
    }

    public function testExportGuardsAreOptionalForImport(): void
    {
        $id = str_replace('english/', 'spanish/', self::ID);
        $stage = $this->root . '/spanish/.partial';
        mkdir($stage, 0755, true);
        file_put_contents($stage . '/items.yml', "- id: 42\n");
        $dir = $this->root . '/' . $id;
        $this->sets->publish($stage, $dir, $this->sets->stageManifest($stage, '', '2.0'));
        self::assertSame("<?php\nhttp_response_code(404);\nexit;\n", file_get_contents($this->root . '/spanish/index.php'));
        self::assertSame("<?php\nhttp_response_code(404);\nexit;\n", file_get_contents($dir . '/index.php'));
        self::assertFileDoesNotExist($dir . '/uploads/index.php');
        self::assertFileDoesNotExist($this->root . '/english/index.php');
        $set = $this->sets->resolve($id);
        $fingerprint = $this->sets->importFingerprint($set);

        // An older set has the same import fingerprint without its index guard.
        unlink($dir . '/index.php');
        self::assertSame($fingerprint, $this->sets->importFingerprint($this->sets->resolve($id)));
    }

    public function testDiscoveryUsesTheActualFixtureSpelling(): void
    {
        $directory = $this->root . '/english/mixed';
        mkdir($directory);
        foreach (['items.YML', 'pages.YamL', 'news.yaml', 'other.yml'] as $filename) {
            file_put_contents($directory . '/' . $filename, '- id: 42');
        }
        self::assertSame(4, $this->sets->resolve('english/mixed')['count']);
        $files = SampleSets::fixtureFiles($directory);
        self::assertSame($directory . '/items.YML', $files['items']);
        self::assertSame($directory . '/pages.YamL', $files['pages']);
    }

    public function testInterruptedPrivateCleanupCanResumeWithoutRepublishing(): void
    {
        $dir = $this->export();
        $receipt = glob($this->tmp . '/*.sha256')[0];
        $pending = $receipt . '.deleting';
        self::assertTrue(rename($dir, $pending));
        self::assertTrue(rename($pending . '/items.yml', $this->tmp . '/removed.yml'));
        self::assertArrayNotHasKey(self::ID, $this->sets->scan());
        $this->sets->delete(self::ID);
        self::assertDirectoryDoesNotExist($pending);
        self::assertFileDoesNotExist($receipt);
        self::assertFileExists($this->tmp . '/removed.yml');
    }

    public function testPendingCleanupRejectsChangedFiles(): void
    {
        $dir = $this->export();
        $pending = glob($this->tmp . '/*.sha256')[0] . '.deleting';
        self::assertTrue(rename($dir, $pending));
        file_put_contents($pending . '/items.yml', 'changed');
        $this->expectException(\RuntimeException::class);
        try {
            $this->sets->delete(self::ID);
        } finally {
            self::assertFileExists($pending . '/items.yml');
            self::assertFileExists($pending . '/manifest.json');
        }
    }

    public function testConfirmationIsBoundToLegacyFixtureContents(): void
    {
        $this->form->render($this->sets, 'english', 'index.php');
        $post = ['XOOPS_TOKEN_REQUEST' => 'valid'];
        $this->form->confirm($this->sets, 'english', 'import', '2.0', $post);
        file_put_contents($this->root . '/english/items.yml', '- id: 3');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('expired');
        $this->form->confirm($this->sets, 'english', 'import', '2.0', $post + ['confirm' => '1']);
    }

    public function testConfirmationChecksManifestFilesEvenBeforeShowingThePrompt(): void
    {
        $dir = $this->export();
        file_put_contents($dir . '/items.yml', '- id: 3');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('do not match');
        $this->sets->importFingerprint($this->sets->resolve(self::ID));
    }

    public function testReceiptsAreProvisionedOnlyForTheFirstExport(): void
    {
        $this->sets = SampleDataStore::catalog($this->root, $this->tmp);
        self::assertFalse($this->sets->resolve('english')['local']);
        self::assertDirectoryDoesNotExist($this->tmp . '/data');
        $this->export();
        self::assertDirectoryExists($this->tmp . '/data');
        self::assertTrue($this->sets->resolve(self::ID)['local']);
    }

    public function testReceiptPathCannotBeAFile(): void
    {
        file_put_contents($this->tmp . '/data', 'not a folder');
        $this->expectException(\RuntimeException::class);
        SampleDataStore::catalog($this->root, $this->tmp);
    }

    public function testAdminRetryNeedsTheOriginalReceiptAndItsOwnToken(): void
    {
        $dir = $this->export();
        $receipt = glob($this->tmp . '/*.sha256')[0];
        $pending = $receipt . '.deleting.' . str_replace('/', '.', self::ID);
        self::assertTrue(rename($dir, $pending));
        self::assertTrue(rename($pending . '/items.yml', $this->tmp . '/removed.yml'));
        $html = $this->form->render($this->sets, 'english', 'index.php');
        self::assertStringContainsString('Retry deletion of ' . self::ID, $html);
        self::assertArrayNotHasKey(self::ID, $this->sets->scan());
        try {
            $this->form->confirm($this->sets, self::ID, 'retry', '2.0', ['XOOPS_TOKEN_REQUEST' => 'bad']);
            self::fail('Unverified retry accepted.');
        } catch (\RuntimeException $failure) {
            self::assertStringContainsString('expired', $failure->getMessage());
        }
        self::assertTrue(rename($receipt, $receipt . '.saved'));
        self::assertSame([], $this->sets->pendingDeletions());
        self::assertTrue(rename($receipt . '.saved', $receipt));
        self::assertNull($this->form->confirm($this->sets, self::ID, 'retry', '2.0', ['XOOPS_TOKEN_REQUEST' => 'valid']));
        $this->sets->delete(self::ID);
        self::assertDirectoryDoesNotExist($pending);
        self::assertSame([], $this->sets->pendingDeletions());
    }

    public function testListsLanguageDefaultsAndShippedSetsAndCountsLegacyRows(): void
    {
        mkdir($this->root . '/123');
        file_put_contents($this->root . '/123/items.yml', '[]');
        $sets = $this->sets->scan();
        self::assertSame(['arabic', 'english', 'english/shipped'], array_keys($sets));
        self::assertSame(2, $sets['arabic']['count']);
        $html = $this->form->render($this->sets, 'arabic', 'index.php');
        self::assertStringContainsString('value="arabic" data-local="0" selected', $html);
        self::assertStringContainsString('value="delete" disabled', $html);
        self::assertStringContainsString('<optgroup label="english">', $html);
        self::assertStringContainsString('value="english" data-local="0" selected', $this->form->render($this->sets, 'french', 'index.php'));
    }

    public function testImportNamesTheSetAndWarnsOnDifferentModuleVersion(): void
    {
        $this->export();
        $html = $this->form->render($this->sets, 'english', 'index.php');
        self::assertStringContainsString('data-local="1"', $html);
        $post = ['XOOPS_TOKEN_REQUEST' => 'valid'];
        $confirm = $this->form->confirm($this->sets, self::ID, 'import', '2.0 RC2', $post);
        self::assertStringContainsString('My &lt;set&gt;', $confirm);
        self::assertStringContainsString('ALL current module data', $confirm);
        self::assertStringContainsString('2.0 RC1', $confirm);
        self::assertStringContainsString('2.0 RC2', $confirm);
        $this->expectException(\RuntimeException::class);
        $this->form->confirm($this->sets, self::ID, 'delete', '2.0 RC2', $post + ['confirm' => '1']);
    }

    public function testDeletesOnlyTheConfirmedLocalSet(): void
    {
        $dir = $this->export();
        $this->form->render($this->sets, 'english', 'index.php');
        $post = ['XOOPS_TOKEN_REQUEST' => 'valid'];
        $html = $this->form->confirm($this->sets, self::ID, 'delete', '2.0', $post);
        self::assertStringContainsString('My &lt;set&gt;', $html);
        self::assertFileExists($dir . '/items.yml');
        self::assertNull($this->form->confirm($this->sets, self::ID, 'delete', '2.0', $post + ['confirm' => '1']));
        $this->sets->delete(self::ID);
        self::assertDirectoryDoesNotExist($dir);
        self::assertFileExists($this->root . '/english/items.yml');
        self::assertFileExists($this->root . '/uploads/items.yml');
    }

    public function testMissingUploadStopsExportWithRemedyAndDebugDetail(): void
    {
        defined('XOOPS_GROUP_ADMIN') || define('XOOPS_GROUP_ADMIN', '1');
        $GLOBALS['xoopsUser'] = new \XoopsUser(false, ['1']);
        $GLOBALS['xoopsLogger'] = $logger = new class {
            public string $entry = '';

            public function addExtra(string $label, string $message): void
            {
                $this->entry = $message;
            }
        };
        $stage = $this->root . '/english/.partial';
        mkdir($stage);
        file_put_contents($stage . '/items.yml', "- filename: missing.jpg\n");
        try {
            $this->sets->stageManifest($stage, '', '2.0', ['items' => ['filename' => 'images']]);
            self::fail('Missing upload accepted.');
        } catch (\RuntimeException $failure) {
            self::assertStringContainsString('images/missing.jpg', $failure->getMessage());
            self::assertStringContainsString('delete the record', $failure->getMessage());
            self::assertStringContainsString($failure->getMessage(), $logger->entry);
            self::assertStringContainsString('Source: ' . XOOPS_UPLOAD_PATH . '/', $logger->entry);
            self::assertStringContainsString('images/missing.jpg. Destination: ' . $stage, $logger->entry);
        } finally {
            unset($GLOBALS['xoopsUser'], $GLOBALS['xoopsLogger']);
        }
    }

    public function testUploadFailureLogStaysOnOneLine(): void
    {
        $GLOBALS['xoopsLogger'] = $logger = new class {
            public string $entry = '';

            public function addExtra(string $label, string $message): void
            {
                $this->entry = $message;
            }
        };
        try {
            $log = new \ReflectionMethod(SampleSets::class, 'logUploadFailure');
            $log->invoke(null, "Stopped.\nForged: entry", "/uploads/a\r\nb.jpg", "/stage/c\x00d.jpg");
            self::assertSame('Stopped. Forged: entry Source: /uploads/a b.jpg. Destination: /stage/c d.jpg.', $logger->entry);
        } finally {
            unset($GLOBALS['xoopsLogger']);
        }
    }

    public function testImageActionsHaveDefaultLabelsWithoutModuleOverrides(): void
    {
        $html = $this->form->render($this->sets, 'english', '?op=datasets');

        self::assertStringContainsString('Import with images</a>', $html);
        self::assertStringContainsString('Export with images</a>', $html);
        self::assertStringContainsString('op=load&amp;XOOPS_TOKEN_REQUEST=valid', $html);
        self::assertStringContainsString('op=save&amp;XOOPS_TOKEN_REQUEST=valid', $html);
    }

    public function testImageLinksCarryTheRequestToken(): void
    {
        foreach (['LOAD', 'SAVE'] as $action) {
            define('_AM_IMGDEMO_SAMPLE_IMAGES_' . $action, $action . ' with images');
            define('_AM_IMGDEMO_SAMPLE_IMAGES_' . $action . '_DESC', 'Includes the image files.');
        }
        $form = new SampleSetForm('imgdemo', new class {
            public function createToken(int $timeout, string $name): string
            {
                return 'XOOPS_TOKEN' === $name ? 'link token' : 'form';
            }
        });
        $html = $form->render($this->sets, 'english', '?op=datasets');
        self::assertStringContainsString('href="?op=load&amp;XOOPS_TOKEN_REQUEST=link%20token"', $html);
        self::assertStringContainsString('href="?op=save&amp;XOOPS_TOKEN_REQUEST=link%20token"', $html);
    }

    public function testSampleControlsGroupTheExportAndKeepDeleteDisabled(): void
    {
        $html = $this->form->render($this->sets, 'english', '?op=datasets');
        self::assertMatchesRegularExpression(
            '/<span class="xo-sd-export">(?:(?!<\/span>).)*value="export"(?:(?!<\/span>).)*<\/span>/s',
            $html
        );
        self::assertSame(1, preg_match('/name="dataset" title="([^"]+)"/', $html, $title));
        self::assertSame(1, preg_match('/<option [^>]*selected>([^<]+)<\/option>/', $html, $option));
        self::assertSame($option[1], $title[1]);
        self::assertStringContainsString('this.title=this.selectedOptions[0].text', $html);
        self::assertMatchesRegularExpression('/value="import".*value="export".*value="delete"/s', $html);
        self::assertStringContainsString('value="delete" disabled', $html);
        self::assertStringContainsString('value="export"', $html);
        self::assertStringContainsString('Exports are stored in a public folder of the module and should contain sample data only.', $html);
    }

    public function testNamedSetOwnsOnlyTheReferencedUploads(): void
    {
        defined('XOOPS_GROUP_ADMIN') || define('XOOPS_GROUP_ADMIN', '1');
        $GLOBALS['xoopsUser'] = new \XoopsUser(false, ['1']);
        $module = basename($this->tmp);
        $root = $this->tmp . '/' . $module . '/testdata';
        $dir = $root . '/' . self::ID;
        $stage = $root . '/english/.partial';
        mkdir($stage, 0755, true);
        $logo = 'events/logos/AktivtagmitdenNaturfreunden.63a4ad83766f5.jpg';
        file_put_contents($stage . '/items.yml', "- id: 1\n  filename: $logo\n- id: 2\n  filename: v1.2.pdf\n");
        mkdir($this->tmp . '/images/events/logos', 0755, true);
        file_put_contents($this->tmp . '/images/' . $logo, 'keep');
        file_put_contents($this->tmp . '/images/v1.2.pdf', 'document');
        file_put_contents($this->tmp . '/images/other.txt', 'unrelated');
        $sets = new SampleSets($root, $this->tmp);
        try {
            $hash = $sets->stageManifest($stage, '', '2.0', ['items' => ['filename' => 'images']]);
            $sets->publish($stage, $dir, $hash);
            self::assertSame("<?php\nhttp_response_code(404);\nexit;\n", file_get_contents($dir . '/uploads/index.php'));
            self::assertFileExists($dir . '/uploads/images/events/logos/index.php');
            self::assertSame('keep', file_get_contents($dir . '/uploads/images/' . $logo));
            self::assertSame('document', file_get_contents($dir . '/uploads/images/v1.2.pdf'));
            self::assertFileDoesNotExist($dir . '/uploads/images/other.txt');
            $set = $sets->resolve(self::ID);
            self::assertNotEmpty($sets->importFingerprint($set));
            file_put_contents($dir . '/uploads/images/v1.2.pdf', 'changed');
            try {
                $sets->importFingerprint($set);
                self::fail('Changed upload was accepted.');
            } catch (\RuntimeException $failure) {
                self::assertStringContainsString('do not match', $failure->getMessage());
            }
            file_put_contents($dir . '/uploads/images/v1.2.pdf', 'document');
            $pairs = $sets->uploadPairs($dir);
            self::assertSame($dir . '/uploads', $pairs[0][0]);
            self::assertSame(realpath($this->tmp), realpath($pairs[0][1]));
            $restored = $this->tmp . '/restored';
            self::assertSame([], SampleFolders::copy([[$pairs[0][0], $restored]], required: true));
            self::assertSame('keep', file_get_contents($restored . '/images/' . $logo));
            self::assertFileDoesNotExist($restored . '/index.php');
            self::assertFileDoesNotExist($restored . '/images/events/logos/index.php');
            $sets->delete(self::ID);
            self::assertFileExists($this->tmp . '/images/' . $logo);
            self::assertFileExists($this->tmp . '/images/v1.2.pdf');
            self::assertFileExists($this->tmp . '/images/other.txt');
        } finally {
            unset($GLOBALS['xoopsUser']);
        }
    }

    public function testRejectsUnsafeAssetNames(): void
    {
        $dir = $this->export();
        mkdir($dir . '/uploads');
        foreach (['.hidden.jpg', 'v1..2.pdf', 'file.php', 'file.PHP.jpg', 'index.php'] as $name) {
            $file = $dir . '/uploads/' . $name;
            file_put_contents($file, 'unexpected');
            try {
                $this->sets->uploadPairs($dir);
                self::fail('Accepted ' . $name);
            } catch (\RuntimeException $error) {
                self::assertSame('Unexpected sample upload.', $error->getMessage());
            } finally {
                unlink($file);
            }
        }
    }

    public function testRejectsUnknownName(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->sets->delete('english/unknown');
    }

    public function testRejectsTraversal(): void
    {
        $this->export();
        $this->expectException(\RuntimeException::class);
        $this->sets->delete('english/../' . self::ID);
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testProtectedSetErrorKeepsPlainLanguageText(): void
    {
        $message = "Protected & locked set's name";
        define('_CO_MTOOLS_DATASET_PROTECTED', $message);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($message);
        $this->form->confirm($this->sets, 'english/shipped', 'delete', '2.0', []);
    }

    public function testRejectsShippedSet(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->sets->delete('english/shipped');
    }

    public function testRejectsLanguageDefault(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->sets->delete('english');
    }

    public function testDatedNameAndCopiedManifestDoNotConferOwnership(): void
    {
        $dir = $this->export();
        $shipped = str_replace('abc01234', 'abcd1234', self::ID);
        rename($dir, $this->root . '/' . $shipped);
        $this->expectException(\RuntimeException::class);
        $this->sets->delete($shipped);
    }

    public function testRejectsUnexpectedFilesBeforeRemovingAnything(): void
    {
        $dir = $this->export();
        file_put_contents($dir . '/zzz.txt', 'keep');
        $this->expectException(\RuntimeException::class);
        try {
            $this->sets->delete(self::ID);
        } finally {
            self::assertFileExists($dir . '/items.yml');
            self::assertFileExists($dir . '/manifest.json');
        }
    }

    public function testRefusesALinkToAnExternalDirectory(): void
    {
        $dir = $this->export();
        $link = $dir . '/uploads';
        if ('\\' === DIRECTORY_SEPARATOR) {
            $process = proc_open(
                [
                    'powershell.exe', '-NoProfile', '-NonInteractive', '-Command',
                    'New-Item -ItemType Junction -Path uploads -Target (Resolve-Path -LiteralPath ../../uploads).Path -ErrorAction Stop',
                ],
                [1 => ['file', 'NUL', 'w']],
                $pipes,
                $dir,
            );
            self::assertIsResource($process);
            self::assertSame(0, proc_close($process));
        } else {
            self::assertTrue(symlink($this->root . '/uploads', $link));
        }
        $this->expectException(\RuntimeException::class);
        try {
            $this->sets->delete(self::ID);
        } finally {
            self::assertFileExists($this->root . '/uploads/items.yml');
            self::assertFileExists($dir . '/items.yml');
            DIRECTORY_SEPARATOR === '\\' ? rmdir($link) : unlink($link);
        }
    }

    public function testRejectsBadToken(): void
    {
        $this->export();
        $this->form->render($this->sets, 'english', 'index.php');
        $this->expectException(\RuntimeException::class);
        $this->form->confirm($this->sets, self::ID, 'delete', '2.0', ['XOOPS_TOKEN_REQUEST' => 'wrong']);
    }

    public function testNonAdministratorCannotDispatch(): void
    {
        $admin = $GLOBALS['xoopsUserIsAdmin'] ?? false;
        $method = $_SERVER['REQUEST_METHOD'] ?? null;
        $GLOBALS['xoopsUserIsAdmin'] = false;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        try {
            $helper = new class {
                public function dirname(): string
                {
                    return 'demo';
                }

                public function loadLanguage(string $catalog): void
                {
                }

                public function path(string $path): string
                {
                    return $path;
                }
            };
            self::assertStringContainsString('Administrator POST required', (new TestdataSample($helper))->dataSets());
        } finally {
            $GLOBALS['xoopsUserIsAdmin'] = $admin;
            $_SERVER['REQUEST_METHOD'] = $method;
        }
    }
}
