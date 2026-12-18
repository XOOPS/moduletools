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

    public function testExcludesBlockScalarContentFromStructuralSyntaxChecks(): void
    {
        $parsed = StrictYamlParser::parse(<<<'YAML'
literal: |
  Use &copy; and *bold* and !tag and <<: here.
  Second line @= ok
folded: >-
  Folded &copy; text
indented: |2
    Indented &copy; text
after: plain
YAML);

        self::assertSame(
            "Use &copy; and *bold* and !tag and <<: here.\nSecond line @= ok\n",
            $parsed['literal']
        );
        self::assertSame('Folded &copy; text', $parsed['folded']);
        self::assertSame("  Indented &copy; text\n", $parsed['indented']);
        self::assertSame('plain', $parsed['after']);
        self::assertSame([['Use &copy; here']], StrictYamlParser::parse("- - >2-\n    Use &copy; here\n"));

        $rejected = [
            "body: &anchor |\n  safe text\n",
            "body: |\n  Use &copy; here.\nnext: *alias\n",
        ];
        foreach ($rejected as $yaml) {
            try {
                StrictYamlParser::parse($yaml);
                self::fail('Expected structural syntax outside block scalar to fail: ' . $yaml);
            } catch (FieldMapException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testRejectsDuplicateMappingKeysEvenWhenFirstValueIsNull(): void
    {
        $duplicateCases = [
            "- name: chapter - |\n  body: null\n  body: replacement\n",
            "- name: -|\n  body: null\n  body: replacement\n",
            "fields:\n  body: null\n  body: replacement\n",
            "fields:\n  body:\n  body: replacement\n",
            "fields:\n  body: ~\n  body: replacement\n",
            "fields:\n  'body': null\n  body: replacement\n",
            "fields:\n  \"body\": null\n  body: replacement\n",
            "fields: { body: null, body: replacement }\n",
            "fields: { note: don't, body: null, body: replacement }\n",
            "fields: {\n  body: null,\n  body: replacement\n}\n",
            "tables:\n  - name: a\n    name: b\n",
        ];

        foreach ($duplicateCases as $yaml) {
            try {
                StrictYamlParser::parse($yaml);
                self::fail('Expected duplicate YAML key to fail: ' . $yaml);
            } catch (FieldMapException) {
                $this->addToAssertionCount(1);
            }
        }

        $valid = StrictYamlParser::parse(<<<'YAML'
tables:
  - name: publisher_categories
    fields:
      body: null
  - name: publisher_items
    fields:
      body: |
        a: 1
        a: 2
YAML);

        self::assertNull($valid['tables'][0]['fields']['body']);
        self::assertSame("a: 1\na: 2", $valid['tables'][1]['fields']['body']);
    }

    public function testOversizedUnicodeEscapeIsRefusedBeforeEncoding(): void
    {
        $this->expectException(FieldMapException::class);
        $this->expectExceptionMessage('invalid escape');
        StrictYamlParser::parse("\"\\UFFFFFFFF\": null\n");
    }

    public function testQuotedKeysUseYamlEscapesForDuplicateDetection(): void
    {
        $duplicates = [
            "\"a\\/b\": 1\na/b: 2\n",
            "fields: { \"a\\/b\": 1, a/b: 2 }\n",
            "\"caf\\u00e9\": 1\ncafé: 2\n",
        ];
        foreach ($duplicates as $yaml) {
            try {
                StrictYamlParser::parse($yaml);
                self::fail('Expected escaped and plain spellings of one key to fail: ' . $yaml);
            } catch (FieldMapException) {
                $this->addToAssertionCount(1);
            }
        }

        $parsed = StrictYamlParser::parse("\"a\\n\": 1\nan: 2\n");
        self::assertSame(1, $parsed["a\n"]);
        self::assertSame(2, $parsed['an']);
    }

    public function testPlainTextDoesNotOpenCollectionsOrHideLaterDuplicates(): void
    {
        $text = 'hello-{a:1,a:2}';
        self::assertSame($text, StrictYamlParser::parse("note: $text\n")['note']);

        foreach (['hello {word', 'hello [word', "don't forget"] as $note) {
            foreach (["next: null\nnext: repeated", 'fields: {a: null, a: repeated}'] as $duplicate) {
                try {
                    StrictYamlParser::parse("note: $note\n$duplicate\n");
                    self::fail("Missed a duplicate after $note.");
                } catch (FieldMapException $error) {
                    self::assertStringContainsString('Duplicate YAML key', $error->getMessage());
                }
            }
        }
    }

    public function testBracesInsideAPlainScalarAreNotAFlowMap(): void
    {
        $parsed = StrictYamlParser::parse("note: hello {world}\n");
        self::assertSame('hello {world}', $parsed['note']);

        try {
            StrictYamlParser::parse("fields: {body: null, body: replacement}\n");
            self::fail('Expected a duplicate flow key to fail.');
        } catch (FieldMapException) {
            $this->addToAssertionCount(1);
        }
    }
}
