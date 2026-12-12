<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Admin\Export;

/**
 * Admin\Export::setOutputMethods() is spelled correctly and checks the map, the old
 * setOuptutMethods() stays, deprecated and unchecked, and the columns follow the order of the
 * $fields list given to the constructor (they followed the object's field order).
 *
 * @category  Test
 * @package   ModuleTools
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversClass(Export::class)]
final class ExportOutputMethodsTest extends TestCase
{
    private const VARS = ['id' => [], 'title' => [], 'body' => [], 'created' => []];

    private function export(array|false $fields = false): Export
    {
        $object = new \XoopsObject();
        $object->vars = self::VARS;
        $handler = $this->createStub(\XoopsPersistableObjectHandler::class);
        $handler->method('create')->willReturn($object);
        return new Export($handler, null, $fields);
    }

    private static function prop(Export $export, string $name): mixed
    {
        return (new \ReflectionProperty(Export::class, $name))->getValue($export);
    }

    /** @return list<string> */
    private static function columns(Export $export, array $vars = self::VARS): array
    {
        return (new \ReflectionMethod(Export::class, 'columnKeys'))->invoke($export, $vars);
    }

    #[Test]
    public function setOutputMethodsStoresTheMap(): void
    {
        $export = $this->export();
        $export->setOutputMethods(['title' => 'getTitle']);
        self::assertSame(['title' => 'getTitle'], self::prop($export, 'outputMethods'));
        $export->setOutputMethods([]);
        self::assertSame([], self::prop($export, 'outputMethods'));
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\TestWith([false, ['title' => 5]])]
    #[\PHPUnit\Framework\Attributes\TestWith([false, ['missing' => 'getTitle']])]
    #[\PHPUnit\Framework\Attributes\TestWith([['title'], ['body' => 'getBody']])]
    #[\PHPUnit\Framework\Attributes\TestWith([['title', 'missing'], ['missing' => 'read']])]
    public function rejectsInvalidMapWithoutReplacingThePreviousMap(array|false $fields, array $invalid): void
    {
        $export = $this->export($fields);
        $export->setOutputMethods(['title' => 'getTitle']);
        $this->expectException(\InvalidArgumentException::class);
        try {
            $export->setOutputMethods(array_merge(['title' => 'anotherMethod'], $invalid));
        } finally {
            self::assertSame(['title' => 'getTitle'], self::prop($export, 'outputMethods'));
        }
    }

    #[Test]
    public function theMisspelledNameStillWorksAndLogsTheDeprecation(): void
    {
        $logger = new class {
            /** @var list<string> */
            public array $deprecated = [];

            public function addDeprecated(string $message): void
            {
                $this->deprecated[] = $message;
            }
        };
        $had = array_key_exists('xoopsLogger', $GLOBALS);
        $previous = $GLOBALS['xoopsLogger'] ?? null;
        $GLOBALS['xoopsLogger'] = $logger;
        try {
            $export = $this->export();
            $export->setOuptutMethods(['body' => 'getBody']);
        } finally {
            if ($had) {
                $GLOBALS['xoopsLogger'] = $previous;
            } else {
                unset($GLOBALS['xoopsLogger']);
            }
        }
        self::assertSame(['body' => 'getBody'], self::prop($export, 'outputMethods'));
        self::assertSame(['Export::setOuptutMethods() is deprecated since ModuleTools 1.8.0, use setOutputMethods().'], $logger->deprecated);
        $doc = (string) (new \ReflectionMethod(Export::class, 'setOuptutMethods'))->getDocComment();
        self::assertStringContainsString('@deprecated', $doc);
    }

    #[Test]
    public function theMisspelledNameStoresAnyMapWithoutCreatingAnObject(): void
    {
        $handler = $this->createMock(\XoopsPersistableObjectHandler::class);
        $handler->expects(self::never())->method('create');
        $export = new Export($handler, null, ['title']);
        $map = ['title' => 'getTitle', 'body' => 'getBody', 'missing' => 'read', 'created' => 5];
        $export->setOuptutMethods($map);
        self::assertSame($map, self::prop($export, 'outputMethods'));
    }

    #[Test]
    public function withoutFieldsTheObjectOrderIsKept(): void
    {
        self::assertSame(['id', 'title', 'body', 'created'], self::columns($this->export()));
    }

    #[Test]
    public function fieldsGiveTheColumnOrder(): void
    {
        self::assertSame(['created', 'title', 'id'], self::columns($this->export(['created', 'title', 'id'])));
    }

    #[Test]
    public function unknownAndDuplicateFieldsAreSkipped(): void
    {
        self::assertSame(['title', 'id'], self::columns($this->export(['title', 'nope', 'id', 'title'])));
        self::assertSame([], self::columns($this->export([])));
    }

    #[Test]
    public function excludedFieldsAreLeftOutInBothModes(): void
    {
        $export = $this->export(['body', 'title', 'id']);
        $export->setNotDisplayFields('title');
        self::assertSame(['body', 'id'], self::columns($export));
        $all = $this->export();
        $all->setNotDisplayFields(['id', 'created']);
        self::assertSame(['title', 'body'], self::columns($all));
    }
}
