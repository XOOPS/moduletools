<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Common\LetterChoice;

/**
 * Covers the database counts passed to the letter index template.
 *
 * @category  Test
 * @package   ModuleTools
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversClass(LetterChoice::class)]
final class LetterChoiceCountsTest extends TestCase
{
    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function theIndexCountsLettersAndRejectsInvalidFields(): void
    {
        \class_alias(LetterChoiceTestTemplate::class, 'XoopsTpl');
        $GLOBALS['xoTheme'] = new \stdClass();
        $GLOBALS['xoops'] = new class {
            public function path(string $path): string
            {
                return __FILE__;
            }
        };
        $helper = new class {
            public function dirname(): string
            {
                return 'letter_fixture';
            }

            public function path(string $path): string
            {
                return '/nonexistent/' . $path;
            }
        };
        $criteria = new class {
            public string $groupBy = 'title';
            public string $where = 'WHERE active = 1';

            public function setGroupBy(string $groupBy): void
            {
                $this->groupBy = $groupBy;
            }

            public function renderWhere(object $db): string
            {
                return $this->where;
            }
        };
        $db = new class {
            public array $calls = [];
            public array $rows = [['letter' => '0', 'total' => '2'], ['letter' => 'A', 'total' => '3']];

            public function query(string $sql): object
            {
                $this->calls[] = $sql;

                return new \ArrayIterator($this->rows);
            }

            public function fetchArray(\ArrayIterator $result): array|false
            {
                if (!$result->valid()) {
                    return false;
                }
                $row = $result->current();
                $result->next();

                return $row;
            }
        };
        $handler = new class ($db) {
            public string $table = 'xoops_letter_fixture';

            public function __construct(public object $db)
            {
            }

            public function create(bool $isNew): \XoopsObject
            {
                return new class extends \XoopsObject {
                    public function getVars(): array
                    {
                        return ['title' => [], 'letter' => []];
                    }
                };
            }

            public function getCounts(object $criteria): array
            {
                return [42 => 5];
            }
        };
        $render = static function (string $field, bool $caseSensitive = false) use ($helper, $handler, $criteria): array {
            LetterChoiceTestTemplate::$alphabet = [];
            (new LetterChoice($helper, $handler, $criteria, $field, ['0', 'a', 'A', 'z'], 'letter', '/index.php', '', $caseSensitive))->render();

            return LetterChoiceTestTemplate::$alphabet;
        };

        $alphabet = $render('title');
        self::assertSame(2, $alphabet[0]['count']);
        self::assertSame('/index.php?letter=0', $alphabet[0]['url']);
        self::assertSame(3, $alphabet['a']['count']);
        self::assertSame('/index.php?letter=a', $alphabet['a']['url']);
        self::assertSame(0, $alphabet['z']['count']);
        self::assertSame('title', $criteria->groupBy);
        self::assertSame(
            'SELECT UPPER(LEFT(`title`, 1)) AS letter, COUNT(*) AS total FROM `xoops_letter_fixture` '
            . 'WHERE active = 1 GROUP BY UPPER(LEFT(`title`, 1))',
            $db->calls[0]
        );

        $criteria->where = 'WHERE category_id = 7';
        $db->rows = [['letter' => 'a', 'total' => '2'], ['letter' => 'A', 'total' => '1']];
        $alphabet = $render('title', true);
        self::assertSame(2, $alphabet['a']['count']);
        self::assertSame(1, $alphabet['A']['count']);
        self::assertSame(
            'SELECT CAST(LEFT(`title`, 1) AS BINARY) AS letter, COUNT(*) AS total FROM `xoops_letter_fixture` '
            . 'WHERE category_id = 7 GROUP BY CAST(LEFT(`title`, 1) AS BINARY)',
            $db->calls[1]
        );

        $db->rows = [];
        $alphabet = $render('title');
        self::assertSame(0, $alphabet['a']['count']);
        self::assertSame('', $alphabet['a']['url']);
        self::assertCount(3, $db->calls);

        $alphabet = $render('title`other');
        self::assertSame(0, $alphabet['a']['count']);
        $alphabet = $render('unknown');
        self::assertSame(0, $alphabet['a']['count']);
        self::assertCount(3, $db->calls);
    }
}

final class LetterChoiceTestTemplate
{
    public static array $alphabet = [];

    public function setCaching(int $mode): void
    {
    }

    public function assign(string $name, array $value): void
    {
        self::$alphabet = $value;
    }

    public function fetch(string $template): string
    {
        return '';
    }
}
