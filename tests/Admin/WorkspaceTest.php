<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Admin;

use PHPUnit\Framework\TestCase;
use Xmf\Module\Helper;
use Xoops\ModuleTools\Admin\ResourceList;
use Xoops\ModuleTools\Admin\Workspace;
use Xoops\ModuleTools\Common\StandardConfig;

final class WorkspaceTest extends TestCase
{
    public function testLinkIsolatesTheCountAndEscapesTheLabel(): void
    {
        $html = \Xoops\ModuleTools\Internal\AdminPresentation::link([
            'label' => '{count} articles <pending>',
            'url' => 'item.php',
            'count' => 2,
        ]);

        self::assertStringContainsString('<span dir="auto"><bdi>2</bdi> articles &lt;pending&gt;</span>', $html);
    }

    public function testPreferencesDefaultToModernWithoutSingleKeyShortcuts(): void
    {
        $module = ['dirname' => 'example'];
        Workspace::register($module, 'admin/tools.php');
        self::assertSame('modern', $module['config'][0]['default']);
        self::assertSame(0, $module['config'][1]['default']);
        self::assertSame('fixed', $module['config'][2]['default']);
        self::assertSame(['fixed', 'popular'], array_values($module['config'][2]['options']));
        $helper = $this->createMock(Helper::class);
        $helper->expects(self::exactly(2))->method('getConfig')->with('admin_dashboard_style')
            ->willReturnOnConsecutiveCalls(null, 'classic');
        self::assertTrue(Workspace::isModern($helper));
        self::assertFalse(Workspace::isModern($helper));
    }

    public function testDeveloperToolsPreferenceDefaultsOff(): void
    {
        $module = [];
        Workspace::registerDeveloperTools($module, 'admin');
        self::assertSame([
            'name' => 'displayDeveloperTools',
            'title' => '_AM_MODULETOOLS_ADMIN_DEVELOPER_TOOLS',
            'description' => '_AM_MODULETOOLS_ADMIN_DEVELOPER_TOOLS_DESC',
            'formtype' => 'yesno',
            'valuetype' => 'int',
            'default' => 0,
            'category' => 'admin',
        ], $module['config'][0]);
        self::assertSame('Developer tools', constant($module['config'][0]['title']));
    }

    public function testUnavailableActionRetainsItsPositionAndEscapedAccessibleName(): void
    {
        $output = ResourceList::render([
                'url' => 'list.php', 'filters' => [], 'size' => '', 'paging' => '', 'summary' => '1 of 1',
                'shortcuts' => true, 'columns' => ['title' => 'Item'],
                'actions' => ['item' => [
                    'view' => ['label' => 'View', 'icon' => 'eye', 'key' => 'v'],
                    'edit' => ['label' => 'Edit', 'icon' => 'pen', 'key' => 'e'],
                ]],
                'rows' => [['title' => 'Fish & Chips', 'url' => 'edit.php?id=1', 'actions' => ['edit' => 'edit.php?id=1']]],
            ]);
        self::assertStringContainsString('View: Fish &amp; Chips (V). Unavailable for this record.', $output);
        self::assertStringContainsString('data-key="v" role="link" aria-disabled="true"', $output);
        self::assertMatchesRegularExpression('/data-key="v".*data-key="e"/s', $output);
    }

    public function testDeveloperToolsRegistrationPreservesTheFirstDeclaration(): void
    {
        $module = [];
        StandardConfig::append($module, 'demo', ['displayDeveloperTools'], ['displayDeveloperTools' => 1]);
        Workspace::registerDeveloperTools($module, 'admin');
        self::assertSame([1], array_column($module['config'], 'default'));

        $module = [];
        Workspace::registerDeveloperTools($module, 'admin');
        StandardConfig::append($module, 'demo', ['displayDeveloperTools'], ['displayDeveloperTools' => 1]);
        self::assertSame([0], array_column($module['config'], 'default'));
    }

    public function testRowActionLabelOverridesTheSharedNameAndEscapesIt(): void
    {
        $output = ResourceList::render([
            'url' => 'list.php', 'filters' => [], 'size' => '', 'paging' => '', 'summary' => '2',
            'shortcuts' => true, 'columns' => ['title' => 'Article'],
            'actions' => ['item' => ['view' => ['label' => 'View', 'icon' => 'eye', 'key' => 'v']]],
            'rows' => [
                ['title' => 'Draft', 'url' => 'draft.php', 'actions' => ['view' => 'draft.php'],
                    'actionLabels' => ['view' => 'Preview <draft>']],
                ['title' => 'Published', 'url' => 'published.php', 'actions' => ['view' => 'published.php']],
            ],
        ]);
        self::assertStringContainsString('aria-label="Preview &lt;draft&gt;: Draft"', $output);
        self::assertStringContainsString('title="Preview &lt;draft&gt;: Draft (V)"', $output);
        self::assertStringContainsString('aria-label="View: Published"', $output);
    }

    public function testBulkSelectionRequiresIntegerRowIds(): void
    {
        $view = [
            'url' => 'list.php', 'filters' => [], 'size' => '', 'paging' => '', 'summary' => '1 of 1',
            'shortcuts' => false, 'columns' => ['title' => 'Item'], 'actions' => [],
            'rows' => [['id' => 37, 'title' => 'Example', 'url' => 'edit.php?id=37', 'actions' => []]],
            'bulk' => ['url' => 'review.php', 'token' => '<input type="hidden">', 'actions' => ['delete' => 'Delete']],
        ];
        $first = ResourceList::render($view);
        $view['bulk']['url'] = 'other.php';
        $view['rows'][0]['id'] = 38;
        $second = ResourceList::render($view);
        self::assertSame(1, preg_match('/<form id="(mt-bulk-\d+)" method="post" action="review.php">/', $first, $firstForm));
        self::assertSame(1, preg_match('/<form id="(mt-bulk-\d+)" method="post" action="other.php">/', $second, $secondForm));
        self::assertNotSame($firstForm[1], $secondForm[1]);
        self::assertStringContainsString('form="' . $firstForm[1] . '" data-select-all', $first);
        self::assertStringContainsString('form="' . $secondForm[1] . '" data-select-all', $second);
        self::assertStringContainsString('name="ids[]" form="' . $firstForm[1] . '" type="checkbox" value="37"', $first);
        self::assertStringContainsString('name="ids[]" form="' . $secondForm[1] . '" type="checkbox" value="38"', $second);

        unset($view['rows'][0]['id']);
        $this->expectException(\InvalidArgumentException::class);
        ResourceList::render($view);
    }

    public function testFilterFormRetainsFixedQueryParameters(): void
    {
        $html = ResourceList::render([
            'url' => 'admin.php?op=list&q=old&state=old&tag%5B%5D=%3Cexample%3E#items',
            'query' => 'new',
            'filters' => ['state' => ['label' => 'State', 'options' => ['open' => 'Open'], 'value' => 'open']],
            'size' => '', 'paging' => '', 'summary' => '', 'shortcuts' => false,
            'columns' => [], 'actions' => [], 'rows' => [],
        ]);
        self::assertStringContainsString('type="hidden" name="op" value="list"', $html);
        self::assertStringContainsString('type="hidden" name="tag[]" value="&lt;example&gt;"', $html);
        self::assertStringNotContainsString('type="hidden" name="q"', $html);
        self::assertStringNotContainsString('type="hidden" name="state"', $html);
    }
}
