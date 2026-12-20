<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Common;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Common\AdminPagination;

#[CoversClass(AdminPagination::class)]
final class AdminPaginationTest extends TestCase
{
    public function testOutOfRangeOffsetsUseTheLastPageAndNegativeOffsetsUseTheFirst(): void
    {
        $last = AdminPagination::state(23, 10, 200);
        self::assertSame(3, $last->currentPage());
        self::assertSame(20, $last->offset());
        self::assertSame(0, AdminPagination::state(23, 10, -1)->offset());
    }

    public function testSizeFormPreservesAndEscapesExistingFilters(): void
    {
        if (!defined('_SUBMIT')) {
            define('_SUBMIT', 'Save & continue');
        }
        $html = AdminPagination::control('plugin.php', ['title' => 'A & "B"', 'ids' => [3, 4]], 15, 15);
        self::assertStringContainsString('name="title" value="A &amp; &quot;B&quot;"', $html);
        self::assertStringContainsString('name="ids[0]" value="3"', $html);
        self::assertStringContainsString('<option value="15" selected>15</option>', $html);
        self::assertStringContainsString('<select name="rows">', $html);
        self::assertStringContainsString('>Save &amp; continue</button>', $html);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSizeFormFallsBackWithoutTheCoreSubmitConstant(): void
    {
        self::assertFalse(defined('_SUBMIT'));
        self::assertStringContainsString(
            '<button type="submit">Submit</button>',
            AdminPagination::control('plugin.php', [], 10, 10),
        );
    }

    public function testSizeFormPreservesActionParametersAndLetsExplicitFiltersOverrideThem(): void
    {
        $html = AdminPagination::control(
            'admin.php?op=list&sort=rank&label=two+words#results',
            ['sort' => 'title'],
            10,
            20,
        );

        self::assertStringContainsString('action="admin.php#results"', $html);
        self::assertStringContainsString('name="op" value="list"', $html);
        self::assertStringContainsString('name="label" value="two words"', $html);
        self::assertStringContainsString('name="sort" value="title"', $html);
        self::assertStringNotContainsString('value="rank"', $html);
    }

    public function testSizeFormRoundTripsSpacesAndLiteralPlusSignsInExplicitFilters(): void
    {
        $html = AdminPagination::control('admin.php', ['term' => 'two words + more'], 10, 20);

        self::assertStringContainsString('name="term" value="two words + more"', $html);
    }

    public function testLinksPreserveFiltersAndUseTheNamedOffset(): void
    {
        $previous = $GLOBALS['xoopsTpl'] ?? null;
        $GLOBALS['xoopsTpl'] = new \stdClass();
        try {
            $state = AdminPagination::state(25, 10, 10);
            $markup = AdminPagination::links($state, 'plugin.php', ['q' => 'A&B', 'pending' => 10], 'pending');
            self::assertStringContainsString('href="plugin.php?q=A%26B&amp;pending=20"', $markup);
            self::assertStringContainsString('href="plugin.php?q=A%26B&amp;pending=10">2</a>', $markup);
        } finally {
            if ($previous === null) {
                unset($GLOBALS['xoopsTpl']);
            } else {
                $GLOBALS['xoopsTpl'] = $previous;
            }
        }
    }

    public function testLinksMergeActionQueryReplaceOffsetAndKeepTheFragmentLast(): void
    {
        $previous = $GLOBALS['xoopsTpl'] ?? null;
        $GLOBALS['xoopsTpl'] = new \stdClass();
        try {
            $markup = AdminPagination::links(
                AdminPagination::state(25, 10, 10),
                'admin.php?op=list&start=99&sort=rank#results',
                ['sort' => 'title', 'start' => 90, 'q' => 'A & B'],
            );
            self::assertStringContainsString('href="admin.php?op=list&amp;sort=title&amp;q=A%20%26%20B&amp;start=20#results"', $markup);
            self::assertStringNotContainsString('start=99', $markup);
            self::assertStringNotContainsString('start=90', $markup);
        } finally {
            if ($previous === null) {
                unset($GLOBALS['xoopsTpl']);
            } else {
                $GLOBALS['xoopsTpl'] = $previous;
            }
        }
    }

    public function testListHelpersHandleMissingAdminRuntime(): void
    {
        $user = $GLOBALS['xoopsUser'] ?? null;
        $template = $GLOBALS['xoopsTpl'] ?? null;
        unset($GLOBALS['xoopsUser'], $GLOBALS['xoopsTpl']);
        try {
            self::assertSame(20, AdminPagination::limit('entries', 20));
            self::assertSame('', AdminPagination::links(AdminPagination::state(50, 20, 0), 'index.php'));
        } finally {
            if ($user !== null) {
                $GLOBALS['xoopsUser'] = $user;
            }
            if ($template !== null) {
                $GLOBALS['xoopsTpl'] = $template;
            }
        }
    }
}
