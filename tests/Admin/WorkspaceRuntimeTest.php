<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Admin;

use PHPUnit\Framework\TestCase;

final class WorkspaceRuntimeTest extends TestCase
{
    private string $fixture;

    protected function setUp(): void
    {
        $this->fixture = sys_get_temp_dir() . '/workspace-test-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->fixture . '/data', 0700, true));
        foreach (['demo', 'other', 'inactive'] as $module) {
            self::assertTrue(mkdir($this->fixture . '/modules/' . $module . '/admin', 0700, true));
        }
        $this->declaration('other', '<?php throw new \LogicException("Searched unauthorized module");');
        $this->declaration('inactive', '<?php throw new \LogicException("Searched inactive module");');
        $this->declaration('demo', <<<'PHP'
            <?php
            return [
                'pages' => [
                    'home' => ['label' => 'Demo <home>', 'url' => 'index.php', 'kind' => 'home', 'icon' => 'house'],
                ],
                'search' => static fn (string $query, \XoopsUser $user): array => [
                    ['label' => $user->isAdmin(2) ? $query . ' guide &' : 'Unauthorized', 'url' => 'item.php?id=2'],
                    ['label' => 'Invalid target', 'url' => 'javascript:void(0)'],
                ],
            ];
            PHP);
    }

    protected function tearDown(): void
    {
        $countFolder = $this->fixture . '/data/admin-page-counts';
        array_map(unlink(...), glob($countFolder . '/*.json') ?: []);
        if (is_dir($countFolder)) {
            rmdir($countFolder);
        }
        foreach (['demo', 'other', 'inactive'] as $module) {
            $directory = $this->fixture . '/modules/' . $module;
            unlink($directory . '/admin/workspace.php');
            rmdir($directory . '/admin');
            rmdir($directory);
        }
        rmdir($this->fixture . '/modules');
        rmdir($this->fixture . '/data');
        $language = $this->fixture . '/language/fixture';
        if (is_dir($language)) {
            unlink($language . '/moduletools/admin-workspace.php');
            unlink($language . '/moduletools/common.php');
            unlink($language . '/x.php');
            rmdir($language . '/moduletools');
            rmdir($language);
            rmdir(dirname($language));
        }
        rmdir($this->fixture);
    }

    public function testGuestMemberAndUnrelatedAdminCannotOpenWorkspace(): void
    {
        $result = $this->decode('permissions');
        self::assertSame([true, true, true], $result['refusals']);
        self::assertFalse($result['inactive']);
        self::assertNull($result['siteForm']);
        self::assertSame(['saved' => false, 'message' => 'Permission denied.'], $result['siteApply']);
    }

    public function testRowThumbnailsStayInsideTheSiteOnASubdirectoryInstall(): void
    {
        $accepted = [
            'same-site upload' => 'http://localhost:8181/site/uploads/demo/thumb.jpg',
            'relative upload' => 'uploads/demo/thumb.jpg',
            'root-relative upload' => '/site/uploads/demo/thumb.jpg',
            'escaped filename and query' => '/site/uploads/demo/cover%20photo.jpg?v=1&amp;size=48',
        ];
        $rendered = $this->decode('thumbnails');
        self::assertCount(21, $rendered);
        foreach ($rendered as $name => $html) {
            self::assertStringContainsString('class="mt-row-title" href="edit.php?id=1"', $html, $name);
            if (isset($accepted[$name])) {
                self::assertStringContainsString('<img class="mt-row-thumbnail" src="' . $accepted[$name] . '"', $html, $name);
            } else {
                self::assertStringNotContainsString('<img', $html, $name);
            }
        }
    }

    public function testSiteAppearanceChangesOnlyOnValidPostAndOnlyWithThePreference(): void
    {
        $result = $this->decode('tokens');
        self::assertTrue($result[0]['confirmation']);
        foreach (array_slice($result, 0, 4) as $blocked) {
            self::assertFalse($blocked['changed']);
            self::assertSame(['modern', 'modern', 'modern'], $blocked['looks']);
        }
        self::assertTrue($result[4]['changed']);
        self::assertSame(['classic', 'classic', 'modern'], $result[4]['looks']);
    }

    public function testPaletteSearchSkipsUnauthorizedDeclarationsAndEncodesMarkup(): void
    {
        $output = $this->runFixture('palette');
        self::assertStringNotContainsString('<home>', $output);
        self::assertStringContainsString('\u003Chome\u003E', $output);
        self::assertStringContainsString('\u0026', $output);
        $rows = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['Demo <home>', 'demo guide &'], array_column($rows, 'label'));
        self::assertSame(
            ['http://localhost/modules/demo/admin/index.php', 'http://localhost/modules/demo/admin/item.php?id=2'],
            array_column($rows, 'url'),
        );
    }

    public function testPaletteResolvesCrossModuleLinksFromTheDeclaringAdminDirectory(): void
    {
        $this->declaration('other', <<<'PHP'
            <?php
            return [
                'pages' => [
                    'home' => ['label' => 'Items', 'url' => 'items.php', 'kind' => 'home', 'icon' => 'house'],
                ],
                'search' => static fn (): array => [
                    ['label' => 'Record', 'url' => 'view.php?id=3'],
                    ['label' => 'Root link', 'url' => '/modules/other/'],
                    ['label' => 'Absolute link', 'url' => 'http://localhost/admin.php'],
                ],
            ];
            PHP);
        $rows = array_filter($this->decode('cross-module-palette'), static fn (array $row): bool => $row['detail'] === 'other');
        self::assertSame([
            'http://localhost/modules/other/admin/items.php',
            'http://localhost/modules/other/admin/view.php?id=3',
            '/modules/other/',
            'http://localhost/admin.php',
        ], array_column($rows, 'url'));
    }

    public function testPaletteFindsThePagesOfModulesWithoutADeclaration(): void
    {
        $result = $this->decode('old-modules');
        self::assertSame(
            [
                'http://localhost/modules/other/admin/index.php',
                'http://localhost/modules/other/admin/old.php?op=list',
                'http://localhost/modules/other/admin/../list.php',
            ],
            array_column(array_filter($result['site'], static fn (array $row): bool => $row['detail'] === 'other'), 'url'),
        );
        self::assertNotContains('system', array_column($result['site'], 'detail'));
        self::assertNotContains('inactive', array_column($result['site'], 'detail'));
        self::assertNotContains('other', array_column($result['demo'], 'detail'), 'only modules that this person administers');
    }

    public function testAnExistingPageGetsHeaderAndTabsOnce(): void
    {
        $result = $this->decode('begin');
        self::assertSame(1, substr_count($result['begun'], 'class="mt-admin"'));
        self::assertMatchesRegularExpression('~<a[^>]*href="items.php"[^>]*aria-current="page"|aria-current="page"[^>]*href="items.php"~', $result['begun']);
        self::assertStringContainsString('module-workspace.php?module=demo&amp;asset=style', $result['begun']);
        self::assertStringContainsString('module-workspace.php?module=demo&amp;search=1', $result['begun']);
        self::assertSame(['', ''], [$result['again'], $result['header']]);
        self::assertStringContainsString('</section>', $result['end']);
        self::assertSame('', $result['endAgain']);
        self::assertSame('', $result['classic']);
        self::assertSame(1, substr_count($result['own'], 'class="mt-admin"'));
        self::assertSame(1, substr_count($result['own'], '[footer]'));
        self::assertStringContainsString('class="mt-admin"', $result['unknown']);
    }

    public function testCountsStoreOnlyDeclaredPageIdentifiersAndIntegers(): void
    {
        $result = $this->decode('counts');
        self::assertSame(['articles' => 2, 'home' => 1], $result['counts']);
        self::assertTrue($result['moved'], 'files of earlier versions move into the folder');
        self::assertMatchesRegularExpression('/index\.php.*items\.php/s', $result['fixed']);
        self::assertMatchesRegularExpression('/items\.php.*index\.php/s', $result['popular']);
    }

    public function testActivityPrioritizesActionsThenSortsNewestFirst(): void
    {
        $output = $this->runFixture('activity');
        self::assertMatchesRegularExpression('/Submitted oldest.*Newer published.*Older published/s', $output);
        self::assertSame(1, substr_count($output, 'Needs review'));
        self::assertStringContainsString('article=5&amp;operation=approve', $output);
        self::assertStringContainsString('Fixture &lt;author&gt;', $output);
        self::assertStringContainsString('Site short date</time>', $output);
    }

    public function testSiteCatalogsWinAndKeepParityWithEnglish(): void
    {
        $english = $this->decode('catalog-english');
        self::assertNotEmpty($english['catalog']);
        self::assertSame('Classic', $english['classic']);
        self::assertSame('All', $english['common']);
        self::assertStringContainsString('No matching records.', $english['list']);

        $directory = $this->fixture . '/language/fixture/moduletools';
        self::assertTrue(mkdir($directory, 0700, true));
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/language/english/admin-workspace.php');
        $pack = preg_replace("/^(    '[A-Z_]+' => ')/m", '$1Pack ', $source);
        self::assertNotFalse(file_put_contents($directory . '/admin-workspace.php', $pack));
        self::assertNotFalse(file_put_contents($directory . '/common.php', <<<'PHP'
            <?php
            \defined('_CO_MTOOLS_ALL') || \define('_CO_MTOOLS_ALL', 'Pack all');
            PHP));
        self::assertNotFalse(file_put_contents(dirname($directory) . '/x.php', '<?php throw new LogicException("Traversal");'));

        $site = $this->decode('catalog-site');
        self::assertSame(array_keys($english['catalog']), array_keys($site['catalog']));
        foreach ($english['catalog'] as $name => $label) {
            self::assertNotSame('', $label);
            self::assertSame('Pack ' . $label, $site['catalog'][$name]);
        }
        self::assertFalse($site['traversal']);
        self::assertSame('Pack all', $site['common']);
        self::assertSame('Other', $site['commonFallback']);
        self::assertSame('Demo all', $site['moduleCommon']);
        self::assertSame('Pack Classic', $site['classic']);
        self::assertSame('Demo look', $site['title']);
        self::assertStringContainsString('Demo search', $site['html']);
        self::assertStringContainsString('Demo search', $site['list']);
        self::assertStringContainsString('Pack No matching records.', $site['list']);
        self::assertStringContainsString('data-shortcut-help', $site['html']);
        self::assertMatchesRegularExpression('/data-messages="([^"]+)"/', $site['html']);
        preg_match('/data-messages="([^"]+)"/', $site['html'], $matches);
        $messages = json_decode(html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('Pack Searching…', $messages['searching']);
    }

    public function testDashboardCanOmitActivity(): void
    {
        $html = $this->runFixture('no-activity-section');
        self::assertStringNotContainsString('mt-activity', $html);
        self::assertStringContainsString('mt-home', $html);
    }

    public function testDashboardShowsHealthOnlyWhenThereIsSomethingToReport(): void
    {
        $html = $this->decode('health');
        self::assertStringNotContainsString('<aside', $html['nothing']);
        self::assertSame($html['nothing'], $html['spaces']);
        self::assertMatchesRegularExpression('~<aside class="mt-main"><section class="mt-panel"><h2 dir="auto">[^<]+</h2><p>~', $html['line']);
        self::assertStringContainsString('<p>Folder is ready</p></section></aside></div>', $html['line']);
        foreach ($html as $page) {
            self::assertSame(substr_count($page, '<div'), substr_count($page, '</div>'));
        }
    }

    public function testStyleAssetScopesBootstrapAndVersionsItsResponse(): void
    {
        $result = $this->decode('asset');
        $asset = $result['asset'];
        self::assertSame('text/css', $asset['type']);
        self::assertStringStartsWith('@scope (.mt-admin) {:scope,[data-bs-theme=light]', $asset['body']);
        self::assertStringContainsString('@keyframes spin{to{transform:rotate(1turn)}}', $asset['body']);
        self::assertMatchesRegularExpression('/^"[0-9a-f]{64}"$/', $asset['etag']);
        self::assertNotSame($asset['etag'], $result['updatedEtag']);
        self::assertStringContainsString('.mt-classic', $result['classic']['body']);
        self::assertStringNotContainsString('bootstrap', $result['classic']['body']);
    }

    public function testCompactHeaderKeepsAccessibleHeadingActionsAndHelpOverview(): void
    {
        $html = $this->runFixture('compact-open');
        self::assertStringContainsString('<h1 class="mt-visually-hidden" dir="auto">Articles &lt;all&gt;</h1>', $html);
        self::assertStringNotContainsString('Breadcrumb', $html);
        self::assertMatchesRegularExpression('/<header class="mt-topbar">.*data-palette-open.*<\/header>.*mt-tabs.*<\/nav><div class="mt-actions mt-page-actions">.*Add article/s', $html);
        self::assertSame(1, substr_count($html, 'Add article'));
        self::assertStringContainsString('aria-current="page"', $html);
        self::assertStringContainsString('help.php?mid=2&amp;page=help', $html);
    }

    public function testSortUsesDeclaredFieldsAndStableIdOrder(): void
    {
        $result = $this->decode('sorting');
        self::assertSame(['columns' => ['title', 'category'], 'column' => 'category', 'order' => 'desc'], $result['active']);
        self::assertSame(['sort' => 'c.name DESC, id', 'order' => 'DESC'], $result['criteria']);
        self::assertSame('title', $result['default']['column']);
        self::assertSame(['sort' => 'title ASC, id', 'order' => 'ASC'], $result['fallback']);
        self::assertSame(['sort' => 'id', 'order' => 'DESC'], $result['id']);
    }

    public function testRecordsOrderPagesByTheShownName(): void
    {
        self::assertSame(
            ['first' => [3, 2], 'second' => [4, 1], 'desc' => [1, 4, 2, 3], 'past' => []],
            $this->decode('records'),
        );
    }

    private function declaration(string $module, string $source): void
    {
        self::assertNotFalse(file_put_contents($this->fixture . '/modules/' . $module . '/admin/workspace.php', $source));
    }

    /** @return array<array-key, mixed> */
    private function decode(string $name): array
    {
        return json_decode($this->runFixture($name), true, flags: JSON_THROW_ON_ERROR);
    }

    private function runFixture(string $name): string
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__) . '/fixtures/admin-workspace.php', $this->fixture, $name],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        self::assertIsResource($process);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $err);
        return $out;
    }
}
