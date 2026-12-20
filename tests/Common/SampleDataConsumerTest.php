<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Common;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Utility\Filesystem;
use Xoops\ModuleTools\Common\FilesystemPath;
use Xoops\ModuleTools\Common\SampleDataFiles;
use Xoops\ModuleTools\Common\SampleDataSelection;
use Xoops\ModuleTools\Internal\SampleDataStore;
use Xoops\ModuleTools\Internal\SampleSetForm;
use Xoops\ModuleTools\Internal\SampleSets;

#[CoversClass(FilesystemPath::class)]
#[CoversClass(SampleDataFiles::class)]
#[CoversClass(SampleDataSelection::class)]
#[RunTestsInSeparateProcesses]
final class SampleDataConsumerTest extends TestCase
{
    private string $tmp;
    private string $root;
    private string $set;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/mt-consumer-' . bin2hex(random_bytes(6));
        $this->root = $this->tmp . '/demo/testdata';
        $this->set = $this->root . '/english';
        self::assertTrue(mkdir($this->set . '/uploads', 0755, true));
        file_put_contents($this->set . '/items.yml', "- id: 1\n");
        defined('XOOPS_VAR_PATH') || define('XOOPS_VAR_PATH', $this->tmp);
    }

    protected function tearDown(): void
    {
        Filesystem::deleteDirectory($this->tmp);
    }

    public function testLocalPathsCheckTheDirectoryBoundaryAndRejectInvalidInput(): void
    {
        self::assertTrue(FilesystemPath::isSafe($this->set));
        self::assertTrue(FilesystemPath::isWithin($this->set, $this->root));
        self::assertFalse(FilesystemPath::isWithin($this->root . '-neighbor', $this->root));
        self::assertFalse(FilesystemPath::isWithin($this->set . '/..', $this->root));
        self::assertFalse(FilesystemPath::isLink($this->set));
        self::assertFalse(FilesystemPath::isSafe("bad\0path"));
    }

    public function testFixtureDiscoveryAndCopyUseValidatedAssetsAndSkipTheGuard(): void
    {
        defined('XOOPS_GROUP_ADMIN') || define('XOOPS_GROUP_ADMIN', '1');
        $GLOBALS['xoopsUser'] = new \XoopsUser(false, ['1']);
        $source = $this->set . '/uploads';
        $destination = $this->tmp . '/attachments';
        file_put_contents($source . '/sample.txt', 'sample');
        SampleSets::writeIndexGuard($source);

        self::assertSame(['items' => $this->set . '/items.yml'], SampleDataFiles::fixtures($this->set));
        self::assertSame([[$source, XOOPS_UPLOAD_PATH . '/demo']], SampleDataFiles::uploadPairs($this->root, $this->set));
        SampleDataFiles::copyUploads($this->root, $this->set, $destination);
        self::assertSame('sample', file_get_contents($destination . '/sample.txt'));
        self::assertFileDoesNotExist($destination . '/index.php');
    }

    public function testModuleAdminCannotCopySampleUploads(): void
    {
        defined('XOOPS_GROUP_ADMIN') || define('XOOPS_GROUP_ADMIN', '1');
        $GLOBALS['xoopsUser'] = new \XoopsUser(true, ['2']);
        file_put_contents($this->set . '/uploads/sample.txt', 'sample');

        $this->expectExceptionMessage('Could not copy the sample uploads.');
        SampleDataFiles::copyUploads($this->root, $this->set, $this->tmp . '/attachments');
    }

    public function testConfirmationUsesTheExistingSelectorTokenAndCurrentFixture(): void
    {
        $security = new class {
            private array $tokens = [];

            public function createToken(int $timeout, string $name): string
            {
                return $this->tokens[$name] = (string) count($this->tokens) . '-token';
            }

            public function check(bool $clear, string $token, string $name): bool
            {
                if (($this->tokens[$name] ?? null) !== $token) {
                    return false;
                }
                unset($this->tokens[$name]);
                return true;
            }
        };
        $selection = new SampleDataSelection($this->root, 'demo', $security);
        $form = new SampleSetForm('demo', $security);
        $catalog = SampleDataStore::catalog($this->root);
        $post = ['XOOPS_TOKEN_REQUEST' => $security->createToken(0, 'MTOOLS_SETS_demo')];
        $selection->authorize($post);
        self::assertSame($this->set, $selection->importDirectory('english'));

        $post['XOOPS_TOKEN_REQUEST'] = $security->createToken(0, 'MTOOLS_SETS_demo');
        $html = $form->confirm($catalog, 'english', 'import', '1.0', $post);
        self::assertSame(1, preg_match('/name="XOOPS_TOKEN_REQUEST" value="([^"]+)"/', (string) $html, $match));
        $confirmed = ['confirm' => '1', 'XOOPS_TOKEN_REQUEST' => $match[1]];
        self::assertSame($this->set, $selection->confirmImport('english', '1.0', $confirmed));

        $post['XOOPS_TOKEN_REQUEST'] = $security->createToken(0, 'MTOOLS_SETS_demo');
        $form->confirm($catalog, 'english', 'import', '1.0', $post);
        file_put_contents($this->set . '/items.yml', "- id: 2\n");
        $this->expectException(\RuntimeException::class);
        $selection->confirmImport('english', '1.0', $confirmed);
    }
}
