<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Admin\Export;

/**
 * Through the public API: render() writes the columns in the order of the
 * $fields list it was given. render() ends the process, so each case runs in a child.
 *
 * @category  Test
 * @package   ModuleTools
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversClass(Export::class)]
final class ExportRenderTest extends TestCase
{
    /** @return list<string> the CSV lines without the byte order mark */
    private static function render(array|false $fields, array $methods = [], bool $oldSetter = false): array
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/fixtures/export-render.php', json_encode($fields), json_encode($methods), $oldSetter ? 'old' : 'new'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $err);
        self::assertStringStartsWith("\xEF\xBB\xBF", $out);

        return explode("\n", trim(substr($out, 3)));
    }

    #[Test]
    public function theFieldsListGivesTheColumnOrder(): void
    {
        self::assertSame(['created,title', '2026-11-25,Hello'], self::render(['created', 'title']));
    }

    #[Test]
    public function withoutAFieldsListEveryFieldIsWrittenInObjectOrder(): void
    {
        self::assertSame(['id,title,body,created', '7,Hello,Text,2026-11-25'], self::render(false));
    }

    #[Test]
    public function mappedColumnUsesItsMethodAndOtherColumnKeepsItsStoredValue(): void
    {
        $lines = self::render(['title', 'created'], ['title' => 'formattedTitle']);
        self::assertCount(2, $lines);
        self::assertSame(['title', 'created'], str_getcsv($lines[0], escape: ''));
        self::assertSame(['Formatted, Hello', '2026-11-25'], str_getcsv($lines[1], escape: ''));
    }

    /** The package folder and the autoloader the child must load, below a temporary root. */
    public static function installLayouts(): iterable
    {
        yield 'Composer project' => ['vendor/xoops/moduletools', 'vendor/autoload.php'];
        yield 'XOOPS xoops_lib/local' => ['xoops_lib/local/moduletools', 'xoops_lib/vendor/autoload.php'];
    }

    #[Test]
    #[DataProvider('installLayouts')]
    public function anInstalledPackagesChildLoadsTheAutoloaderOfItsInstallation(string $package, string $autoloader): void
    {
        // The package without a vendor/ of its own.
        $project = sys_get_temp_dir() . '/mt-nested-' . bin2hex(random_bytes(6));
        $fixtures = $project . '/' . $package . '/tests/fixtures';
        mkdir($fixtures, 0777, true);
        is_dir(dirname($project . '/' . $autoloader)) || mkdir(dirname($project . '/' . $autoloader), 0777, true);
        try {
            copy(__DIR__ . '/fixtures/export-render.php', $fixtures . '/export-render.php');
            file_put_contents($project . '/' . $autoloader, "<?php echo 'project autoloader'; exit(0);\n");
            $process = proc_open([PHP_BINARY, $fixtures . '/export-render.php', 'false'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            self::assertIsResource($process);
            $out = (string) stream_get_contents($pipes[1]);
            $err = (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            self::assertSame(0, proc_close($process), $err);
            self::assertSame('project autoloader', $out);
        } finally {
            \Xoops\Helpers\Utility\Filesystem::deleteDirectory($project);
        }
    }

    #[Test]
    public function theOldSetterIgnoresEntriesForColumnsNotExportedAndNonStringMethods(): void
    {
        $map = ['title' => 'formattedTitle', 'body' => 'formattedTitle', 'missing' => 'formattedTitle', 'created' => 5];
        $lines = self::render(['title', 'created'], $map, true);
        self::assertCount(2, $lines);
        self::assertSame(['title', 'created'], str_getcsv($lines[0], escape: ''));
        self::assertSame(['Formatted, Hello', '2026-11-25'], str_getcsv($lines[1], escape: ''));
    }
}
