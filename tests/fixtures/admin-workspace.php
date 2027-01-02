<?php

declare(strict_types=1);

use Xmf\Module\Helper;
use Xoops\ModuleTools\Admin\ModuleWorkspace;
use Xoops\ModuleTools\Admin\ResourceList;
use Xoops\ModuleTools\Admin\Workspace;
use Xoops\ModuleTools\Internal\PackageLanguage;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

define('XOOPS_ROOT_PATH', $argv[1]);
define('XOOPS_VAR_PATH', $argv[1]);
define('XOOPS_URL', $argv[2] === 'thumbnails' ? 'http://localhost:8181/site' : 'http://localhost');
define('_NOPERM', 'Permission denied.');

final class XoopsModule
{
    public function __construct(public int $id, public string $dirname, private bool $enabled = true)
    {
    }

    public function getVar(string $name, string $format = 's'): int|string
    {
        return match ($name) {
            'mid' => $this->id,
            'dirname', 'name' => $this->dirname,
        };
    }

    public function isactive(): bool
    {
        return $this->enabled;
    }

    public function getInfo(string $name): string|false
    {
        return $name === 'admin_workspace' && !in_array($this->dirname, $GLOBALS['oldModules'] ?? [], true) ? 'admin/tools.php' : false;
    }

    /** @return list<array<string, string>> */
    public function getAdminMenu(): array
    {
        return [['title' => 'Old items', 'link' => 'admin/old.php?op=list'], ['title' => 'Site', 'link' => 'list.php']];
    }
}

final class XoopsUser
{
    /** @param list<int> $modules */
    public function __construct(private array $modules)
    {
    }

    public function isAdmin(int $id): bool
    {
        return in_array($id, $this->modules, true);
    }
}

final class XoopsSecurity
{
    public function check(bool $consume, string $token): bool
    {
        return $consume && $token === 'fixture-token';
    }

    public function getTokenHTML(): string
    {
        return '<input name="XOOPS_TOKEN_REQUEST" value="fixture-token">';
    }
}

class CriteriaElement
{
    public string $sort = '';
    public string $order = '';
    private int $limit = 0;
    private int $start = 0;

    public function setLimit(int $limit): void
    {
        $this->limit = $limit;
    }

    public function getLimit(): int
    {
        return $this->limit;
    }

    public function setStart(int $start): void
    {
        $this->start = $start;
    }

    public function getStart(): int
    {
        return $this->start;
    }

    public function setSort(string $sort): void
    {
        $this->sort = $sort;
    }

    public function setOrder(string $order): void
    {
        $this->order = $order;
    }
}

final class Criteria
{
    /** @param string|list<int> $value */
    public function __construct(public string $name, public string|array $value, public string $operator = '=')
    {
    }
}

final class FixturePreference
{
    public string $value = 'modern';

    public function __construct(private int $module, public string $name = 'admin_dashboard_style')
    {
    }

    public function getVar(string $name): int
    {
        if ($name !== 'conf_modid') {
            throw new LogicException('Unexpected preference property');
        }
        return $this->module;
    }

    public function setConfValueForInput(string $value): void
    {
        $this->value = $value;
    }
}

class XoopsModuleHandler
{
}

class XoopsConfigHandler
{
}

function xoops_getHandler(string $type): object
{
    return match ($type) {
        'module' => new class extends XoopsModuleHandler {
            public function getObjects(?Criteria $criteria = null, bool $keyed = false): array
            {
                return $keyed ? $GLOBALS['fixtureModules'] : array_values($GLOBALS['fixtureModules']);
            }

            public function getByDirname(string $dirname): ?XoopsModule
            {
                return $dirname === 'system' ? $GLOBALS['fixtureModules'][1] : null;
            }
        },
        'config' => new class extends XoopsConfigHandler {
            public function getConfigs(Criteria $criteria): array
            {
                return array_filter($GLOBALS['fixturePreferences'], static fn (FixturePreference $preference): bool =>
                    $criteria->name === 'conf_name' && $preference->name === $criteria->value);
            }

            public function insertConfig(FixturePreference $preference): bool
            {
                return $preference->value === 'classic';
            }
        },
    };
}

function xoops_getModuleOption(string $name, string $dirname): string|false
{
    return $name === 'admin_tab_order' && $dirname === 'demo' ? ($GLOBALS['tabOrder'] ?? false) : false;
}

$pages = [
    'home' => ['label' => 'Module home', 'url' => 'index.php', 'kind' => 'home', 'icon' => 'house'],
    'articles' => ['label' => 'Articles', 'url' => 'items.php', 'kind' => 'list', 'icon' => 'list'],
];
$fixtureModules = [
    new XoopsModule(0, 'uninstalled'),
    new XoopsModule(1, 'system'),
    new XoopsModule(2, 'demo'),
    new XoopsModule(3, 'other'),
    new XoopsModule(4, 'inactive', false),
];
$fixturePreferences = [new FixturePreference(2), new FixturePreference(3), new FixturePreference(1, 'outside_look')];
$demoAdmin = new XoopsUser([2]);
$systemAdmin = new XoopsUser([1, 2, 3]);
$workspace = new Workspace($fixtureModules[2], $demoAdmin, $pages, 'tools.php');
$siteWorkspace = new Workspace($fixtureModules[2], $systemAdmin, $pages, 'tools.php');
$security = new XoopsSecurity();
$test = $argv[2];

if ($test === 'thumbnails') {
    $images = [
        'same-site upload' => XOOPS_URL . '/uploads/demo/thumb.jpg',
        'relative upload' => 'uploads/demo/thumb.jpg',
        'root-relative upload' => '/site/uploads/demo/thumb.jpg',
        'escaped filename and query' => '/site/uploads/demo/cover%20photo.jpg?v=1&size=48',
        'empty' => '',
        'offsite' => 'https://example.invalid/track.png',
        'script scheme' => 'javascript:void(0)',
        'data scheme' => 'data:image/svg+xml,<svg/>',
        'encoded slash' => 'uploads/demo/%2f..%2foutside.png',
        'relative traversal' => '../../../outside/file.png',
        'root-relative outside' => '/other-app/x.png',
        'same origin outside' => 'http://localhost:8181/other-app/x.png',
        'sibling site' => '/site-other/x.png',
        'different port' => 'http://localhost:8182/site/uploads/demo/thumb.jpg',
        'protocol-relative' => '//example.invalid/x.png',
        'encoded dot segment' => XOOPS_URL . '/uploads/%2e%2e/thumb.jpg',
        'encoded backslash' => 'uploads/demo/%5c../x.png',
        'nested encoding' => '/site/uploads/%252e%252e/thumb.jpg',
        'control' => "uploads/demo/a\nb.png",
        'encoded control' => 'uploads/demo/a%0ab.png',
        'missing' => null,
    ];
    $rendered = [];
    foreach ($images as $name => $thumbnail) {
        $row = ['title' => 'Fixture row', 'url' => 'edit.php?id=1', 'actions' => []];
        if ($thumbnail !== null) {
            $row['thumbnail'] = $thumbnail;
        }
        $rendered[$name] = ResourceList::render([
            'url' => 'list.php', 'filters' => [], 'size' => '', 'paging' => '', 'summary' => '',
            'shortcuts' => false, 'columns' => ['title' => 'Title'], 'actions' => [], 'rows' => [$row],
        ]);
    }
    echo json_encode($rendered, JSON_THROW_ON_ERROR);
    exit;
}

if ($test === 'permissions') {
    $refusals = [];
    foreach ([null, new XoopsUser([]), new XoopsUser([3])] as $user) {
        try {
            new Workspace($fixtureModules[2], $user, $pages, 'tools.php');
            $refusals[] = false;
        } catch (DomainException) {
            $refusals[] = true;
        }
    }
    echo json_encode([
        'refusals' => $refusals,
        'inactive' => Workspace::canAdminister($fixtureModules[4], new XoopsUser([4])),
        'siteForm' => $workspace->siteLookForm($security),
        'siteApply' => $workspace->applySiteLook($security),
    ], JSON_THROW_ON_ERROR);
    return;
}

if ($test === 'tokens') {
    $values = [];
    $_GET['XOOPS_TOKEN_REQUEST'] = 'fixture-token';
    foreach ([
        ['GET', 'fixture-token', 'classic'],
        ['POST', '', 'classic'],
        ['POST', 'wrong', 'classic'],
        ['POST', 'fixture-token', 'invalid'],
        ['POST', 'fixture-token', 'classic'],
    ] as [$method, $token, $look]) {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_POST = ['XOOPS_TOKEN_REQUEST' => $token, 'look' => $look];
        $form = $siteWorkspace->siteLookForm($security);
        $response = $siteWorkspace->applySiteLook($security);
        $values[] = [
            'confirmation' => $form !== null,
            'changed' => $response['saved'],
            'looks' => array_map(static fn (FixturePreference $preference): string => $preference->value, $fixturePreferences),
        ];
    }
    echo json_encode($values, JSON_THROW_ON_ERROR);
    return;
}

if ($test === 'palette') {
    echo $workspace->search('demo');
    return;
}

if ($test === 'cross-module-palette') {
    echo $siteWorkspace->search('other');
    return;
}

if ($test === 'old-modules') {
    function xoops_loadLanguage(string $name, string $domain = ''): bool
    {
        return true;
    }
    // No declaration: the tabs are in the menu of the module. "System" has pages of its own.
    $oldModules = ['other', 'inactive', 'system'];
    echo json_encode(['site' => json_decode($siteWorkspace->search('o'), true), 'demo' => json_decode($workspace->search('old'), true)], JSON_THROW_ON_ERROR);
    return;
}

if ($test === 'begin') {
    function xoops_cp_header(): void
    {
        echo '[header]';
        // as the core does it for a module that has not started the administration itself
        if (($GLOBALS['moduleWorkspace'] ?? null) === null) {
            echo 'class="mt-admin"';
        }
    }
    function xoops_cp_footer(): void
    {
        echo '[footer]';
    }
    $start = static function (string $look) use ($fixtureModules, $demoAdmin, $pages): ModuleWorkspace {
        $helper = new class ($fixtureModules[2], $look) extends Helper {
            public function __construct(private readonly XoopsModule $shown, private readonly string $look)
            {
            }

            public function getModule(): XoopsModule
            {
                return $this->shown;
            }

            public function getConfig($name = null, $default = null): string
            {
                return $name === 'admin_dashboard_style' ? $this->look : '';
            }
        };

        return new ModuleWorkspace($helper, $demoAdmin, $pages, XOOPS_URL . '/module-workspace.php?module=demo');
    };
    $run = static function (Closure $call): string {
        ob_start();
        $call();

        return (string) ob_get_clean();
    };
    $modern = $start('modern');
    $classic = $start('classic');
    $own = $start('modern');
    $begun = $modern->begin('articles');
    echo json_encode([
        'begun' => $begun,
        'again' => $modern->begin('home'),
        'header' => $run(static fn () => $modern->header()),
        'end' => $run(static fn () => $modern->end()),
        'endAgain' => $run(static fn () => $modern->end()),
        'classic' => $classic->begin('home') . $run(static fn () => $classic->end()),
        'own' => $run(static function () use ($own): void {
            $own->header();
            echo $own->begin('home');
            $own->footer();
            $own->end();
        }),
        'unknown' => $start('modern')->begin('no such tab'),
    ], JSON_THROW_ON_ERROR);
    return;
}

if ($test === 'counts') {
    // a file of version 1.13.0
    file_put_contents(XOOPS_VAR_PATH . '/data/admin-page-counts-other.json', '{"home":7}');
    $file = XOOPS_VAR_PATH . '/data/admin-page-counts/demo.json';
    $workspace->open('unknown', 'Workspace');
    $moved = !is_file(XOOPS_VAR_PATH . '/data/admin-page-counts-other.json')
        && file_get_contents(XOOPS_VAR_PATH . '/data/admin-page-counts/other.json') === '{"home":7}';
    file_put_contents($file, '{"home":"invalid", "articles":1, "user":"discard"}');
    $workspace->open('articles', 'Articles');
    $fixed = $workspace->open('home', 'Home');
    $tabOrder = 'popular';
    $popular = $workspace->open('unknown', 'Workspace');
    preg_match('/<nav class="mt-tabs".*?<\/nav>/s', $fixed, $fixedTabs);
    preg_match('/<nav class="mt-tabs".*?<\/nav>/s', $popular, $popularTabs);
    echo json_encode([
        'counts' => json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR),
        'moved' => $moved,
        'fixed' => $fixedTabs[0],
        'popular' => $popularTabs[0],
    ], JSON_THROW_ON_ERROR);
}

if ($test === 'no-activity-section') {
    echo $workspace->home([], [], null, '');
    return;
}

if ($test === 'health') {
    echo json_encode([
        'nothing' => $workspace->home([], [], null, ''),
        'spaces' => $workspace->home([], [], null, " \n"),
        'line' => $workspace->home([], [], null, '<p>Folder is ready</p>'),
    ], JSON_THROW_ON_ERROR);
    return;
}

if ($test === 'activity') {
    $row = ['label' => 'Older published', 'url' => 'items.php', 'status' => 'Published', 'tone' => 'success',
        'author' => 'Fixture <author>', 'timestamp' => 10, 'date' => 'Site short date'];
    $recent = ['label' => 'Newer published', 'timestamp' => 20] + $row;
    $review = ['label' => 'Submitted oldest', 'status' => 'Submitted', 'tone' => 'warning', 'timestamp' => 5,
        'action' => ['label' => 'Approve', 'url' => 'tools.php?article=5&operation=approve']] + $row;
    echo $workspace->home([], [], [$row, $recent, $review], '');
    return;
}

if ($test === 'catalog-english' || $test === 'catalog-site') {
    $language = 'fixture';
    $GLOBALS['xoopsConfig']['language'] = $language;
    $traversal = PackageLanguage::load('../x', $language);
    define('_AM_DEMO_MODULETOOLS_ADMIN_SEARCH', 'Demo search');
    define('_MI_DEMO_MODULETOOLS_ADMIN_LOOK', 'Demo look');
    define('_CO_DEMO_ALL', 'Demo all');
    $module = ['dirname' => 'demo'];
    Workspace::register($module, 'admin/tools.php');
    $localized = new Workspace($fixtureModules[2], $demoAdmin, $pages, 'tools.php', true);
    $html = $localized->open('home', 'Workspace') . $localized->home([], [], [], '') . $localized->close();
    echo json_encode([
        'catalog' => array_filter(get_defined_constants(), static fn (string $name): bool =>
            str_starts_with($name, '_AM_MODULETOOLS_ADMIN_'), ARRAY_FILTER_USE_KEY),
        'traversal' => $traversal,
        'common' => PackageLanguage::label('', 'ALL'),
        'commonFallback' => PackageLanguage::label('', 'OTHER'),
        'moduleCommon' => PackageLanguage::label('DEMO', 'ALL'),
        'title' => constant($module['config'][0]['title']),
        'classic' => constant(array_search('classic', $module['config'][0]['options'], true)),
        'html' => $html,
        'list' => ResourceList::render([
            'url' => 'items.php', 'filters' => [], 'columns' => [], 'actions' => [],
            'rows' => [], 'size' => '', 'paging' => '', 'shortcuts' => false, 'summary' => '',
        ], 'demo'),
    ], JSON_THROW_ON_ERROR);
}

if ($test === 'asset') {
    $path = XOOPS_ROOT_PATH . '/media/bootstrap6/css';
    mkdir($path, 0700, true);
    $file = $path . '/bootstrap.min.css';
    file_put_contents($file, ':root,[data-bs-theme=light]{--bs-primary:#000}@keyframes spin{to{transform:rotate(1turn)}}');
    $asset = $workspace->asset('style');
    file_put_contents($file, ':root{--bs-primary:#fff}');
    $updated = $workspace->asset('style');
    unlink($file);
    rmdir($path);
    rmdir(dirname($path));
    rmdir(dirname($path, 2));
    echo json_encode([
        'asset' => $asset,
        'classic' => $workspace->asset('classic'),
        'updatedEtag' => $updated['etag'],
    ], JSON_THROW_ON_ERROR);
}


if ($test === 'compact-open') {
    $pages['help'] = ['label' => 'Help', 'url' => XOOPS_URL . '/modules/system/help.php?mid=2',
        'kind' => 'tools', 'icon' => 'circle-question'];
    $compact = new Workspace($fixtureModules[2], $demoAdmin, $pages, 'tools.php');
    echo $compact->open('articles', 'Articles <all>', '', [
        ['label' => 'Add article', 'url' => 'items.php?op=add', 'primary' => true],
    ]) . $compact->close();
}

if ($test === 'sorting') {
    $_GET = ['sort' => 'category', 'order' => 'DESC'];
    $criteria = new CriteriaElement();
    $columns = ['title' => 'title', 'category' => 'c.name'];
    $active = ResourceList::sort($criteria, $columns, 'id', 'title');
    $_GET = ['sort' => 'undeclared', 'order' => 'desc'];
    $fallback = new CriteriaElement();
    $default = ResourceList::sort($fallback, $columns, 'id', 'title');
    $_GET = ['sort' => 'id', 'order' => 'desc'];
    $id = new CriteriaElement();
    ResourceList::sort($id, ['id' => 'id'], 'id', 'id');
    echo json_encode(['active' => $active, 'criteria' => $criteria, 'default' => $default,
        'fallback' => $fallback, 'id' => $id], JSON_THROW_ON_ERROR);
}

if ($test === 'records') {
    class CriteriaCompo extends CriteriaElement
    {
        public function __construct(public CriteriaElement $original)
        {
        }

        public Criteria $included;

        public function add(Criteria $criteria): void
        {
            $this->included = $criteria;
        }
    }

    class XoopsObject
    {
        public function __construct(public readonly int $id)
        {
        }

        public function getVar(string $key, string $format = 's'): int
        {
            return $this->id;
        }
    }
    class XoopsPersistableObjectHandler
    {
        /** @var list<array{id: int, owner: int}> */
        public array $rows = [['id' => 1, 'owner' => 9], ['id' => 2, 'owner' => 7], ['id' => 3, 'owner' => 8], ['id' => 4, 'owner' => 7]];

        /** @return list<array{id: int, owner: int}> */
        public function getAll(?CriteriaElement $criteria, ?array $fields, bool $objects, bool $keys): array
        {
            return $this->rows;
        }

        /** @return array<int, XoopsObject> */
        public function getObjects(CriteriaCompo $criteria): array
        {
            if ($criteria->original->sort !== 'id' || $criteria->included->operator !== 'IN') {
                throw new LogicException('The second read lost the original criteria or selected IDs.');
            }
            $rows = array_filter($this->rows, static fn (array $row): bool => in_array($row['id'], $criteria->included->value, true));
            return array_map(static fn (array $row): XoopsObject => new XoopsObject($row['id']), $rows);
        }
    }
    $names = ['owner' => ['field' => 'owner', 'values' => [7 => 'item 10', 8 => 'Item 2', 9 => 'zebra']]];
    $page = static function (string $order, int $start, int $limit) use ($names): array {
        $handler = new XoopsPersistableObjectHandler();
        $criteria = new CriteriaElement();
        $criteria->setStart($start);
        $criteria->setLimit($limit);
        $sorting = ['columns' => ['owner'], 'column' => 'owner', 'order' => $order];
        $records = ResourceList::records($handler, $criteria, $sorting, 'id', $names);
        return array_map(static fn (XoopsObject $record): int => $record->id, $records);
    };
    echo json_encode(['first' => $page('asc', 0, 2), 'second' => $page('asc', 2, 2), 'desc' => $page('desc', 0, 0),
        'past' => $page('asc', 8, 2)], JSON_THROW_ON_ERROR);
}
