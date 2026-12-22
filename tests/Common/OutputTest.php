<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Common;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Common\Output;

#[CoversClass(Output::class)]
final class OutputTest extends TestCase
{
    public function testMigrationControlsEscapeModuleMetadataAndDescribeEachOperation(): void
    {
        $form = Output::migrationControls('<input type="hidden" name="token">', '<Test>', '2.0.0');
        self::assertStringContainsString('&lt;Test&gt;', $form);
        self::assertStringContainsString('version 2.0.0', $form);
        self::assertStringContainsString('name="op" value="show" class="btn btn-default"', $form);
        self::assertStringContainsString('name="op" value="migrate" class="btn btn-primary"', $form);
        self::assertStringContainsString('name="op" value="schema" class="btn btn-default"', $form);
        self::assertStringContainsString('Lists the SQL. Changes nothing.', $form);
        self::assertStringContainsString('class="mt-schema-danger"', $form);
    }

    public function testMigrationSqlCountsDistinctTablesAndOmitsAnEmptyCodeBlock(): void
    {
        $preview = Output::migrationSql([
            'ALTER TABLE `xoops_fixture_topics` ADD COLUMN `example` INT',
            'ALTER TABLE `xoops_fixture_topics` DROP COLUMN `legacy`',
            'CREATE TABLE `xoops_fixture_items` (`note` VARCHAR(8) DEFAULT "<note>")',
        ]);
        self::assertStringContainsString('Pending changes: 3 statements in 2 tables', $preview);
        self::assertStringContainsString('&lt;note&gt;', $preview);
        self::assertStringContainsString('>Copy</button>', $preview);
        $match = Output::migrationSql([]);
        self::assertStringContainsString('The tables match the schema.', $match);
        self::assertStringNotContainsString('<pre', $match);
    }

    #[RunInSeparateProcess]
    public function testNonHtmlResponsesDoNotAppendDebugMarkup(): void
    {
        class_alias(ResponseLogger::class, 'XoopsLogger');
        class_alias(ResponseDebugbar::class, 'XoopsModules\\Debugbar\\DebugbarLogger');
        $logger = $GLOBALS['xoopsLogger'] = new ResponseLogger();
        $debugbar = ResponseDebugbar::getInstance();

        foreach ([
            ['text/javascript', 'const ready = true;', 'GET', '', 200],
            ['application/json', '[{"label":"Publisher"}]', 'GET', '', 200],
            ['text/javascript', '', 'GET', 'W/"fixture"', 304],
            ['text/javascript', '', 'HEAD', '', 200],
        ] as [$type, $expected, $method, $validator, $status]) {
            $_SERVER['REQUEST_METHOD'] = $method;
            $_SERVER['HTTP_IF_NONE_MATCH'] = $validator;
            $logger->activated = $logger->renderingEnabled = $debugbar->enabled = true;
            ob_start();
            ob_start(static fn (string $body): string => $body
                . ($logger->activated ? '<div id="xo-logger-output"></div>' : '')
                . ($debugbar->enabled ? '<div id="debugbar"></div>' : ''));
            Output::sendResponse($type, $expected !== '' ? $expected : 'suppressed', ['ETag' => '"fixture"']);
            ob_end_flush();
            self::assertSame($expected, ob_get_clean());
            self::assertSame($status, http_response_code());
            self::assertFalse($logger->renderingEnabled);
        }
    }

    #[RunInSeparateProcess]
    public function testConditionalResponsesCompareOpaqueTagsAndSuppressResetBody(): void
    {
        foreach ([
            ['GET', ' "other", W/"a,b"', 'W/"a,b"', 200, 304, ''],
            ['GET', '"a,b"', 'W/"a,b"', 200, 304, ''],
            ['HEAD', 'W/"a,b"', '"a,b"', 200, 304, ''],
            ['GET', '"other,a,b"', '"a,b"', 200, 200, 'body'],
            ['GET', '"a&amp;b"', '"a&b"', 200, 200, 'body'],
            ['GET', 'W/"a&amp;b"', '"a&amp;b"', 200, 304, ''],
            ['GET', '*', '"fixture"', 200, 304, ''],
            ['POST', '*', '"fixture"', 200, 200, 'body'],
            ['GET', '', '"fixture"', 205, 205, ''],
        ] as [$method, $validator, $etag, $status, $expectedStatus, $expectedBody]) {
            $_SERVER['REQUEST_METHOD'] = $method;
            $_SERVER['HTTP_IF_NONE_MATCH'] = $validator;
            $called = false;
            ob_start();
            Output::sendResponse('text/plain', static function () use (&$called): void {
                $called = true;
                echo 'body';
            }, ['ETag' => $etag], $status);
            self::assertSame($expectedBody, ob_get_clean());
            self::assertSame($expectedBody !== '', $called);
            self::assertSame($expectedStatus, http_response_code());
        }
    }

    public function testNavigationTargetAllowsHttpAndLocalPathsOnly(): void
    {
        self::assertSame('https://example.org/a?b=1', Output::navigationTarget('https://example.org/a?b=1'));
        self::assertSame('items.php?op=new', Output::navigationTarget('items.php?op=new'));
        self::assertSame('/modules/x/admin/', Output::navigationTarget('/modules/x/admin/'));

        foreach (['javascript:alert(1)', ' javascript:alert(1)', "java\tscript:alert(1)", 'JaVaScRiPt:x', 'data:text/html,x', '//evil.example', '\\\\evil'] as $url) {
            self::assertSame('index.php', Output::navigationTarget($url), $url);
        }
        self::assertSame('main.php', Output::navigationTarget('vbscript:x', 'main.php'));
    }
}

final class ResponseLogger
{
    public bool $activated = true;
    public bool $renderingEnabled = true;
}

final class ResponseDebugbar
{
    public bool $enabled = true;

    public static function getInstance(): self
    {
        static $instance = null;
        return $instance ??= new self();
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function disable(): void
    {
        $this->enabled = false;
    }
}
