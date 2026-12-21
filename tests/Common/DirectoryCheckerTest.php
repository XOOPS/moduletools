<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Common;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Common\DirectoryChecker;

defined('XOOPS_GROUP_ADMIN') || define('XOOPS_GROUP_ADMIN', '1');

#[CoversClass(DirectoryChecker::class)]
final class DirectoryCheckerTest extends TestCase
{
    public function testMissingDirectoryOffersACreateButton(): void
    {
        $missing = $this->uploadPath() . '/dc-missing';
        @rmdir($missing);

        $html = (string) DirectoryChecker::getDirectoryStatus($missing, 0755, '/admin/index.php');

        self::assertStringContainsString('Not available', $html);
        self::assertStringContainsString("value='mtools_createdir'", $html);
        self::assertStringContainsString('Create it', $html);
        self::assertStringContainsString("value='755'", $html);

        $relative = (string) DirectoryChecker::getDirectoryStatus($missing, 0755, '/admin/index.php', 'uploads/dc-<missing>');
        self::assertStringContainsString('uploads/dc-&lt;missing&gt; (', $relative);
        self::assertStringContainsString("name='path' value='" . htmlspecialchars($missing, ENT_QUOTES) . "'", $relative);
    }

    public function testExistingDirectoryReportsAvailableWithoutACreateButton(): void
    {
        $existing = $this->uploadPath() . '/dc-existing-' . getmypid();
        self::assertTrue(DirectoryChecker::createDirectory($existing, 0755));

        $html = (string) DirectoryChecker::getDirectoryStatus($existing, 0755, '/admin/index.php');

        self::assertStringNotContainsString('mtools_createdir', $html);
        rmdir($existing);
    }

    public function testFormActionAcceptsOnlyLocalPaths(): void
    {
        $missing = $this->uploadPath() . '/dc-missing';
        @rmdir($missing);
        $_SERVER['SCRIPT_NAME'] = '/admin/fallback.php';

        try {
            foreach (['javascript:alert(1)', ' javascript:alert(1)', 'data:text/html,x', 'https://evil.test/', '//evil.test/x', ' //evil.test/x', "\t/admin/x.php", '/admin/x\\y.php', ''] as $bad) {
                $html = (string) DirectoryChecker::getDirectoryStatus($missing, 0755, $bad);
                self::assertStringContainsString("<form action='/admin/fallback.php'", $html, 'rejected: ' . $bad);
            }
            $html = (string) DirectoryChecker::getDirectoryStatus($missing, 0755, '/admin/index.php?op=list');
            self::assertStringContainsString("<form action='/admin/index.php?op=list'", $html);
        } finally {
            unset($_SERVER['SCRIPT_NAME']);
        }
    }

    public function testHandleRequestFailsClosedWithoutASecurityService(): void
    {
        $target = $this->uploadPath() . '/dc-csrf-' . uniqid('', true);
        $_POST  = ['op' => 'mtools_createdir', 'path' => $target, 'mode' => '0755'];
        unset($GLOBALS['xoopsSecurity']);
        $GLOBALS['xoopsUser'] = new \XoopsUser(false, ['2', '1']); // a webmaster

        try {
            DirectoryChecker::handleRequest('/admin/index.php');
            self::fail('handleRequest() must redirect when no security service is available');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('Security token', $e->getMessage());
        } finally {
            $_POST = [];
            unset($GLOBALS['xoopsUser']);
        }

        self::assertDirectoryDoesNotExist($target);
    }

    public function testHandleRequestRefusesANonAdministratorBeforeLookingAtTheToken(): void
    {
        $target = $this->uploadPath() . '/dc-user-' . uniqid('', true);
        $_POST  = ['op' => 'mtools_createdir', 'path' => $target, 'mode' => '0755'];
        unset($GLOBALS['xoopsSecurity']);

        foreach ([null, new \XoopsUser(false)] as $user) {
            $GLOBALS['xoopsUser'] = $user;
            try {
                DirectoryChecker::handleRequest('/admin/index.php');
                self::fail('handleRequest() must redirect a non-administrator');
            } catch (\RuntimeException $e) {
                self::assertStringContainsString('Permission denied', $e->getMessage());
            }
        }
        $_POST = [];
        unset($GLOBALS['xoopsUser']);

        self::assertDirectoryDoesNotExist($target);
    }

    public function testOnlyAWebmasterActsEvenWithAValidToken(): void
    {
        $target = $this->uploadPath() . '/dc-scope-' . uniqid('', true);
        $_POST  = ['op' => 'mtools_createdir', 'path' => $target, 'mode' => '0755'];
        $GLOBALS['xoopsSecurity'] = new class {
            public function check(): bool
            {
                return true;
            }
        };

        try {
            // isAdmin() is true for the CURRENT module's admin; that is not a webmaster. A
            // caller-chosen base does not help: the shared upload root holds other modules' dirs.
            $GLOBALS['xoopsUser'] = new \XoopsUser(true, ['2', '4']);
            foreach ([null, $this->uploadPath()] as $base) {
                try {
                    DirectoryChecker::handleRequest('/admin/index.php', $base);
                    self::fail('a module admin must be refused');
                } catch (\RuntimeException $e) {
                    self::assertStringContainsString('Permission denied', $e->getMessage());
                }
            }
            self::assertDirectoryDoesNotExist($target);

            $GLOBALS['xoopsUser'] = new \XoopsUser(false, ['2', '1']);
            try {
                DirectoryChecker::handleRequest('/admin/index.php');
                self::fail('handleRequest() redirects after acting');
            } catch (\RuntimeException $e) {
                self::assertStringNotContainsString('Permission denied', $e->getMessage());
            }
            self::assertDirectoryExists($target);
        } finally {
            $_POST = [];
            unset($GLOBALS['xoopsUser'], $GLOBALS['xoopsSecurity']);
            @rmdir($target);
        }
    }

    public function testExplicitBaseRejectsTraversalInANonExistentTail(): void
    {
        $base = sys_get_temp_dir() . '/dc-base-' . uniqid('', true);
        mkdir($base);
        $outside = $base . '/new/../../dc-outside-' . uniqid('', true);

        try {
            self::assertFalse(DirectoryChecker::createDirectory($outside, 0755, $base));
            self::assertFalse(DirectoryChecker::setDirectoryPermissions($outside, 0755, $base));
            self::assertDirectoryDoesNotExist($outside);
            self::assertTrue(DirectoryChecker::createDirectory($base . '/new/child', 0755, $base));
        } finally {
            @rmdir($base . '/new/child');
            @rmdir($base . '/new');
            @rmdir($base);
        }
    }

    public function testADeepMissingChainIsRefusedAndAShallowOneIsCreated(): void
    {
        $base = sys_get_temp_dir() . '/dc-deep-' . uniqid('', true);
        mkdir($base);

        try {
            self::assertFalse(DirectoryChecker::createDirectory($base . str_repeat('/d', 33), 0755, $base));
            self::assertDirectoryDoesNotExist($base . '/d');
            self::assertTrue(DirectoryChecker::createDirectory($base . '/a/b/c', 0755, $base));
            self::assertDirectoryExists($base . '/a/b/c');
        } finally {
            @rmdir($base . '/a/b/c');
            @rmdir($base . '/a/b');
            @rmdir($base . '/a');
            @rmdir($base);
        }
    }

    public function testAnInvalidModeIsReportedAfterTheChecks(): void
    {
        $target = $this->uploadPath() . '/dc-mode-' . uniqid('', true);
        $_POST  = ['op' => 'mtools_createdir', 'path' => $target, 'mode' => '1777'];
        $security = new class {
            public bool $checked = false;

            public function check(): bool
            {
                $this->checked = true;
                return true;
            }
        };
        $GLOBALS['xoopsSecurity'] = $security;
        $GLOBALS['xoopsUser'] = new \XoopsUser(false, ['2', '1']);

        try {
            DirectoryChecker::handleRequest('/admin/index.php');
            self::fail('handleRequest() must redirect with the failure');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('The directory cannot be created', $e->getMessage());
            self::assertTrue($security->checked, 'the token is checked before the mode');
            self::assertDirectoryDoesNotExist($target);
        } finally {
            $_POST = [];
            unset($GLOBALS['xoopsUser'], $GLOBALS['xoopsSecurity']);
            @rmdir($target);
        }
    }

    public function testAFailedCreationRemovesTheLevelsItMade(): void
    {
        $base = sys_get_temp_dir() . '/dc-fail-' . uniqid('', true);
        mkdir($base);

        try {
            // "a" is created; the next level's name is too long for any file system.
            self::assertFalse(DirectoryChecker::createDirectory($base . '/a/' . str_repeat('x', 300), 0555, $base));
            self::assertDirectoryDoesNotExist($base . '/a');
        } finally {
            @rmdir($base . '/a');
            @rmdir($base);
        }
    }

    public function testANestedReadOnlyModeIsAppliedToEveryNewLevel(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Windows does not keep POSIX directory modes.');
        }
        $base = sys_get_temp_dir() . '/dc-ro-' . uniqid('', true);
        mkdir($base);

        try {
            self::assertTrue(DirectoryChecker::createDirectory($base . '/a/b', 0555, $base));
            // PHP 8.2 keeps the fileperms() that the path check took of a new level in its stat
            // cache after chmod() (the disk has 0555); a real status page is a new request.
            clearstatcache();
            self::assertSame(0555, fileperms($base . '/a') & 0777);
            self::assertSame(0555, fileperms($base . '/a/b') & 0777);
            // The umask does not narrow a mode that is applied.
            $umask = umask(0077);
            try {
                self::assertTrue(DirectoryChecker::createDirectory($base . '/c', 0775, $base));
            } finally {
                umask($umask);
            }
            self::assertSame(0775, fileperms($base . '/c') & 0777);

            // It has the read-only mode it asks for: no button to set it again.
            $html = (string) DirectoryChecker::getDirectoryStatus($base . '/a', 0555, '/admin/index.php');
            self::assertStringNotContainsString('mtools_setdirperm', $html);
            self::assertStringContainsString('1.png', $html);
            $html = (string) DirectoryChecker::getDirectoryStatus($base . '/a', 0755, '/admin/index.php');
            self::assertStringContainsString('mtools_setdirperm', $html);
            // Mode 0000 is compared as bits, not as the strings "000" and "0".
            self::assertTrue(DirectoryChecker::setDirectoryPermissions($base . '/c', 0000, $base));
            // PHP 8.2 keeps the earlier fileperms() of c in its stat cache after chmod(); a real
            // status page is a new request after the redirect.
            clearstatcache();
            $html = (string) DirectoryChecker::getDirectoryStatus($base . '/c', 0000, '/admin/index.php');
            self::assertStringNotContainsString('mtools_setdirperm', $html);
            self::assertStringContainsString('1.png', $html);
        } finally {
            @chmod($base . '/c', 0700);
            @chmod($base . '/a/b', 0700);
            @chmod($base . '/a', 0700);
            @rmdir($base . '/a/b');
            @rmdir($base . '/a');
            @rmdir($base . '/c');
            @rmdir($base);
        }
    }

    public function testSetDirectoryPermissionsRefusesAFile(): void
    {
        $base = sys_get_temp_dir() . '/dc-file-' . uniqid('', true);
        mkdir($base);
        $file = $base . '/plain.txt';
        file_put_contents($file, 'x');
        chmod($file, 0600);
        clearstatcache(true, $file);
        $permissions = fileperms($file);

        try {
            self::assertFalse(DirectoryChecker::setDirectoryPermissions($file, 0775, $base));
            clearstatcache(true, $file);
            self::assertSame($permissions, fileperms($file));
        } finally {
            unlink($file);
            rmdir($base);
        }
    }

    private function uploadPath(): string
    {
        if (!defined('XOOPS_URL')) {
            define('XOOPS_URL', 'http://localhost');
        }
        if (!defined('XOOPS_ROOT_PATH')) {
            define('XOOPS_ROOT_PATH', sys_get_temp_dir());
        }
        if (!defined('XOOPS_UPLOAD_PATH')) {
            define('XOOPS_UPLOAD_PATH', sys_get_temp_dir());
        }

        return XOOPS_UPLOAD_PATH;
    }
}
