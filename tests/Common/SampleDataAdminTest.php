<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Common;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Xmf\Module\Helper;
use Xoops\ModuleTools\Common\SampleDataAdmin;

#[CoversClass(SampleDataAdmin::class)]
final class SampleDataAdminTest extends TestCase
{
    private const GLOBALS = ['xoopsUser', 'xoopsUserIsAdmin', 'xoopsSecurity', 'moduletoolsTestConfirmation'];

    private array $savedGlobals;
    private array $savedRequest;

    protected function setUp(): void
    {
        $this->savedRequest = [$_GET, $_POST, $_REQUEST, $_SERVER];
        $this->savedGlobals = array_intersect_key($GLOBALS, array_fill_keys(self::GLOBALS, true));
        if (!defined('_NOPERM')) {
            define('_NOPERM', 'Permission denied.');
        }
    }

    protected function tearDown(): void
    {
        [$_GET, $_POST, $_REQUEST, $_SERVER] = $this->savedRequest;
        foreach (self::GLOBALS as $key) {
            unset($GLOBALS[$key]);
            if (array_key_exists($key, $this->savedGlobals)) {
                $GLOBALS[$key] = $this->savedGlobals[$key];
            }
        }
    }

    private function helper(): Helper
    {
        $helper = $this->createStub(Helper::class);
        $helper->method('getModule')->willReturn(new \XoopsModule('sample'));
        $helper->method('dirname')->willReturn('sample');
        $helper->method('url')->willReturn('/modules/sample/admin/index.php');
        $helper->method('path')->willReturn(XOOPS_ROOT_PATH . '/modules/sample/testdata/english');
        return $helper;
    }

    public function testCustomActionsCanUseSharedLabelsAndWebmasterChecks(): void
    {
        defined('XOOPS_GROUP_ADMIN') || define('XOOPS_GROUP_ADMIN', '1');
        $GLOBALS['xoopsUser'] = new \XoopsUser(true, ['2']);
        self::assertFalse(SampleDataAdmin::isWebmaster());
        $GLOBALS['xoopsUser'] = new \XoopsUser(false, [(string) XOOPS_GROUP_ADMIN]);
        self::assertTrue(SampleDataAdmin::isWebmaster());
        self::assertNotSame('', SampleDataAdmin::label('DATASET_EXPORT'));
        self::assertSame('Custom fallback', SampleDataAdmin::label('UNDEFINED_SAMPLE_LABEL', 'Custom fallback'));
        self::assertSame('entries uses MyISAM', SampleDataAdmin::engineList(['entries' => 'MyISAM']));
    }

    public function testNonAdministratorIsRefusedBeforeTokenCheck(): void
    {
        $GLOBALS['xoopsUser'] = new \XoopsUser(false);
        $GLOBALS['xoopsUserIsAdmin'] = true;
        $GLOBALS['xoopsSecurity'] = new class {
            public function check(): never
            {
                throw new \LogicException('Non-administrator reached the token check.');
            }
        };
        $_GET = $_REQUEST = ['op' => 'save'];
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(_NOPERM);
        SampleDataAdmin::serve($this->helper());
    }

    public static function operations(): iterable
    {
        yield ['load'];
        yield ['clear'];
        yield ['save'];
    }

    #[DataProvider('operations')]
    public function testWriteRequiresToken(string $operation): void
    {
        $GLOBALS['xoopsUser'] = new \XoopsUser(true);
        $GLOBALS['xoopsUserIsAdmin'] = true;
        $GLOBALS['xoopsSecurity'] = new class {
            public function check(): bool
            {
                return false;
            }

            public function getErrors(): array
            {
                return ['Invalid sample data token.'];
            }
        };
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = $_REQUEST = ['op' => $operation, 'ok' => 1];
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Invalid sample data token.');
        SampleDataAdmin::serve($this->helper());
    }

    public static function unconfirmedRequests(): iterable
    {
        yield ['load', 'GET', 1];
        yield ['load', 'POST', 0];
        yield ['clear', 'GET', 1];
        yield ['clear', 'POST', 0];
    }

    #[DataProvider('unconfirmedRequests')]
    public function testLoadAndClearRenderConfirmation(string $operation, string $method, int $confirmed): void
    {
        $GLOBALS['xoopsUser'] = new \XoopsUser(true);
        $GLOBALS['xoopsUserIsAdmin'] = true;
        $GLOBALS['xoopsSecurity'] = new class {
            public function check(): never
            {
                throw new \LogicException('Write attempted before POST confirmation.');
            }
        };
        $_SERVER['REQUEST_METHOD'] = $method;
        $_REQUEST = ['op' => $operation, 'ok' => $confirmed];
        $_POST = $method === 'POST' ? $_REQUEST : [];
        $_GET = $method === 'GET' ? $_REQUEST : [];

        SampleDataAdmin::serve($this->helper());

        self::assertSame([['op' => $operation, 'ok' => 1], 'index.php'], $GLOBALS['moduletoolsTestConfirmation']);
        unset($GLOBALS['moduletoolsTestConfirmation']);
    }
}
