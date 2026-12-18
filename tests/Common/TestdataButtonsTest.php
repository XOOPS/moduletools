<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Common;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Common\TestdataButtons;

#[CoversClass(TestdataButtons::class)]
final class TestdataButtonsTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['xoopsSecurity']);
    }

    #[Test]
    public function buttonLinksCarryTheTokenWithARawAmpersand(): void
    {
        // ModuleAdmin::renderButton() HTML-escapes the link itself: an '&amp;' here reaches the
        // browser as '&amp;amp;' and the request as an "amp;XOOPS_TOKEN_REQUEST" parameter.
        $GLOBALS['xoopsSecurity'] = new class {
            public function createToken(): string
            {
                return 'tok';
            }
        };
        $admin = new class {
            /** @var list<string> */
            public array $links = [];

            public function addItemButton(string $title, string $link, string $icon = 'add'): bool
            {
                $this->links[] = $link;

                return true;
            }
        };
        $helper = $this->createStub(\Xmf\Module\Helper::class);
        $helper->method('dirname')->willReturn('mymodule');

        $helper->method('getModule')->willReturn(new class extends \XoopsModule {
            public function getInfo(string $key): bool
            {
                return 'testdata_sets' === $key;
            }
        });
        $helper->method('url')->willReturnArgument(0);
        $helper->method('path')->willReturn('/missing/testdata-map.yml');

        ob_start();
        try {
            TestdataButtons::loadButtonConfig($admin, $helper, 0); // 0: buttons hidden, only the "Show" toggle
            self::assertSame(['?op=show_buttons&XOOPS_TOKEN_REQUEST=tok'], $admin->links);
            $admin->links = [];
            TestdataButtons::loadButtonConfig($admin, $helper, 1);
        } finally {
            $output = ob_get_clean();
        }

        self::assertSame('', $output);
        self::assertSame('testdata/index.php?op=datasets&view=selector', $admin->links[0]);
    }
}
