<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Admin;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Admin\Health;
use Xoops\ModuleTools\Admin\StartPage;

#[CoversClass(StartPage::class)]
#[CoversClass(Health::class)]
final class StartPageTest extends TestCase
{
    #[Test]
    public function linesWithOneNumberBecomeKeyNumbers(): void
    {
        self::assertSame(
            [
                ['label' => 'Categories', 'number' => 6],
                ['label' => 'Files', 'number' => 12],
                ['label' => 'Broken files', 'number' => 0],
            ],
            StartPage::numbers([
                'There are <b>6</b> Categories in the database',
                'There are <b>12</b> Files in the database',
                'There are <span style="color: red">0</span> Broken files in the database',
            ]),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function otherLines(): iterable
    {
        yield 'no number' => ['Welcome to the administration'];
        yield 'two numbers' => ['12 of 30 files are online'];
        yield 'version' => ['This is version 1.2.3'];
        yield 'date' => ['Last import: 2026-12-30'];
        yield 'size' => ['The files need 35 MB'];
        yield 'form' => ['Delete older than 30 days <input type="submit">'];
    }

    #[Test]
    #[DataProvider('otherLines')]
    public function otherLinesStayAsTheModuleWroteThem(string $line): void
    {
        self::assertSame([], StartPage::numbers([$line]));
    }

    #[Test]
    public function whatWaitsNeedsAttentionAndNothingIsLost(): void
    {
        $page = $this->page()->build(
            [['title' => 'Statistics']],
            [
                ['label' => 'Statistics', 'line' => 'Articles: 40'],
                ['label' => 'Statistics', 'line' => '<a href="article.php?op=new">Articles waiting for approval: 3</a>'],
                ['label' => 'Statistics', 'line' => 'Please read the manual'],
            ],
            ["<span style='color : green;'><img src='x/1.png' >PHP 8.4</span>", "<img src='x/0.png' class='health-critical' >XOOPS is too old"],
        );

        self::assertSame([['label' => 'Articles waiting for approval: 3', 'url' => 'article.php?op=new']], $page['attention']);
        self::assertSame(['Articles' => 40, 'Articles waiting for approval' => 3], $page['numbers']);
        self::assertNull($page['activity']);
        self::assertStringContainsString('Please read the manual', $page['rest']);
        self::assertMatchesRegularExpression('/Critical:.*XOOPS is too old.*PHP 8\.4/s', $page['health']);
        self::assertStringNotContainsString('.png', $page['health']);
    }

    #[Test]
    public function whatWaitsIsFoundInEveryLine(): void
    {
        $lines = array_map(static fn (int $i): array => ['label' => 'Box', 'line' => chr(64 + $i) . "lpha list: $i"], range(1, 9));
        $lines[] = ['label' => 'Box', 'line' => 'Reviews waiting: 3'];
        $lines[] = ['label' => 'Box', 'line' => 'There are 2 Files to be validated'];
        $page = $this->page()->build([['title' => 'Box']], $lines, []);

        self::assertCount(9, $page['numbers']);
        self::assertSame(['Reviews waiting: 3', 'Files: 2'], array_column($page['attention'] ?? [], 'label'));
        self::assertStringContainsString('Reviews waiting: 3', $page['rest']);
    }

    #[Test]
    public function theMostSeriousLineComesFirstAndTextIsEscaped(): void
    {
        $html = (new Health())->ok('Folder <b>ready</b>')->off('Payment')->critical('Nobody can pay')->warning('E-mail is off')->render();

        self::assertStringContainsString('Folder &lt;b&gt;ready', $html);
        self::assertMatchesRegularExpression('/Critical:.*Nobody can pay.*Warning:.*E-mail is off.*Folder.*Payment/s', $html);
        self::assertSame('', (new Health())->render());

        self::assertSame(Health::icon(Health::OFF), Health::icon('" onload="alert(1)'));

        $this->expectException(InvalidArgumentException::class);
        (new Health())->add('great', 'x');
    }

    #[Test]
    public function aDayWrittenAsANumberIsUnderstood(): void
    {
        self::assertSame('2026-12-30', date('Y-m-d', StartPage::moment(20261230)));
        self::assertSame(1798636000, StartPage::moment(1798636000));
        self::assertSame(20261399, StartPage::moment(20261399));
    }

    #[Test]
    public function tablesWithDaysAndEqualLabelsAreShown(): void
    {
        $db = new class extends \XoopsDatabase {
            /** @var list<string> */
            public array $entries = [];

            public function prefix(string $table): string
            {
                return 'x_' . $table;
            }

            public function quote(string $text): string
            {
                return "'$text'";
            }

            public function isResultSet(mixed $result): bool
            {
                return $result instanceof \ArrayIterator;
            }

            public function query(string $sql, int $limit = 0, ?int $start = null): \ArrayIterator
            {
                if (str_contains($sql, 'AS title')) {
                    $this->entries[] = $sql;
                }

                return new \ArrayIterator(match (true) {
                    str_starts_with($sql, 'SHOW TABLES') => [['found']],
                    str_starts_with($sql, 'SHOW COLUMNS') => [
                        ['Field' => 'title', 'Type' => 'varchar(99)', 'Key' => ''],
                        ['Field' => 'created', 'Type' => 'date', 'Key' => 'MUL'],
                    ],
                    str_starts_with($sql, 'SELECT COUNT') => [[2]],
                    default => [],
                });
            }

            public function fetchRow(\ArrayIterator $result): array|false
            {
                return $this->fetchArray($result);
            }

            public function fetchArray(\ArrayIterator $result): array|false
            {
                $row = $result->current() ?? false;
                $result->next();

                return $row;
            }
        };
        $pages = [
            'news' => ['label' => 'Entries', 'url' => 'news.php'],
            'event' => ['label' => 'Entries', 'url' => 'event.php'],
        ];

        $page = $this->page($db, ['demo_news', 'demo_event', 'demo_events'], $pages)->build([], [], []);

        $entries = $db->entries;
        self::assertSame(['Entries' => 2], $page['numbers']);
        self::assertCount(3, $entries);
        self::assertStringContainsString('UNIX_TIMESTAMP(`created`)', $entries[0]);
        self::assertStringContainsString("AND `title` <> ''", $entries[0]);
        self::assertStringContainsString('x_demo_event', $entries[1]);
    }

    /**
     * @param list<string>|false $tables
     * @param array<string, array{label: string, url: string}> $pages
     */
    private function page(?\XoopsDatabase $db = null, array|false $tables = false, array $pages = []): StartPage
    {
        $module = new class ($tables) extends \XoopsModule {
            /** @param list<string>|false $tables */
            public function __construct(private readonly array|false $tables)
            {
            }

            public function getVar(string $key, ?string $format = null): ?string
            {
                return $key === 'dirname' ? 'demo' : null;
            }

            public function getInfo(?string $name = null): mixed
            {
                return $name === 'tables' ? $this->tables : false;
            }
        };

        return new StartPage($db ?? $this->createStub(\XoopsDatabase::class), $module, $pages);
    }
}
