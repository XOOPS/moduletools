<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Common;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Xmf\Module\Helper;
use Xmf\Yaml;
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

    private function helper(?string $configPath = null, int $moduleId = 17): Helper
    {
        $helper = $this->createStub(Helper::class);
        $helper->method('getModule')->willReturn(new class ($moduleId) extends \XoopsModule {
            public function __construct(private readonly int $moduleId)
            {
                parent::__construct('sample');
            }

            public function getVar(string $key, ?string $format = null): ?string
            {
                return $key === 'mid' ? (string) $this->moduleId : parent::getVar($key);
            }
        });
        $helper->method('dirname')->willReturn('sample');
        $helper->method('url')->willReturn('/modules/sample/admin/index.php');
        $helper->method('path')->willReturn($configPath ?? XOOPS_ROOT_PATH . '/modules/sample/testdata/english');
        return $helper;
    }

    public static function dashboardActions(): iterable
    {
        yield 'guest' => [null, 'hide_buttons', 1, null];
        yield 'non-admin' => [0, 'show_buttons', 0, null];
        yield 'admin of another module' => [18, 'hide_buttons', 1, null];
        yield 'module without an ID' => [18, 'hide_buttons', 1, null, 0];
        yield 'module admin hides buttons' => [17, 'hide_buttons', 1, 0];
        yield 'module admin shows buttons' => [17, 'show_buttons', 0, 1];
        yield 'unknown operation' => [null, 'unknown', 1, 1];
    }

    #[DataProvider('dashboardActions')]
    public function testDashboardActionsRequireAnAdministratorOfTheTargetModule(
        ?int $adminOf,
        string $operation,
        int $before,
        ?int $after,
        int $moduleId = 17,
    ): void {
        $config = tempnam(sys_get_temp_dir(), 'mt-admin-');
        self::assertIsString($config);
        $initial = "displaySampleButton: $before\n";
        file_put_contents($config, $initial);
        $GLOBALS['xoopsUser'] = $adminOf === null ? null : new class ($adminOf) extends \XoopsUser {
            public function __construct(private readonly int $adminOf)
            {
                parent::__construct();
            }

            public function isAdmin(int $moduleId = 0): bool
            {
                return $this->adminOf !== 0 && ($moduleId === 0 || $this->adminOf === $moduleId);
            }
        };
        $GLOBALS['xoopsUserIsAdmin'] = true;
        $security = $GLOBALS['xoopsSecurity'] = new class {
            public int $checks = 0;

            public function check(): bool
            {
                return ++$this->checks === 1;
            }
        };
        $_GET = ['op' => $operation];
        $helper = $this->helper($config, $moduleId);

        try {
            if ($after === null) {
                $this->expectException(\RuntimeException::class);
                $this->expectExceptionMessage(_NOPERM);
                SampleDataAdmin::handleDashboardAction($helper);
                return;
            }

            self::assertSame($operation !== 'unknown', SampleDataAdmin::handleDashboardAction($helper));
            self::assertSame($after, Yaml::readWrapped($config)['displaySampleButton']);
        } finally {
            if ($after === null || $operation === 'unknown') {
                self::assertSame($initial, file_get_contents($config));
                self::assertSame(0, $security->checks);
            } else {
                self::assertSame(1, $security->checks);
            }
            unlink($config);
        }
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
        $_SERVER['SCRIPT_NAME'] = '/modules/sample/testdata/maintenance.php';
        $_REQUEST = ['op' => $operation, 'ok' => $confirmed];
        $_POST = $method === 'POST' ? $_REQUEST : [];
        $_GET = $method === 'GET' ? $_REQUEST : [];

        SampleDataAdmin::serve($this->helper());

        self::assertSame(
            [['op' => $operation, 'ok' => 1], '/modules/sample/testdata/maintenance.php'],
            $GLOBALS['moduletoolsTestConfirmation'],
        );
        unset($GLOBALS['moduletoolsTestConfirmation']);
    }
}
