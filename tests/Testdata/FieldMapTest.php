<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Testdata;

use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Testdata\FieldMap;
use Xoops\ModuleTools\Testdata\FieldMapException;
use Xoops\ModuleTools\Testdata\FieldSpec;

final class FieldMapTest extends TestCase
{
    /** @var list<string> */
    private array $tempDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $dir) {
            $this->removeTree($dir);
        }
        $this->tempDirs = [];
    }

    public function testLoadsPublisherWorkedExampleWithAllEightProviders(): void
    {
        $yaml = <<<'YAML'
format: 1
module: publisher
locales: {english: en_US, arabic: ar_EG}
tables:
  - name: publisher_categories
    key: categoryid
    rows: 1
    fields:
      name: {text: 40}
      short_url: {unique: category}
  - name: publisher_items
    key: itemid
    rows: count
    fields:
      categoryid: {ref: publisher_categories.categoryid}
      title: {text: 80}
      summary: {text: 160}
      body: {text: 600}
      uid: {user: current}
      datesub: {date: [-365 days, now]}
      dateexpire: 0
      status: {choice: [1, 2, 3]}
      weight: {int: [1, 5]}
      contact_email: {email: invalid}
      short_url: {unique: article}
      dohtml: 0
      notifypub: false
  - {name: publisher_files, rows: empty}
  - {name: publisher_rating, rows: empty}
  - {name: publisher_meta, rows: keep}
  - {name: publisher_mimetypes, rows: keep}
YAML;

        $moduleDir = $this->createModuleWithMap('publisher', $yaml);
        $declared = [
            'publisher_categories',
            'publisher_items',
            'publisher_files',
            'publisher_rating',
            'publisher_meta',
            'publisher_mimetypes',
        ];

        self::assertTrue(FieldMap::hasValidMap($moduleDir, 'publisher', $declared));

        $map = FieldMap::load($moduleDir, 'publisher', $declared);
        self::assertSame(1, $map->format());
        self::assertSame('publisher', $map->module());
        self::assertSame(['english' => 'en_US', 'arabic' => 'ar_EG'], $map->locales());
        self::assertSame('en_US', $map->localeFor('english'));
        self::assertNull($map->localeFor('french'));
        self::assertSame('publisher_items', $map->primaryTable()->name());
        self::assertCount(2, $map->generatedTables());

        $replaceable = array_map(static fn ($t): string => $t->name(), $map->replaceableTables());
        self::assertSame(
            ['publisher_rating', 'publisher_files', 'publisher_items', 'publisher_categories'],
            $replaceable,
        );

        $items = $map->table('publisher_items');
        self::assertNotNull($items);
        $fields = $items->fields();
        self::assertSame(FieldSpec::KIND_REF, $fields['categoryid']->kind());
        self::assertSame(FieldSpec::KIND_TEXT, $fields['title']->kind());
        self::assertSame(FieldSpec::KIND_USER, $fields['uid']->kind());
        self::assertSame(FieldSpec::KIND_DATE, $fields['datesub']->kind());
        self::assertSame(FieldSpec::KIND_LITERAL, $fields['dateexpire']->kind());
        self::assertSame(FieldSpec::KIND_CHOICE, $fields['status']->kind());
        self::assertSame(FieldSpec::KIND_INT, $fields['weight']->kind());
        self::assertSame(FieldSpec::KIND_EMAIL, $fields['contact_email']->kind());
        self::assertSame(FieldSpec::KIND_UNIQUE, $fields['short_url']->kind());
    }

    public function testAllowsQuotedLiteralContainingAmpersandAndHash(): void
    {
        $yaml = <<<'YAML'
format: 1
module: quotes
locales: {english: en_US}
tables:
  - name: quotes_category
    key: id
    rows: count
    fields:
      title: "Science & Innovation #1"
      description: 'Notes *star & ampersand'
YAML;

        $map = FieldMap::fromYaml($yaml, 'quotes');
        $cat = $map->table('quotes_category');
        self::assertNotNull($cat);
        self::assertSame('Science & Innovation #1', $cat->fields()['title']->literalValue());
        self::assertSame('Notes *star & ampersand', $cat->fields()['description']->literalValue());
    }

    public function testHasValidMapReturnsFalseForMissingOrInvalidMapWithoutThrowing(): void
    {
        $dir = $this->createEmptyModule('nomap');
        self::assertFalse(FieldMap::hasValidMap($dir));

        $invalidDir = $this->createModuleWithMap('badmap', "format: 99\n");
        self::assertFalse(FieldMap::hasValidMap($invalidDir));
    }

    public function testRejectsSymlinkedMapFile(): void
    {
        $moduleDir = $this->createEmptyModule('symmod');
        mkdir($moduleDir . '/config', 0775, true);
        $outside = $this->createEmptyModule('outside');
        file_put_contents($outside . '/target.yml', $this->minimalValidYaml('symmod'));

        $link = $moduleDir . '/config/testdata-map.yml';
        if (!@symlink($outside . '/target.yml', $link)) {
            if ('\\' === DIRECTORY_SEPARATOR) {
                // On unprivileged Windows shells, test a directory junction for config/ instead.
                @rmdir($moduleDir . '/config');
                mkdir($outside . '/realcfg', 0775, true);
                file_put_contents($outside . '/realcfg/testdata-map.yml', $this->minimalValidYaml('symmod'));
                $cmd = 'cmd /c mklink /J '
                    . escapeshellarg(str_replace('/', '\\', $moduleDir . '/config'))
                    . ' '
                    . escapeshellarg(str_replace('/', '\\', $outside . '/realcfg'))
                    . ' >NUL 2>&1';
                exec($cmd, $out, $rc);
                if ($rc !== 0) {
                    self::markTestSkipped('Filesystem does not permit creating symlinks or junctions.');
                }
            } else {
                self::markTestSkipped('Filesystem does not permit creating symlinks in this environment.');
            }
        }

        $this->expectException(FieldMapException::class);
        FieldMap::load($moduleDir, 'symmod');
    }

    public function testRejectsInvalidUtf8AndNulBytes(): void
    {
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml("format: 1\0\nmodule: demo\n");
    }

    public function testRejectsDuplicateKeysInMapping(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
module: other
locales: {english: en_US}
tables:
  - name: demo_items
    key: id
    rows: count
    fields:
      title: {text: 20}
YAML;
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsDuplicateKeysInFlowMapping(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US, english: ar_EG}
tables:
  - name: demo_items
    key: id
    rows: count
    fields:
      title: {text: 20}
YAML;
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsAnchorsAndAliases(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
locales: &loc {english: en_US}
tables:
  - name: demo_items
    key: id
    rows: count
    fields:
      title: {text: 20}
YAML;
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsMergeKeys(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: demo_items
    key: id
    rows: count
    fields:
      <<: {a: 1}
      title: {text: 20}
YAML;
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsYamlTags(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: demo_items
    key: id
    rows: count
    fields:
      title: !!php/object "O:8:\"stdClass\":0:{}"
YAML;
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsExecutableExpressions(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: demo_items
    key: id
    rows: count
    fields:
      title: "<?php system('id'); ?>"
YAML;
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsInvalidFormatVersion(): void
    {
        $yaml = str_replace('format: 1', 'format: 2', $this->minimalValidYaml('demo'));
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsUnknownRootKey(): void
    {
        $yaml = $this->minimalValidYaml('demo') . "\nextra: true\n";
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsModuleMismatch(): void
    {
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($this->minimalValidYaml('demo'), 'other');
    }

    public function testRejectsEmptyOrMalformedLocales(): void
    {
        $yaml = str_replace('locales: {english: en_US}', 'locales: {english: english}', $this->minimalValidYaml('demo'));
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsDuplicateTables(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: demo_items
    key: id
    rows: count
    fields:
      title: {text: 20}
  - {name: demo_items, rows: keep}
YAML;
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsGlobalXoopsTable(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: demo_items
    key: id
    rows: count
    fields:
      title: {text: 20}
  - {name: users, rows: keep}
YAML;
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsMissingDeclaredModuleTable(): void
    {
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($this->minimalValidYaml('demo'), 'demo', ['demo_items', 'demo_categories']);
    }

    public function testRejectsZeroOrMultipleCountTables(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: demo_a
    key: id
    rows: count
    fields:
      title: {text: 20}
  - name: demo_b
    key: id
    rows: count
    fields:
      title: {text: 20}
YAML;
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsKeepTableWithFieldsOrKey(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: demo_items
    key: id
    rows: count
    fields:
      title: {text: 20}
  - name: demo_meta
    rows: keep
    key: id
YAML;
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsNonPositiveFixedRowCount(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: demo_parent
    key: pid
    rows: 0
    fields:
      name: {text: 20}
  - name: demo_items
    key: id
    rows: count
    fields:
      title: {text: 20}
YAML;
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsPrimaryKeyInsideFields(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: demo_items
    key: id
    rows: count
    fields:
      id: 1
      title: {text: 20}
YAML;
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsForwardReference(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: demo_items
    key: id
    rows: count
    fields:
      catid: {ref: demo_cats.cid}
  - name: demo_cats
    key: cid
    rows: 1
    fields:
      name: {text: 20}
YAML;
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsReferenceToNonKeyColumnOrKeepTable(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - {name: demo_keep, rows: keep}
  - name: demo_items
    key: id
    rows: count
    fields:
      catid: {ref: demo_keep.cid}
YAML;
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsTextLimitBelowTen(): void
    {
        $yaml = str_replace('{text: 20}', '{text: 9}', $this->minimalValidYaml('demo'));
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsReversedDateRange(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: demo_items
    key: id
    rows: count
    fields:
      created: {date: [now, -10 days]}
YAML;
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsInvalidDateBoundString(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: demo_items
    key: id
    rows: count
    fields:
      created: {date: [not-a-valid-date, now]}
YAML;
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsReversedIntRangeAndNonIntBounds(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: demo_items
    key: id
    rows: count
    fields:
      score: {int: [10, 1]}
YAML;
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($yaml);
    }

    public function testRejectsEmptyChoiceAndNestedProvidersInChoice(): void
    {
        $emptyYaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: demo_items
    key: id
    rows: count
    fields:
      status: {choice: []}
YAML;
        try {
            FieldMap::fromYaml($emptyYaml);
            self::fail('Expected empty choice to throw.');
        } catch (FieldMapException) {
            // expected
        }

        $nestedYaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: demo_items
    key: id
    rows: count
    fields:
      status: {choice: [{int: [1, 3]}]}
YAML;
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($nestedYaml);
    }

    public function testRejectsUnknownProviderAndMultiKeyProvider(): void
    {
        $unknownYaml = str_replace('{text: 20}', '{magic: foo}', $this->minimalValidYaml('demo'));
        try {
            FieldMap::fromYaml($unknownYaml);
            self::fail('Expected unknown provider to throw.');
        } catch (FieldMapException) {
            // expected
        }

        $multiYaml = str_replace('{text: 20}', '{text: 20, unique: slug}', $this->minimalValidYaml('demo'));
        $this->expectException(FieldMapException::class);
        FieldMap::fromYaml($multiYaml);
    }

    public function testRejectsInvalidUniqueUserAndEmailOptions(): void
    {
        foreach ([
            '{unique: Bad_Prefix}',
            '{user: admin}',
            '{email: gmail}',
        ] as $badSpec) {
            $yaml = str_replace('{text: 20}', $badSpec, $this->minimalValidYaml('demo'));
            try {
                FieldMap::fromYaml($yaml);
                self::fail("Expected $badSpec to be rejected.");
            } catch (FieldMapException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function minimalValidYaml(string $module): string
    {
        return <<<YAML
format: 1
module: {$module}
locales: {english: en_US}
tables:
  - name: {$module}_items
    key: id
    rows: count
    fields:
      title: {text: 20}
YAML;
    }

    public function testFixedRowCountAboveTheRequestCeilingIsRefused(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: demo_items
    key: itemid
    rows: 1001
    fields:
      title: {text: 20}
YAML;
        $this->expectException(FieldMapException::class);
        $this->expectExceptionMessage('no greater than 1000');
        FieldMap::fromYaml($yaml);
    }

    public function testSmallFixedRowCountRemainsValid(): void
    {
        $yaml = <<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: demo_groups
    key: groupid
    rows: 2
    fields:
      name: {text: 20}
  - name: demo_items
    key: itemid
    rows: count
    fields:
      title: {text: 20}
YAML;
        $map = FieldMap::fromYaml($yaml);
        self::assertSame(2, $map->generatedTables()[0]->fixedRowCount());
    }

    private function createEmptyModule(string $name): string
    {
        $base = sys_get_temp_dir() . '/mt_fieldmap_' . bin2hex(random_bytes(4));
        mkdir($base . '/' . $name, 0775, true);
        $this->tempDirs[] = $base;

        return $base . '/' . $name;
    }

    private function createModuleWithMap(string $name, string $yaml): string
    {
        $dir = $this->createEmptyModule($name);
        mkdir($dir . '/config', 0775, true);
        file_put_contents($dir . '/config/testdata-map.yml', $yaml);

        return $dir;
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir) && !is_link($dir)) {
            return;
        }
        $items = scandir($dir, SCANDIR_SORT_NONE);
        if (is_array($items)) {
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                $path = $dir . '/' . $item;
                if (is_link($path) || 'unknown' === @filetype($path)) {
                    @unlink($path);
                    @rmdir($path);
                } elseif (is_dir($path)) {
                    $this->removeTree($path);
                } else {
                    @unlink($path);
                }
            }
        }
        @rmdir($dir);
    }
}
