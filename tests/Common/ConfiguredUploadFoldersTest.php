<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Common;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Common\ConfiguredUploadFolders;

#[CoversClass(ConfiguredUploadFolders::class)]
final class ConfiguredUploadFoldersTest extends TestCase
{
    public function testThePageThatShowsTheButtonAlsoAnswersIt(): void
    {
        $module = rtrim(XOOPS_UPLOAD_PATH, '/\\') . '/mt-upload-page-' . bin2hex(random_bytes(8));
        $folder = $module . '/declared';
        mkdir($module . '/config', 0777, true);
        file_put_contents($module . '/config/config.php', '<?php return ' . var_export(['uploadFolders' => [$folder]], true) . ';');
        defined('XOOPS_GROUP_ADMIN') || define('XOOPS_GROUP_ADMIN', '1');
        $oldPost = $_POST;
        $oldGlobals = array_intersect_key($GLOBALS, array_flip(['xoopsUser', 'xoopsSecurity']));
        $GLOBALS['xoopsUser'] = new \XoopsUser(true, [XOOPS_GROUP_ADMIN]);
        $security = $this->createStub(UploadFolderSecurity::class);
        $security->method('check')->willReturn(true);
        $GLOBALS['xoopsSecurity'] = $security;
        try {
            $folders = new ConfiguredUploadFolders($module, 'workspace-tools.php');
            self::assertStringContainsString("<form action='workspace-tools.php' method='post'", $folders->render());
            self::assertStringContainsString("<form action='index.php' method='post'", (new ConfiguredUploadFolders($module))->render());

            $_POST = ['op' => 'mtools_createdir', 'path' => $folder, 'mode' => PHP_OS_FAMILY === 'Windows' ? '0777' : '0755'];
            try {
                $folders->handle();
                self::fail('The button did nothing.');
            } catch (\RuntimeException) {
                self::assertDirectoryExists($folder);
            }
        } finally {
            $_POST = $oldPost;
            unset($GLOBALS['xoopsUser'], $GLOBALS['xoopsSecurity']);
            foreach ($oldGlobals as $key => $value) {
                $GLOBALS[$key] = $value;
            }
            is_dir($folder) && rmdir($folder);
            unlink($module . '/config/config.php');
            rmdir($module . '/config');
            rmdir($module);
        }
    }

    public static function refusedActions(): iterable
    {
        yield 'undeclared path' => ['undeclared', 'mtools_createdir', false, true];
        yield 'upload root' => ['root', 'mtools_setdirperm', false, true];
        yield 'upload root with a dot segment' => ['root-alias', 'mtools_setdirperm', false, true];
        yield 'declared path with trailing whitespace' => ['declared-with-space', 'mtools_createdir', false, true];
        yield 'wrong mode' => ['declared', 'mtools_createdir', true, true];
        yield 'declared path reaches token validation' => ['declared', 'mtools_createdir', false, false];
    }

    #[DataProvider('refusedActions')]
    public function testRefusesActionsOutsideTheConfiguredPolicy(string $target, string $operation, bool $wrongMode, bool $refused): void
    {
        if (!defined('_NOPERM')) {
            define('_NOPERM', 'Permission denied.');
        }
        $uploadRoot = rtrim(XOOPS_UPLOAD_PATH, '/\\');
        $module = $uploadRoot . '/mt-upload-admin-' . bin2hex(random_bytes(8));
        $config = $module . '/config/config.php';
        $declared = $module . '/declared';
        $undeclared = $module . '/undeclared';
        mkdir(dirname($config), 0777, true);
        file_put_contents($config, '<?php return ' . var_export(['uploadFolders' => [
            $uploadRoot,
            $uploadRoot . '/.',
            $declared,
        ]], true) . ';');
        defined('XOOPS_GROUP_ADMIN') || define('XOOPS_GROUP_ADMIN', '1');
        $oldPost = $_POST;
        $oldGlobals = array_intersect_key($GLOBALS, array_flip(['xoopsUser', 'xoopsSecurity']));
        $GLOBALS['xoopsUser'] = new \XoopsUser(true, [XOOPS_GROUP_ADMIN]);
        $security = $this->createMock(UploadFolderSecurity::class);
        $security->expects($refused ? $this->never() : $this->once())->method('check')->willReturn(false);
        $security->method('getErrors')->willReturn(['Invalid upload folder token.']);
        $GLOBALS['xoopsSecurity'] = $security;
        $mode = PHP_OS_FAMILY === 'Windows' ? '0777' : '0755';
        $_POST = [
            'op' => $operation,
            'path' => [
                'root' => $uploadRoot,
                'root-alias' => $uploadRoot . '/.',
                'declared' => $declared,
                'declared-with-space' => $declared . ' ',
                'undeclared' => $undeclared,
            ][$target],
            'mode' => $wrongMode ? '0700' : $mode,
        ];

        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage($refused ? _NOPERM : 'Invalid upload folder token.');
            (new ConfiguredUploadFolders($module))->handle();
        } finally {
            $_POST = $oldPost;
            unset($GLOBALS['xoopsUser'], $GLOBALS['xoopsSecurity']);
            foreach ($oldGlobals as $key => $value) {
                $GLOBALS[$key] = $value;
            }
            self::assertDirectoryDoesNotExist($declared);
            self::assertDirectoryDoesNotExist($undeclared);
            unlink($config);
            rmdir(dirname($config));
            rmdir($module);
        }
    }
}

interface UploadFolderSecurity
{
    public function check(): bool;

    public function getErrors(): array;
}
