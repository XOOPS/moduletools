<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Testdata;

use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Testdata\FieldMapException;
use Xoops\ModuleTools\Testdata\StrictYamlParser;

final class StrictYamlParserTest extends TestCase
{
    public function testParsesPlainMappingsListsAndScalars(): void
    {
        $parsed = StrictYamlParser::parse(<<<'YAML'
format: 1
module: publisher
locales: {english: en_US}
tables:
  - name: publisher_items
    rows: count
    fields:
      title: 'Plain title'
      status: 2
      empty_note: null
YAML);

        self::assertIsArray($parsed);
        self::assertSame(1, $parsed['format']);
        self::assertSame('publisher', $parsed['module']);
        self::assertSame('Plain title', $parsed['tables'][0]['fields']['title']);
        self::assertNull($parsed['tables'][0]['fields']['empty_note']);
    }

    public function testRejectsAnchorsAndAliasesAcrossMappingSequenceAndFlowSyntax(): void
    {
        $cases = [
            "base: &anchor hello\ncopy: *anchor\n",
            "items:\n  - &a one\n  - *a\n",
            "flow: { a: &x 1, b: *x }\n",
            "flow_list: [ &x 1, *x ]\n",
        ];

        foreach ($cases as $yaml) {
            try {
                StrictYamlParser::parse($yaml);
                self::fail('Expected anchor/alias YAML to be rejected: ' . $yaml);
            } catch (FieldMapException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testPlainScalarApostrophesAndQuotesDoNotHideSubsequentAnchors(): void
    {
        $rejectedCases = [
            "title: Don't\nbody: &content hello\n",
            "title: Say \"hi\nbody: &content hello\n",
            "title: Don't say 'hello\nbody: &content hello\n",
        ];

        foreach ($rejectedCases as $yaml) {
            try {
                StrictYamlParser::parse($yaml);
                self::fail('Expected hidden anchor after plain scalar quote to fail: ' . $yaml);
            } catch (FieldMapException) {
                $this->addToAssertionCount(1);
            }
        }

        $parsed = StrictYamlParser::parse(<<<'YAML'
title: Don't panic
quoted_single: 'R & D'
quoted_double: "A & B"
items:
  - 'Item & 1'
YAML);

        self::assertSame("Don't panic", $parsed['title']);
        self::assertSame('R & D', $parsed['quoted_single']);
        self::assertSame('A & B', $parsed['quoted_double']);
        self::assertSame(['Item & 1'], $parsed['items']);
    }
}
