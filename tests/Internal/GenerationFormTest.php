<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Internal;

use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Internal\GenerationForm;
use Xoops\ModuleTools\Internal\SampleDataStore;
use Xoops\ModuleTools\Testdata\FieldMap;
use Xoops\ModuleTools\Testdata\GenerationMode;
use Xoops\ModuleTools\Testdata\GenerationRequest;

/**
 * @category  Test
 * @package   ModuleTools
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class GenerationFormTest extends TestCase
{
    private const MAP = <<<'YAML'
format: 1
module: example
locales: {english: en_US, unsupported: zz_ZZ}
tables:
  - name: example_items
    key: id
    rows: count
    fields:
      title: {text: 40}
YAML;

    private const INPUT = ['count' => '5', 'language' => 'english', 'mode' => 'replace', 'seed' => '0'];

    private function form(string $yaml = self::MAP): GenerationForm
    {
        $security = new class {
            private array $tokens = [];

            public function createToken(int $timeout, string $scope): string
            {
                return $this->tokens[$scope] = 'test-token';
            }

            public function check(bool $clear, string $token, string $scope): bool
            {
                if (($this->tokens[$scope] ?? null) !== $token) {
                    return false;
                }
                unset($this->tokens[$scope]);
                return true;
            }
        };
        return new GenerationForm(FieldMap::fromYaml($yaml), $security, 12);
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testGenerationErrorKeepsPlainLanguageText(): void
    {
        $message = "Can't generate & verify";
        define('_CO_MTOOLS_GENERATE_NO_TEXT', $message);
        $form = $this->form();
        self::assertStringContainsString('Can&#039;t generate &amp; verify', $form->render());
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        $form->request(['language' => 'unsupported'] + self::INPUT);
    }

    public function testUnsupportedLanguagesStayVisibleAndAreRefusedOnSubmit(): void
    {
        $form = $this->form();
        $html = $form->render();
        self::assertStringContainsString('value="english">english', $html);
        self::assertStringContainsString('value="unsupported" disabled', $html);
        self::assertStringContainsString('no text generator for this language', $html);
        self::assertStringContainsString('value="add" checked', $html);
        self::assertStringContainsString('<button type="submit" disabled', $this->form(str_replace('en_US', 'zz_ZZ', self::MAP))->render());
        $this->expectException(\InvalidArgumentException::class);
        $form->request(['language' => 'unsupported'] + self::INPUT);
    }

    public function testReplaceRequiresItsOwnOneTimeTokenBoundToTheSelection(): void
    {
        $form = $this->form();
        $form->render();
        $post = ['XOOPS_TOKEN_REQUEST' => 'test-token'];
        $form->checkToken($post);
        $request = $form->request(self::INPUT);
        self::assertSame(12, $request->actorUid);
        self::assertSame(0, $request->seed);
        $tables = ['example_items'];
        $engines = ['example_items' => 'MYISAM'];
        $html = $form->confirm($request, $tables, $engines, $post);
        self::assertStringContainsString('example_items', $html);
        self::assertStringContainsString('cannot be rolled back', $html);
        $post['confirm'] = '1';
        foreach (['', 'invalid', 'test-token'] as $token) {
            $input = 'test-token' === $token ? ['count' => '9'] + self::INPUT : self::INPUT;
            try {
                $form->confirm($form->request($input), $tables, $engines, ['XOOPS_TOKEN_REQUEST' => $token] + $post);
                self::fail('An invalid or changed confirmation must fail.');
            } catch (\RuntimeException $error) {
                self::assertStringContainsString('expired', $error->getMessage());
            }
        }
        self::assertNull($form->confirm($request, $tables, $engines, $post));
        $this->expectException(\RuntimeException::class);
        $form->confirm($request, $tables, $engines, $post);
    }

    public function testMalformedFieldsNeverBecomeDefaults(): void
    {
        $form = $this->form();
        self::assertSame(2, substr_count($form->render(), 'inputmode="numeric" pattern="[0-9]+"'));
        self::assertSame(0, $form->request(self::INPUT)->seed);
        foreach ([['count' => '1e2'], ['seed' => '1e2'], ['mode' => 'reset'], ['count' => '5abc'], ['count' => []], ['seed' => '1.2'], ['language' => []]] as $change) {
            try {
                $form->request($change + self::INPUT);
                self::fail('Malformed request accepted.');
            } catch (\InvalidArgumentException $error) {
                self::assertNotSame('', $error->getMessage());
            }
        }
        $add = $form->request(['seed' => '', 'mode' => 'add'] + self::INPUT);
        self::assertSame(GenerationMode::Add, $add->mode);
        self::assertNull($add->seed);
    }

    public function testBusyModuleAndCascadingForeignKeyStopBeforeWrites(): void
    {
        $db = new class {
            public bool $busy = true;
            public bool $catalogVisible = true;
            public int $releases = 0;

            public function prefix(string $table): string
            {
                return 'xo_' . $table;
            }

            public function getServerVersion(): string
            {
                return '8.4';
            }

            public function quote(string $value): string
            {
                return "'" . $value . "'";
            }

            public function query(string $sql): string
            {
                return $sql;
            }

            public function fetchArray(string $sql): array
            {
                if (str_contains($sql, ' AS already_held')) {
                    return ['already_held' => 0];
                }
                if (str_contains($sql, 'GET_LOCK')) {
                    return ['sample_lock' => (int) !$this->busy];
                }
                if (str_contains($sql, 'RELEASE_LOCK')) {
                    ++$this->releases;
                    return ['sample_lock' => 1];
                }
                if (str_contains($sql, 'SELECT ENGINE')) {
                    return ['ENGINE' => 'InnoDB'];
                }
                if (!$this->catalogVisible) {
                    return ['child_name' => null];
                }
                return ['parent_name' => 'fixture/example_items', 'child_name' => 'fixture/child'];
            }

            public function freeRecordSet(string $sql): void
            {
            }
        };
        $store = new SampleDataStore($db, 12, ['example_items']);
        $map = FieldMap::fromYaml(self::MAP);
        foreach (['lock the module', 'fixture/child'] as $expected) {
            try {
                $store->generate($map, new GenerationRequest('example', 5, 'english', GenerationMode::Replace));
                self::fail('Unsafe generation was accepted.');
            } catch (\RuntimeException $error) {
                self::assertStringContainsString($expected, $error->getMessage());
            }
            self::assertSame((int) !$db->busy, $db->releases);
            $db->busy = false;
        }

        $db->catalogVisible = false;
        foreach ([false, true] as $confirmed) {
            try {
                if ($confirmed) {
                    $store->generate($map, new GenerationRequest('example', 5, 'english', GenerationMode::Replace));
                } else {
                    $store->checkReplacement($map, []);
                }
                self::fail('Filtered metadata cannot prove the absence of cascades.');
            } catch (\RuntimeException $error) {
                self::assertStringContainsString('PROCESS', $error->getMessage());
            }
        }
        self::assertSame(2, $db->releases);
    }
}
