<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Admin;

use PHPUnit\Framework\TestCase;
use Xmf\Module\Helper;
use Xoops\ModuleTools\Admin\ModuleWorkspace;
use Xoops\ModuleTools\Admin\ResourceList;
use Xoops\ModuleTools\Admin\Workspace;
use Xoops\ModuleTools\Common\StandardConfig;

final class WorkspaceTest extends TestCase
{
    public function testModuleAboutEscapesMetadataAndOmitsUnavailableRows(): void
    {
        $module = $this->aboutModule([
            'name' => 'Example <module>', 'description' => 'Sample & demo',
            'module_website_url' => 'javascript:alert(1)', 'support_url' => 'example.org/support',
            'module_github_repository' => '',
        ]);
        $html = Workspace::moduleAbout($module);
        self::assertStringContainsString('Example &lt;module&gt;', $html);
        self::assertStringContainsString('Sample &amp; demo', $html);
        self::assertStringContainsString('href="https://example.org/support"', $html);
        self::assertStringContainsString('No change log available.', $html);
        self::assertStringNotContainsString('<dt>Website</dt>', $html);
        self::assertStringNotContainsString('<dt>Status</dt>', $html);
        self::assertStringNotContainsString('<dt>Source code</dt>', $html);
        self::assertStringNotContainsString('<form', $html);

        $published = $this->aboutModule(['module_github_repository' => 'example/project']);
        $html = Workspace::moduleAbout($published, 'team@example.org');
        self::assertStringContainsString('href="https://github.com/example/project"', $html);
        self::assertStringContainsString('name="business" value="team@example.org"', $html);
        self::assertStringContainsString('type="number" name="amount"', $html);
    }

    public function testRepositoryWithANewPlaceKeepsItsLink(): void
    {
        $state = new \ReflectionMethod(\Xoops\ModuleTools\Internal\Presentation\AboutRepository::class, 'state');
        foreach ([200 => 'found', 301 => 'found', 307 => 'found', 404 => 'missing', 403 => 'failed', 0 => 'failed'] as $status => $expected) {
            self::assertSame($expected, $state->invoke(null, $status));
        }
    }

    private function aboutModule(array $info): \XoopsModule
    {
        return new class ($info) extends \XoopsModule {
            public function __construct(private readonly array $info)
            {
                parent::__construct('example');
            }

            public function getInfo($name = null): mixed
            {
                return $name === null ? $this->info : ($this->info[$name] ?? null);
            }

            public function getStatus(): string
            {
                return '';
            }
        };
    }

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

    public function testModuleWorkspaceUsesModuleMetadataAndSavedLook(): void
    {
        $helper = $this->createMock(Helper::class);
        $helper->method('getModule')->willReturn(new class extends \XoopsModule {
            public function getVar(string $key, ?string $format = null): ?string
            {
                return match ($key) {
                    'mid' => '2',
                    'dirname' => 'example',
                    default => null,
                };
            }

            public function isactive($format = ''): bool
            {
                return true;
            }
        });
        $helper->method('getConfig')->willReturnMap([
            ['admin_dashboard_style', 'classic'],
            ['admin_shortcuts', false],
        ]);
        $helper->method('url')->with('admin/workspace-tools.php')->willReturn('/modules/example/admin/workspace-tools.php');

        $workspace = new ModuleWorkspace($helper, new \XoopsUser(true), [
            'home' => ['label' => 'Home', 'url' => 'index.php', 'kind' => 'home', 'icon' => 'house'],
        ]);
        self::assertFalse($workspace->modern());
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

    public function testPostRowActionsPostTheirValuesWithTheListToken(): void
    {
        $view = [
            'url' => 'list.php', 'filters' => [], 'size' => '', 'paging' => '', 'summary' => '2',
            'shortcuts' => true, 'columns' => ['title' => 'Item'],
            'actions' => ['item' => [
                'edit' => ['label' => 'Edit', 'icon' => 'pen'],
                'copy' => ['label' => 'Copy', 'icon' => 'copy', 'key' => 'c', 'post' => true],
            ]],
            'postToken' => '<input type="hidden" name="token" id="token" value="t">',
            'rows' => [
                ['title' => 'First', 'url' => 'edit.php?id=1', 'actions' => ['edit' => 'edit.php?id=1', 'copy' => 'item.php?op=copy&id=1&title=a%26b']],
                ['title' => 'Second', 'url' => 'edit.php?id=2', 'actions' => ['edit' => 'edit.php?id=2']],
            ],
        ];
        $first = ResourceList::render($view);
        self::assertStringContainsString(
            '<form class="mt-post-action" method="post" action="item.php?op=copy&amp;id=1&amp;title=a%26b">'
            . '<input type="hidden" name="token" value="t"><input type="hidden" name="op" value="copy">'
            . '<input type="hidden" name="id" value="1"><input type="hidden" name="title" value="a&amp;b">'
            . '<button type="submit" class="mt-icon-action" aria-label="Copy: First"',
            $first,
        );
        self::assertStringNotContainsString('href="item.php', $first);
        self::assertStringContainsString('aria-label="Copy: Second" title="Copy: Second (C). Unavailable for this record."', $first);

        unset($view['postToken']);
        $this->expectException(\InvalidArgumentException::class);
        ResourceList::render($view);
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

    public function testSortableHeadersKeepFiltersAndPageSizeAndResetOffset(): void
    {
        $html = ResourceList::render([
            'url' => 'items.php?op=list&start=40#items', 'query' => 'A & B',
            'columns' => ['title' => 'Title', 'status' => 'State'],
            'filters' => [
                'state' => ['label' => 'State', 'options' => ['review' => 'In review'], 'value' => 'review'],
                'sort' => ['label' => 'Sort by', 'options' => ['title' => 'Title'], 'value' => 'title'],
            ],
            'sorting' => ['columns' => ['title'], 'column' => 'title', 'order' => 'asc', 'rows' => 20],
            'rows' => [], 'actions' => [], 'size' => '<form class="size"></form>', 'paging' => '',
            'shortcuts' => false, 'summary' => '',
        ]);

        self::assertStringContainsString('aria-sort="ascending"', $html);
        self::assertStringContainsString('fa-arrow-up', $html);
        self::assertStringContainsString(
            'items.php?op=list&amp;start=0&amp;q=A%20%26%20B&amp;state=review&amp;rows=20&amp;sort=title&amp;order=desc#items',
            $html,
        );
        self::assertStringNotContainsString('Sort by', $html);
        self::assertStringContainsString('<th scope="col">State</th>', $html);
        self::assertMatchesRegularExpression('/<div class="mt-toolbar">.*mt-filters.*class="size".*<\/div><\/div>/s', $html);
    }

    public function testStepHeadingSortsWhenDeclared(): void
    {
        $html = ResourceList::render([
            'url' => 'items.php', 'columns' => ['title' => 'Title'], 'filters' => [],
            'steps' => ['approve' => ['label' => 'Approve', 'icon' => 'check'], 'reject' => ['label' => 'Reject', 'icon' => 'xmark']],
            'sorting' => ['columns' => ['approve'], 'column' => 'approve', 'order' => 'asc'],
            'rows' => [], 'actions' => [], 'size' => '', 'paging' => '', 'shortcuts' => false, 'summary' => '',
        ]);

        self::assertStringContainsString('<th scope="col" class="mt-sort-column mt-step" aria-sort="ascending">', $html);
        self::assertStringContainsString('sort=approve&amp;order=desc', $html);
        self::assertStringContainsString('<th scope="col" class="mt-step">Reject</th>', $html);
    }

    public function testStepsStayInDesktopColumnsAndMobileMenuWithDisabledReason(): void
    {
        $html = ResourceList::render([
            'url' => 'items.php', 'columns' => ['title' => 'Title'], 'filters' => [],
            'steps' => ['approve' => ['label' => 'Approve', 'icon' => 'check', 'key' => 'a']],
            'rows' => [['title' => 'Example <item>', 'url' => 'items.php?id=1', 'actions' => [],
                'unavailable' => ['approve' => 'Already approved.']]],
            'actions' => [], 'size' => '', 'paging' => '', 'shortcuts' => true, 'summary' => '',
        ]);

        self::assertMatchesRegularExpression('/<th scope="col" class="mt-step">Approve<\/th>.*<th scope="col" class="mt-row-actions">/s', $html);
        self::assertStringContainsString('class="mt-action-group mt-mobile-steps"', $html);
        self::assertSame(2, substr_count($html, 'Already approved.'));
        self::assertStringContainsString('<span class="mt-step-label" aria-hidden="true">Approve</span>', $html);
        self::assertStringNotContainsString('Example <item>', $html);
        self::assertStringContainsString('title="Example &lt;item&gt;"', $html);
    }
}
