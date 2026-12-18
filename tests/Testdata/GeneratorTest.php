<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Testdata;

use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Testdata\ColumnInfo;
use Xoops\ModuleTools\Testdata\EmailProvider;
use Xoops\ModuleTools\Testdata\FakerAvailability;
use Xoops\ModuleTools\Testdata\FieldMap;
use Xoops\ModuleTools\Testdata\FieldSpec;
use Xoops\ModuleTools\Testdata\GenerationMode;
use Xoops\ModuleTools\Testdata\GenerationRequest;
use Xoops\ModuleTools\Testdata\Generator;
use Xoops\ModuleTools\Testdata\GeneratorException;
use Xoops\ModuleTools\Testdata\TableSpec;

final class GeneratorTest extends TestCase
{
    public function testGeneratesPublisherWorkedExampleWithParentsBeforeChildrenAndAllValueKinds(): void
    {
        $writer = $this->createPublisherWriter('INNODB');
        $map = FieldMap::fromYaml($this->publisherWorkedExampleYaml());
        $generator = new Generator($writer);
        $now = new \DateTimeImmutable('2026-12-16 12:00:00', new \DateTimeZone('UTC'));

        $request = new GenerationRequest(
            module: 'publisher',
            count: 5,
            language: 'english',
            mode: GenerationMode::Add,
            seed: 275,
            actorUid: 42,
            referenceTime: $now,
        );

        $result = $generator->generate($map, $request);

        self::assertTrue($result->transactional);
        self::assertSame([], $result->warnings);
        self::assertSame([], $result->clearedTables);
        self::assertSame('en_US', $result->locale);
        self::assertSame(275, $result->seed);
        self::assertSame(['publisher_categories' => 2, 'publisher_items' => 5], $result->rowsInserted);
        self::assertSame(7, $result->totalRowsInserted());
        self::assertSame([1, 2], $result->insertedKeys['publisher_categories']);
        self::assertSame([1, 2, 3, 4, 5], $result->insertedKeys['publisher_items']);

        // Parents created before children
        $ops = $writer->operations();
        self::assertSame('BEGIN', $ops[0]);
        self::assertSame('INSERT:publisher_categories:1', $ops[1]);
        self::assertSame('INSERT:publisher_categories:2', $ops[2]);
        self::assertSame('INSERT:publisher_items:1', $ops[3]);
        self::assertSame('COMMIT', end($ops));

        $cats = $writer->rows('publisher_categories');
        self::assertCount(2, $cats);
        self::assertSame('category-1', $cats[0]['short_url']);
        self::assertSame('category-2', $cats[1]['short_url']);
        self::assertLessThanOrEqual(40, mb_strlen((string) $cats[0]['name'], 'UTF-8'));

        $items = $writer->rows('publisher_items');
        self::assertCount(5, $items);

        $minDate = strtotime('-365 days', $now->getTimestamp());
        $maxDate = $now->getTimestamp();
        $emails = [];
        foreach ($items as $idx => $item) {
            // {ref} cycles through [1, 2] in insertion order
            $expectedCat = ($idx % 2) + 1;
            self::assertSame($expectedCat, $item['categoryid']);
            self::assertSame(42, $item['uid']);
            self::assertSame(0, $item['dateexpire']);
            self::assertSame(2, $item['status']);
            self::assertSame(0, $item['dohtml']);
            self::assertSame(0, $item['notifypub']);
            self::assertGreaterThanOrEqual(1, $item['weight']);
            self::assertLessThanOrEqual(5, $item['weight']);
            self::assertContains($item['level'], ['low', 'medium', 'high']);
            self::assertGreaterThanOrEqual($minDate, $item['datesub']);
            self::assertLessThanOrEqual($maxDate, $item['datesub']);
            self::assertLessThanOrEqual(80, mb_strlen((string) $item['title'], 'UTF-8'));
            self::assertLessThanOrEqual(10, mb_strlen((string) $item['badge'], 'UTF-8'));
            self::assertNotSame('', $item['badge']);
            self::assertStringEndsWith('@' . EmailProvider::DOMAIN, (string) $item['contact_email']);
            $emails[] = $item['contact_email'];
            self::assertSame('article-' . ($idx + 1), $item['short_url']);
        }
        self::assertCount(5, array_unique($emails));
    }

    public function testSupportsArabicLocaleAndMinimumTenCharTextLimit(): void
    {
        $writer = $this->createPublisherWriter('INNODB');
        $map = FieldMap::fromYaml($this->publisherWorkedExampleYaml());
        $generator = new Generator($writer);
        $now = new \DateTimeImmutable('2026-12-16 12:00:00', new \DateTimeZone('UTC'));

        $result = $generator->generate($map, new GenerationRequest(
            module: 'publisher',
            count: 3,
            language: 'arabic',
            mode: GenerationMode::Add,
            seed: 275,
            actorUid: 7,
            referenceTime: $now,
        ));

        self::assertSame('ar_EG', $result->locale);
        self::assertCount(3, $writer->rows('publisher_items'));
        foreach ($writer->rows('publisher_items') as $item) {
            self::assertLessThanOrEqual(10, mb_strlen((string) $item['badge'], 'UTF-8'));
            self::assertNotSame('', $item['badge']);
        }
    }

    public function testAddModeFillsLowestUnusedUniqueIntegerAndAvoidsExistingEmails(): void
    {
        $writer = $this->createPublisherWriter('INNODB');
        $writer->seedRows('publisher_categories', [
            ['categoryid' => 10, 'name' => 'Existing 1', 'short_url' => 'category-1'],
            ['categoryid' => 11, 'name' => 'Existing 2', 'short_url' => 'category-3'],
        ]);
        $writer->seedRows('publisher_items', [
            [
                'itemid'        => 20,
                'categoryid'    => 10,
                'title'         => 'Existing item',
                'summary'       => 'Summary',
                'body'          => 'Body',
                'badge'         => 'Tag',
                'uid'           => 1,
                'datesub'       => 1700000000,
                'dateexpire'    => 0,
                'status'        => 2,
                'weight'        => 3,
                'level'         => 'low',
                'contact_email' => 'taken@example.invalid',
                'short_url'     => 'article-2',
                'dohtml'        => 0,
                'notifypub'     => 0,
            ],
        ]);

        $map = FieldMap::fromYaml($this->publisherWorkedExampleYaml());
        $generator = new Generator($writer);
        $now = new \DateTimeImmutable('2026-12-16 12:00:00', new \DateTimeZone('UTC'));

        $generator->generate($map, new GenerationRequest('publisher', 2, 'english', GenerationMode::Add, 99, 1, $now));

        $cats = $writer->rows('publisher_categories');
        // Existing category-1 & category-3 kept; lowest unused positive ints are 2 and 4.
        self::assertCount(4, $cats);
        self::assertSame('category-2', $cats[2]['short_url']);
        self::assertSame('category-4', $cats[3]['short_url']);

        $items = $writer->rows('publisher_items');
        // Existing article-2 kept; lowest unused positive ints are 1 and 3.
        self::assertCount(3, $items);
        self::assertSame('article-1', $items[1]['short_url']);
        self::assertSame('article-3', $items[2]['short_url']);
        self::assertSame(12, $items[1]['categoryid']);
        self::assertSame(13, $items[2]['categoryid']);
        $emails = [];
        foreach ([$items[1], $items[2]] as $item) {
            self::assertIsString($item['contact_email']);
            self::assertStringEndsWith('@' . EmailProvider::DOMAIN, $item['contact_email']);
            self::assertNotSame('taken@example.invalid', $item['contact_email']);
            self::assertNotContains($item['contact_email'], $emails);
            $emails[] = $item['contact_email'];
        }
    }

    public function testAddModeEmailReservationIsPerColumn(): void
    {
        $yaml = str_replace(
            'contact_email: {email: invalid}',
            "contact_email: {email: invalid}\n      alt_email: {email: invalid}",
            $this->publisherWorkedExampleYaml(),
        );
        $writer = $this->createPublisherWriter('INNODB');
        $columns = $writer->getTableColumns('publisher_items');
        $columns['contact_email'] = ColumnInfo::fromShowColumnsRow([
            'Field' => 'contact_email',
            'Type' => 'varchar(17)',
            'Null' => 'YES',
            'Default' => null,
            'Extra' => '',
        ]);
        $columns['alt_email'] = ColumnInfo::fromShowColumnsRow([
            'Field' => 'alt_email',
            'Type' => 'varchar(100)',
            'Null' => 'YES',
            'Default' => null,
            'Extra' => '',
        ]);
        $writer->defineTable('publisher_items', $columns, 'itemid', 'INNODB');

        $alphabet = '0123456789abcdefghijklmnopqrstuvwxyz';
        $rows = [];
        for ($i = 0; $i < 36; ++$i) {
            $rows[] = [
                'itemid' => $i + 1,
                'categoryid' => 1,
                'title' => 'Existing',
                'summary' => 'Summary',
                'body' => 'Body',
                'badge' => '',
                'uid' => 1,
                'datesub' => 1,
                'dateexpire' => 0,
                'status' => 1,
                'weight' => 1,
                'level' => 'low',
                'contact_email' => '',
                'alt_email' => $alphabet[$i] . '@example.invalid',
                'short_url' => 'article-' . ($i + 100),
                'dohtml' => 0,
                'notifypub' => 0,
            ];
        }
        $writer->seedRows('publisher_categories', [
            ['categoryid' => 1, 'name' => 'Existing', 'short_url' => 'category-1'],
        ]);
        $writer->seedRows('publisher_items', $rows);

        $now = new \DateTimeImmutable('2026-12-16 12:00:00', new \DateTimeZone('UTC'));
        (new Generator($writer))->generate(
            FieldMap::fromYaml($yaml),
            new GenerationRequest('publisher', 1, 'english', GenerationMode::Add, 7, 1, $now),
        );

        $fresh = $writer->rows('publisher_items')[36];
        self::assertIsString($fresh['contact_email']);
        self::assertMatchesRegularExpression('/^[0-9a-z]@example\.invalid$/', $fresh['contact_email']);
        self::assertNotSame($fresh['alt_email'], $fresh['contact_email']);
    }

    public function testReplaceModeClearsDependentsFirstClearsEmptyAndPreservesKeep(): void
    {
        $writer = $this->createPublisherWriter('INNODB');
        $writer->seedRows('publisher_categories', [['categoryid' => 1, 'name' => 'Old Cat', 'short_url' => 'category-1']]);
        $writer->seedRows('publisher_items', [['itemid' => 1, 'short_url' => 'article-1']]);
        $writer->seedRows('publisher_files', [['fileid' => 1, 'itemid' => 1]]);
        $writer->seedRows('publisher_rating', [['ratingid' => 1, 'itemid' => 1]]);
        $writer->seedRows('publisher_meta', [['metakey' => 'version', 'metavalue' => '2.0']]);
        $writer->seedRows('publisher_mimetypes', [['mime_id' => 1, 'mime_ext' => 'pdf']]);

        $map = FieldMap::fromYaml($this->publisherWorkedExampleYaml());
        $generator = new Generator($writer);

        self::assertSame(
            ['publisher_rating', 'publisher_files', 'publisher_items', 'publisher_categories'],
            $generator->affectedTablesForReplace($map),
        );

        $result = $generator->generate($map, new GenerationRequest('publisher', 2, 'english', GenerationMode::Replace, 123, 5));

        self::assertSame(
            ['publisher_rating', 'publisher_files', 'publisher_items', 'publisher_categories'],
            $result->clearedTables,
        );
        self::assertSame([], $writer->rows('publisher_files'));
        self::assertSame([], $writer->rows('publisher_rating'));
        self::assertCount(1, $writer->rows('publisher_meta'));
        self::assertCount(1, $writer->rows('publisher_mimetypes'));
        self::assertCount(2, $writer->rows('publisher_categories'));
        self::assertCount(2, $writer->rows('publisher_items'));
    }

    public function testIsRepeatableWithIdenticalSeedAndReferenceTimeAndGeneratesSeedWhenOmitted(): void
    {
        $map = FieldMap::fromYaml($this->publisherWorkedExampleYaml());
        $now = new \DateTimeImmutable('2026-12-16 12:00:00', new \DateTimeZone('UTC'));

        $w1 = $this->createPublisherWriter('INNODB');
        $w2 = $this->createPublisherWriter('INNODB');
        $r1 = (new Generator($w1))->generate($map, new GenerationRequest('publisher', 4, 'english', GenerationMode::Add, 777, 1, $now));
        $r2 = (new Generator($w2))->generate($map, new GenerationRequest('publisher', 4, 'english', GenerationMode::Add, 777, 1, $now));

        self::assertSame($w1->rows('publisher_categories'), $w2->rows('publisher_categories'));
        self::assertSame($w1->rows('publisher_items'), $w2->rows('publisher_items'));
        self::assertSame($r1->insertedKeys, $r2->insertedKeys);

        $wAuto = $this->createPublisherWriter('INNODB');
        $rAuto = (new Generator($wAuto))->generate($map, new GenerationRequest('publisher', 2, 'english', GenerationMode::Add, null, 1, $now));
        self::assertGreaterThanOrEqual(GenerationRequest::MIN_SEED, $rAuto->seed);
        self::assertLessThanOrEqual(GenerationRequest::MAX_SEED, $rAuto->seed);
    }

    public function testRejectsUnmappedLanguageAndLocaleLackingTextProviderWithoutWriting(): void
    {
        $yaml = str_replace(
            'locales: {english: en_US, arabic: ar_EG}',
            'locales: {english: en_US, british: en_GB}',
            $this->publisherWorkedExampleYaml(),
        );
        $map = FieldMap::fromYaml($yaml);
        $writer = $this->createPublisherWriter('INNODB');
        $generator = new Generator($writer);

        foreach (['french', 'british'] as $lang) {
            try {
                $generator->generate($map, new GenerationRequest('publisher', 1, $lang, GenerationMode::Add, 1, 1));
                self::fail("Expected language '$lang' to be rejected.");
            } catch (GeneratorException) {
                self::assertSame([], $writer->operations());
            }
        }
    }

    public function testRejectsWhenFakerCannotBeLoaded(): void
    {
        $writer = $this->createPublisherWriter('INNODB');
        $map = FieldMap::fromYaml($this->publisherWorkedExampleYaml());
        $absentFaker = new FakerAvailability(static fn (string $c): bool => false);
        $generator = new Generator($writer, null, $absentFaker);

        $this->expectException(GeneratorException::class);
        try {
            $generator->generate($map, new GenerationRequest('publisher', 1, 'english', GenerationMode::Add, 1, 1));
        } finally {
            self::assertSame([], $writer->operations());
        }
    }

    public function testRefusesBeforeAnyWriteWhenSchemaMismatchOccursInReplaceMode(): void
    {
        $writer = $this->createPublisherWriter('INNODB');
        $writer->seedRows('publisher_categories', [['categoryid' => 1, 'name' => 'Keep me', 'short_url' => 'category-1']]);
        $yaml = str_replace('weight: {int: [1, 5]}', 'weight: {int: [1, 999999]}', $this->publisherWorkedExampleYaml());
        $map = FieldMap::fromYaml($yaml);
        $generator = new Generator($writer);

        $this->expectException(GeneratorException::class);
        try {
            $generator->generate($map, new GenerationRequest('publisher', 1, 'english', GenerationMode::Replace, 1, 1));
        } finally {
            // Replace did NOT clear existing rows because validation ran before writes.
            self::assertCount(1, $writer->rows('publisher_categories'));
            self::assertSame([], $writer->operations());
        }
    }

    public function testReplaceRefusesANonIncrementingParentKeyBeforeClearing(): void
    {
        $writer = $this->createPublisherWriter('MYISAM');
        $columns = $writer->getTableColumns('publisher_categories');
        $columns['categoryid'] = ColumnInfo::fromShowColumnsRow(['Field' => 'categoryid', 'Type' => 'int']);
        $writer->defineTable('publisher_categories', $columns, 'categoryid', 'MYISAM');
        $this->expectException(GeneratorException::class);
        $this->expectExceptionMessage('auto-incrementing');
        try {
            (new Generator($writer))->generate(
                FieldMap::fromYaml($this->publisherWorkedExampleYaml()),
                new GenerationRequest('publisher', 1, 'english', GenerationMode::Replace),
            );
        } finally {
            self::assertSame([], $writer->operations());
        }
    }

    public function testStringProvidersRefuseIncompatibleColumnsBeforeReplace(): void
    {
        foreach (['contact_email' => 'int', 'short_url' => 'int', 'title' => "enum('a','b')"] as $field => $type) {
            $writer = $this->withItemColumn($field, $type);
            try {
                (new Generator($writer))->generate(
                    FieldMap::fromYaml($this->publisherWorkedExampleYaml()),
                    new GenerationRequest('publisher', 1, 'english', GenerationMode::Replace),
                );
                self::fail('Expected incompatible provider rejection.');
            } catch (GeneratorException $error) {
                self::assertStringContainsString("publisher_items.$field", $error->getMessage());
                self::assertSame([], $writer->operations());
            }
        }
    }

    private function withItemColumn(string $field, string $type): InMemoryRowWriter
    {
        $writer = $this->createPublisherWriter('MYISAM');
        $columns = $writer->getTableColumns('publisher_items');
        $columns[$field] = ColumnInfo::fromShowColumnsRow(['Field' => $field, 'Type' => $type]);
        $writer->defineTable('publisher_items', $columns, 'itemid', 'MYISAM');
        $writer->seedRows('publisher_items', [['itemid' => 1, 'short_url' => 'article-2']]);

        return $writer;
    }

    public function testNumericProvidersRefuseNonIntegerColumnsBeforeReplace(): void
    {
        $yaml = $this->publisherWorkedExampleYaml();
        $cases = [
            ['weight', "enum('1','2','5')", 'weight: {int: [1, 5]}', 'weight: {int: [1, 5]}'],
            ['weight', 'varchar(20)', 'weight: {int: [1, 5]}', 'weight: {int: [1, 5]}'],
            ['datesub', 'datetime', 'datesub: {date: [-365 days, now]}', 'datesub: {date: [-365 days, now]}'],
            ['datesub', 'date', 'datesub: {date: [-365 days, now]}', 'datesub: {date: [-365 days, now]}'],
            ['categoryid', 'varchar(20)', 'categoryid: {ref: publisher_categories.categoryid}', 'categoryid: {ref: publisher_categories.categoryid}'],
            ['uid', 'varchar(20)', 'uid: {user: current}', 'uid: {user: current}'],
        ];

        foreach ($cases as [$column, $sqlType, $search, $replace]) {
            $writer = $this->withItemColumn($column, $sqlType);
            try {
                (new Generator($writer))->generate(
                    FieldMap::fromYaml(str_replace($search, $replace, $yaml)),
                    new GenerationRequest('publisher', 1, 'english', GenerationMode::Replace),
                );
                self::fail("Expected numeric provider on $column ($sqlType) to be refused.");
            } catch (GeneratorException $error) {
                self::assertStringContainsString("publisher_items.$column", $error->getMessage());
                self::assertSame([], $writer->operations());
                self::assertCount(1, $writer->rows('publisher_items'));
            }
        }
    }

    public function testUniqueSequenceMustFitBeforeAnyWrite(): void
    {
        foreach ([GenerationMode::Replace, GenerationMode::Add] as $mode) {
            $writer = $this->withItemColumn('short_url', 'char(9)');
            $count = GenerationMode::Replace === $mode ? 10 : 9;
            try {
                (new Generator($writer))->generate(
                    FieldMap::fromYaml($this->publisherWorkedExampleYaml()),
                    new GenerationRequest('publisher', $count, 'english', $mode),
                );
                self::fail('article-10 cannot fit.');
            } catch (GeneratorException $error) {
                self::assertStringContainsString('publisher_items.short_url', $error->getMessage());
                self::assertSame([], $writer->operations());
                self::assertCount(1, $writer->rows('publisher_items'));
            }
        }
    }

    public function testExhaustedEmailsStopBeforeReplace(): void
    {
        $writer = $this->withItemColumn('contact_email', 'varchar(17)');
        $this->expectException(GeneratorException::class);
        $this->expectExceptionMessage('unique email');
        try {
            (new Generator($writer))->generate(
                FieldMap::fromYaml($this->publisherWorkedExampleYaml()),
                new GenerationRequest('publisher', 37, 'english', GenerationMode::Replace),
            );
        } finally {
            self::assertSame([], $writer->operations());
            self::assertCount(1, $writer->rows('publisher_items'));
        }
    }

    public function testTextUsesBytesAndVarcharUsesCharacters(): void
    {
        $literal = str_repeat('م', 128);
        self::assertTrue(ColumnInfo::fromShowColumnsRow(['Type' => 'varchar(128)'])->fitsValue($literal));
        $writer = $this->withItemColumn('summary', 'tinytext');
        $generator = new Generator($writer);
        $request = new GenerationRequest('publisher', 5, 'arabic', GenerationMode::Replace, 275);
        $yaml = $this->publisherWorkedExampleYaml();
        try {
            $generator->generate(FieldMap::fromYaml(str_replace('{text: 160}', $literal, $yaml)), $request);
            self::fail('A 256-byte literal cannot fit TINYTEXT.');
        } catch (GeneratorException $error) {
            self::assertStringContainsString('publisher_items.summary', $error->getMessage());
            self::assertSame([], $writer->operations());
        }

        $generator->generate(FieldMap::fromYaml($yaml), $request);
        foreach ($writer->rows('publisher_items') as $item) {
            self::assertLessThanOrEqual(255, strlen($item['summary']));
            self::assertTrue(mb_check_encoding($item['summary'], 'UTF-8'));
        }
    }

    public function testEnumValuesKeepTheirDeclaredCase(): void
    {
        $column = ColumnInfo::fromShowColumnsRow(['Type' => "ENUM('Draft','Published')"]);
        self::assertTrue($column->fitsValue('Draft'));
        self::assertFalse($column->fitsValue('draft'));
    }

    public function testDecimalLiteralsAndChoicesFitExactlyBeforeReplace(): void
    {
        $column = ColumnInfo::fromShowColumnsRow(['Type' => 'decimal(5,2) unsigned']);
        foreach ([0, '999.99', '00012.3400'] as $valid) {
            self::assertTrue($column->fitsValue($valid));
        }
        foreach ([-1, '1000.00', '0.001', '1e2', 0.1] as $invalid) {
            self::assertFalse($column->fitsValue($invalid));
        }
        $fraction = ColumnInfo::fromShowColumnsRow(['Type' => 'decimal(2,2)']);
        self::assertTrue($fraction->fitsValue('-0.99'));
        self::assertFalse($fraction->fitsValue(1));

        foreach (["'1000.00'", "{choice: ['1.25', '0.001']}", '{int: [1, 5]}'] as $provider) {
            $writer = $this->withItemColumn('weight', 'decimal(5,2)');
            $yaml = str_replace('weight: {int: [1, 5]}', 'weight: ' . $provider, $this->publisherWorkedExampleYaml());
            try {
                (new Generator($writer))->generate(
                    FieldMap::fromYaml($yaml),
                    new GenerationRequest('publisher', 1, 'english', GenerationMode::Replace),
                );
                self::fail('Expected DECIMAL refusal.');
            } catch (GeneratorException $error) {
                self::assertStringContainsString('publisher_items.weight', $error->getMessage());
                self::assertSame([], $writer->operations());
                self::assertCount(1, $writer->rows('publisher_items'));
            }
        }
    }

    public function testLongTextMaxLengthFitsPlatformInteger(): void
    {
        $column = ColumnInfo::fromShowColumnsRow(['Field' => 'body', 'Type' => 'longtext']);
        self::assertIsInt($column->maxLength);
        self::assertLessThanOrEqual(\PHP_INT_MAX, $column->maxLength);
        self::assertSame((int) \min(4294967295, \PHP_INT_MAX), $column->maxLength);
    }

    public function testConfirmedInnoDbCannotBecomeMyIsamBeforeReplace(): void
    {
        $writer = $this->createPublisherWriter('MYISAM');
        $this->expectException(GeneratorException::class);
        $this->expectExceptionMessage('storage engine changed');
        try {
            (new Generator($writer))->generate(
                FieldMap::fromYaml($this->publisherWorkedExampleYaml()),
                new GenerationRequest('publisher', 1, 'english', GenerationMode::Replace),
                [],
            );
        } finally {
            self::assertSame([], $writer->operations());
        }
    }

    public function testRollsBackInnoDbTransactionOnMidRunWriteFailure(): void
    {
        $writer = $this->createPublisherWriter('INNODB');
        $writer->seedRows('publisher_categories', [['categoryid' => 1, 'name' => 'Original', 'short_url' => 'category-1']]);
        $writer->failOnInsertNumber = 3; // Fails on 1st publisher_items insert after Replace clears
        $map = FieldMap::fromYaml($this->publisherWorkedExampleYaml());
        $generator = new Generator($writer);

        $this->expectException(GeneratorException::class);
        $this->expectExceptionMessage('rolled back');
        try {
            $generator->generate($map, new GenerationRequest('publisher', 3, 'english', GenerationMode::Replace, 5, 1));
        } finally {
            self::assertFalse($writer->inTransaction());
            self::assertCount(1, $writer->rows('publisher_categories'));
            self::assertSame('Original', $writer->rows('publisher_categories')[0]['name']);
        }
    }

    public function testNonTransactionalTablesWarnAndReportPartialWritesOnFailure(): void
    {
        $writer = $this->createPublisherWriter('MYISAM');
        $map = FieldMap::fromYaml($this->publisherWorkedExampleYaml());
        $generator = new Generator($writer);

        $result = $generator->generate($map, new GenerationRequest('publisher', 2, 'english', GenerationMode::Replace, 10, 1));
        self::assertFalse($result->transactional);
        self::assertCount(1, $result->warnings);
        self::assertStringContainsString('MYISAM', $result->warnings[0]);

        $writer2 = $this->createPublisherWriter('MYISAM');
        $writer2->failOnInsertNumber = 4; // Succeeds 2 categories + 1 item, fails on 2nd item
        $generator2 = new Generator($writer2);
        try {
            $generator2->generate($map, new GenerationRequest('publisher', 2, 'english', GenerationMode::Replace, 10, 1));
            self::fail('Expected partial write exception.');
        } catch (GeneratorException $error) {
            self::assertStringContainsString('could not be rolled back', $error->getMessage());
            self::assertStringContainsString('Inserted rows: 3', $error->getMessage());
            self::assertSame(
                ['publisher_rating', 'publisher_files', 'publisher_items', 'publisher_categories'],
                $error->clearedTables(),
            );
            self::assertSame(2, $error->rowsInserted()['publisher_categories']);
            self::assertSame(1, $error->rowsInserted()['publisher_items']);
        }
    }

    public function testRequestRejectsOutOfBoundsCountAndSeed(): void
    {
        foreach ([0, 1001] as $badCount) {
            try {
                new GenerationRequest('publisher', $badCount, 'english');
                self::fail("Expected count $badCount to fail.");
            } catch (GeneratorException) {
                $this->addToAssertionCount(1);
            }
        }

        foreach ([-1, 2147483648] as $badSeed) {
            try {
                new GenerationRequest('publisher', 1, 'english', GenerationMode::Add, $badSeed);
                self::fail("Expected seed $badSeed to fail.");
            } catch (GeneratorException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testDefaultFakerFactoryRemainsLazyWhenFakerIsAbsent(): void
    {
        $writer = $this->createPublisherWriter('INNODB');
        $map = FieldMap::fromYaml($this->publisherWorkedExampleYaml());
        $generator = new Generator(
            $writer,
            null,
            new FakerAvailability(static fn (): bool => false),
        );

        self::assertSame(['publisher_rating', 'publisher_files', 'publisher_items', 'publisher_categories'], $generator->affectedTablesForReplace($map));
        self::assertSame([], $generator->inspectNonTransactionalTables($map, GenerationMode::Add));

        $root = var_export(dirname(__DIR__, 2), true);
        $script = <<<PHP
<?php
require $root . '/src/Testdata/RowWriterInterface.php';
require $root . '/src/Testdata/ColumnInfo.php';
require $root . '/src/Testdata/FakerAvailability.php';
require $root . '/src/Testdata/Generator.php';
spl_autoload_register(static function (string \$class): void {
    throw new \\RuntimeException('Unexpected autoload: ' . \$class);
});
\$writer = new class implements \\Xoops\\ModuleTools\\Testdata\\RowWriterInterface {
    public function getStorageEngine(string \$t): ?string { return 'INNODB'; }
    public function assertNoDeleteCascade(string \$t): bool { return true; }
    public function getTableColumns(string \$t): array { return []; }
    public function availableValues(string \$t, string \$c, array \$values): array { return \$values; }
    public function beginTransaction(): void {}
    public function clearTable(string \$t): void {}
    public function insertRow(string \$t, array \$v): int { return 1; }
    public function commit(): void {}
    public function rollBack(): bool { return true; }
};
\$gen = new \\Xoops\\ModuleTools\\Testdata\\Generator(\$writer);
echo \$gen instanceof \\Xoops\\ModuleTools\\Testdata\\Generator ? 'OK' : 'FAIL';
PHP;
        $tmpScript = tempnam(sys_get_temp_dir(), 'mt_lazy_');
        self::assertNotFalse($tmpScript);
        file_put_contents($tmpScript, $script);
        $output = [];
        $code = 0;
        try {
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpScript) . ' 2>&1', $output, $code);
        } finally {
            @unlink($tmpScript);
        }

        self::assertSame(0, $code, implode("\n", $output));
        self::assertSame('OK', implode('', $output));

        $this->expectException(GeneratorException::class);
        $this->expectExceptionMessage('Faker Text provider is unavailable');
        $generator->generate($map, new GenerationRequest('publisher', 1, 'english', GenerationMode::Add, 1));
    }

    public function testGeneratorRefusesAnUnboundedFixedRowCountBeforeWriting(): void
    {
        $table = TableSpec::generated('items', 'itemid', false, 100000, [
            'short_url' => FieldSpec::unique('article'),
        ]);
        $map = (new \ReflectionClass(FieldMap::class))->newInstanceWithoutConstructor();
        $format = new \ReflectionProperty(FieldMap::class, 'format');
        $module = new \ReflectionProperty(FieldMap::class, 'module');
        $locales = new \ReflectionProperty(FieldMap::class, 'locales');
        $tables = new \ReflectionProperty(FieldMap::class, 'tables');
        $format->setValue($map, 1);
        $module->setValue($map, 'demo');
        $locales->setValue($map, ['english' => 'en_US']);
        $tables->setValue($map, [$table]);

        $writer = new InMemoryRowWriter();
        $writer->defineTable('items', [
            'itemid'    => ColumnInfo::fromShowColumnsRow(['Field' => 'itemid', 'Type' => 'int unsigned', 'Null' => 'NO', 'Default' => null, 'Extra' => 'auto_increment']),
            'short_url' => ColumnInfo::fromShowColumnsRow(['Field' => 'short_url', 'Type' => 'varchar(255)', 'Null' => 'YES', 'Default' => null, 'Extra' => '']),
        ], 'itemid', 'INNODB');

        $now = new \DateTimeImmutable('2026-12-16 12:00:00', new \DateTimeZone('UTC'));
        try {
            (new Generator($writer))->generate(
                $map,
                new GenerationRequest('demo', 1, 'english', GenerationMode::Replace, 1, 1, $now),
            );
            self::fail('Expected a fixed row count above the ceiling to be refused.');
        } catch (GeneratorException $error) {
            self::assertStringContainsString('must not exceed 1000', $error->getMessage());
            self::assertSame([], $writer->operations());
        }
    }

    public function testPlanningLimitIncludesFixedRowsAndBothReservedValueKinds(): void
    {
        $writer = $this->createPublisherWriter('MYISAM');
        $columns = $writer->getTableColumns('publisher_categories');
        $fields = 'short_url: {unique: category}';
        for ($i = 1; $i <= 8; ++$i) {
            $columns["slug$i"] = ColumnInfo::fromShowColumnsRow(['Field' => "slug$i", 'Type' => 'varchar(40)']);
            $fields .= "\n      slug$i: {unique: category}";
        }
        $columns['address'] = ColumnInfo::fromShowColumnsRow(['Field' => 'address', 'Type' => 'varchar(64)']);
        $fields .= "\n      address: {email: invalid}";
        $writer->defineTable('publisher_categories', $columns, 'categoryid', 'MYISAM');
        $yaml = str_replace(
            ['rows: 2', 'short_url: {unique: category}'],
            ['rows: 1000', $fields],
            $this->publisherWorkedExampleYaml(),
        );

        try {
            (new Generator($writer))->generate(
                FieldMap::fromYaml($yaml),
                new GenerationRequest('publisher', 1, 'english', GenerationMode::Replace),
            );
            self::fail('Expected the combined plan to be refused.');
        } catch (GeneratorException $error) {
            self::assertStringContainsString('10000 unique and email values', $error->getMessage());
            self::assertSame([], $writer->operations());
        }
    }

    public function testAddProbesBoundedBatchesAndSkipsSeededEmails(): void
    {
        $writer = new InMemoryRowWriter();
        $writer->defineTable('items', [
            'id' => ColumnInfo::fromShowColumnsRow(['Field' => 'id', 'Type' => 'int', 'Extra' => 'auto_increment']),
            'slug' => ColumnInfo::fromShowColumnsRow(['Field' => 'slug', 'Type' => 'varchar(64)']),
            'email' => ColumnInfo::fromShowColumnsRow(['Field' => 'email', 'Type' => 'varchar(64)']),
        ], 'id', 'MYISAM');
        $rows = [];
        for ($i = 1; $i <= 130; ++$i) {
            $rows[] = ['id' => $i, 'slug' => 'article-' . $i];
        }
        $writer->seedRows('items', $rows);
        $map = FieldMap::fromYaml(<<<'YAML'
format: 1
module: demo
locales: {english: en_US}
tables:
  - name: items
    key: id
    rows: count
    fields:
      slug: {unique: article}
      email: {email: invalid}
YAML);
        $request = new GenerationRequest('demo', 2, 'english', GenerationMode::Add, 275);
        $generator = new Generator($writer);
        $generator->generate($map, $request);
        $generator->generate($map, $request);

        $added = array_slice($writer->rows('items'), 130);
        self::assertSame(['article-131', 'article-132', 'article-133', 'article-134'], array_column($added, 'slug'));
        self::assertCount(4, array_unique(array_column($added, 'email')));
        self::assertSame(64, max($writer->candidateBatchSizes));

        $more = [];
        for ($i = 135; $i <= 10000; ++$i) {
            $more[] = ['id' => $i, 'slug' => 'article-' . $i];
        }
        $writer->seedRows('items', $more);
        $before = $writer->operations();
        try {
            $generator->generate($map, $request);
            self::fail('Expected a bounded search refusal.');
        } catch (GeneratorException $error) {
            self::assertStringContainsString('Candidate search limit', $error->getMessage());
            self::assertSame($before, $writer->operations());
        }
    }

    public function testUniqueReservationFollowsTheColumnCollation(): void
    {
        $yaml = $this->publisherWorkedExampleYaml();
        $now = new \DateTimeImmutable('2026-12-16 12:00:00', new \DateTimeZone('UTC'));
        $cases = [
            ['utf8mb4_general_ci', 'article-2'],
            ['utf8mb4_bin', 'article-1'],
            [null, 'article-1'],
        ];

        foreach ($cases as [$collation, $expected]) {
            $writer = $this->createPublisherWriter('INNODB');
            $columns = $writer->getTableColumns('publisher_items');
            $row = [
                'Field' => 'short_url',
                'Type' => 'varchar(255)',
                'Null' => 'NO',
                'Default' => null,
                'Extra' => '',
            ];
            if (null !== $collation) {
                $row['Collation'] = $collation;
            }
            $columns['short_url'] = ColumnInfo::fromShowColumnsRow($row);
            $writer->defineTable('publisher_items', $columns, 'itemid', 'INNODB');
            $writer->seedRows('publisher_categories', [
                ['categoryid' => 10, 'name' => 'Existing', 'short_url' => 'category-1'],
            ]);
            $writer->seedRows('publisher_items', [[
                'itemid' => 20,
                'categoryid' => 10,
                'title' => 'Existing item',
                'summary' => 'Summary',
                'body' => 'Body',
                'badge' => 'Tag',
                'uid' => 1,
                'datesub' => 1700000000,
                'dateexpire' => 0,
                'status' => 2,
                'weight' => 3,
                'level' => 'low',
                'contact_email' => 'kept@example.invalid',
                'short_url' => 'Article-1',
                'dohtml' => 0,
                'notifypub' => 0,
            ]]);

            (new Generator($writer))->generate(
                FieldMap::fromYaml($yaml),
                new GenerationRequest('publisher', 1, 'english', GenerationMode::Add, 99, 1, $now),
            );

            $items = $writer->rows('publisher_items');
            self::assertSame($expected, $items[1]['short_url'], $collation ?? 'unknown collation');
        }
    }

    private function publisherWorkedExampleYaml(): string
    {
        return <<<'YAML'
format: 1
module: publisher
locales: {english: en_US, arabic: ar_EG}
tables:
  - name: publisher_categories
    key: categoryid
    rows: 2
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
      badge: {text: 10}
      uid: {user: current}
      datesub: {date: [-365 days, now]}
      dateexpire: 0
      status: 2
      weight: {int: [1, 5]}
      level: {choice: ['low', 'medium', 'high']}
      contact_email: {email: invalid}
      short_url: {unique: article}
      dohtml: 0
      notifypub: 0
  - {name: publisher_files, rows: empty}
  - {name: publisher_rating, rows: empty}
  - {name: publisher_meta, rows: keep}
  - {name: publisher_mimetypes, rows: keep}
YAML;
    }

    private function createPublisherWriter(string $engine): InMemoryRowWriter
    {
        $writer = new InMemoryRowWriter();
        $writer->defineTable('publisher_categories', [
            'categoryid' => ColumnInfo::fromShowColumnsRow(['Field' => 'categoryid', 'Type' => 'int unsigned', 'Null' => 'NO', 'Default' => null, 'Extra' => 'auto_increment']),
            'name'       => ColumnInfo::fromShowColumnsRow(['Field' => 'name', 'Type' => 'varchar(255)', 'Null' => 'NO', 'Default' => null, 'Extra' => '']),
            'short_url'  => ColumnInfo::fromShowColumnsRow(['Field' => 'short_url', 'Type' => 'varchar(255)', 'Null' => 'NO', 'Default' => null, 'Extra' => '']),
        ], 'categoryid', $engine);

        $writer->defineTable('publisher_items', [
            'itemid'        => ColumnInfo::fromShowColumnsRow(['Field' => 'itemid', 'Type' => 'int unsigned', 'Null' => 'NO', 'Default' => null, 'Extra' => 'auto_increment']),
            'categoryid'    => ColumnInfo::fromShowColumnsRow(['Field' => 'categoryid', 'Type' => 'int unsigned', 'Null' => 'NO', 'Default' => '0', 'Extra' => '']),
            'title'         => ColumnInfo::fromShowColumnsRow(['Field' => 'title', 'Type' => 'varchar(255)', 'Null' => 'NO', 'Default' => null, 'Extra' => '']),
            'summary'       => ColumnInfo::fromShowColumnsRow(['Field' => 'summary', 'Type' => 'text', 'Null' => 'NO', 'Default' => null, 'Extra' => '']),
            'body'          => ColumnInfo::fromShowColumnsRow(['Field' => 'body', 'Type' => 'text', 'Null' => 'NO', 'Default' => null, 'Extra' => '']),
            'badge'         => ColumnInfo::fromShowColumnsRow(['Field' => 'badge', 'Type' => 'varchar(20)', 'Null' => 'NO', 'Default' => '', 'Extra' => '']),
            'uid'           => ColumnInfo::fromShowColumnsRow(['Field' => 'uid', 'Type' => 'int unsigned', 'Null' => 'NO', 'Default' => '0', 'Extra' => '']),
            'datesub'       => ColumnInfo::fromShowColumnsRow(['Field' => 'datesub', 'Type' => 'int unsigned', 'Null' => 'NO', 'Default' => '0', 'Extra' => '']),
            'dateexpire'    => ColumnInfo::fromShowColumnsRow(['Field' => 'dateexpire', 'Type' => 'int unsigned', 'Null' => 'NO', 'Default' => '0', 'Extra' => '']),
            'status'        => ColumnInfo::fromShowColumnsRow(['Field' => 'status', 'Type' => 'tinyint', 'Null' => 'NO', 'Default' => '1', 'Extra' => '']),
            'weight'        => ColumnInfo::fromShowColumnsRow(['Field' => 'weight', 'Type' => 'tinyint unsigned', 'Null' => 'NO', 'Default' => '1', 'Extra' => '']),
            'level'         => ColumnInfo::fromShowColumnsRow(['Field' => 'level', 'Type' => "enum('low','medium','high')", 'Null' => 'NO', 'Default' => 'low', 'Extra' => '']),
            'contact_email' => ColumnInfo::fromShowColumnsRow(['Field' => 'contact_email', 'Type' => 'varchar(100)', 'Null' => 'NO', 'Default' => '', 'Extra' => '']),
            'short_url'     => ColumnInfo::fromShowColumnsRow(['Field' => 'short_url', 'Type' => 'varchar(255)', 'Null' => 'NO', 'Default' => null, 'Extra' => '']),
            'dohtml'        => ColumnInfo::fromShowColumnsRow(['Field' => 'dohtml', 'Type' => 'tinyint(1)', 'Null' => 'NO', 'Default' => '0', 'Extra' => '']),
            'notifypub'     => ColumnInfo::fromShowColumnsRow(['Field' => 'notifypub', 'Type' => 'tinyint(1)', 'Null' => 'NO', 'Default' => '0', 'Extra' => '']),
        ], 'itemid', $engine);

        $writer->defineTable('publisher_files', [
            'fileid' => ColumnInfo::fromShowColumnsRow(['Field' => 'fileid', 'Type' => 'int unsigned', 'Null' => 'NO', 'Default' => null, 'Extra' => 'auto_increment']),
            'itemid' => ColumnInfo::fromShowColumnsRow(['Field' => 'itemid', 'Type' => 'int unsigned', 'Null' => 'NO', 'Default' => '0', 'Extra' => '']),
        ], 'fileid', $engine);

        $writer->defineTable('publisher_rating', [
            'ratingid' => ColumnInfo::fromShowColumnsRow(['Field' => 'ratingid', 'Type' => 'int unsigned', 'Null' => 'NO', 'Default' => null, 'Extra' => 'auto_increment']),
            'itemid'   => ColumnInfo::fromShowColumnsRow(['Field' => 'itemid', 'Type' => 'int unsigned', 'Null' => 'NO', 'Default' => '0', 'Extra' => '']),
        ], 'ratingid', $engine);

        $writer->defineTable('publisher_meta', [
            'metakey'   => ColumnInfo::fromShowColumnsRow(['Field' => 'metakey', 'Type' => 'varchar(50)', 'Null' => 'NO', 'Default' => null, 'Extra' => '']),
            'metavalue' => ColumnInfo::fromShowColumnsRow(['Field' => 'metavalue', 'Type' => 'varchar(255)', 'Null' => 'NO', 'Default' => null, 'Extra' => '']),
        ], null, $engine);

        $writer->defineTable('publisher_mimetypes', [
            'mime_id'  => ColumnInfo::fromShowColumnsRow(['Field' => 'mime_id', 'Type' => 'int unsigned', 'Null' => 'NO', 'Default' => null, 'Extra' => 'auto_increment']),
            'mime_ext' => ColumnInfo::fromShowColumnsRow(['Field' => 'mime_ext', 'Type' => 'varchar(10)', 'Null' => 'NO', 'Default' => null, 'Extra' => '']),
        ], 'mime_id', $engine);

        return $writer;
    }
}
