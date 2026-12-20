<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Common;

use Xmf\Request;
use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\ModuleTools\Internal\PathContainment;

/** The upload directories declared by a module, with the shared admin actions. */
final class ConfiguredUploadFolders
{
    /** @var list<string> */
    private array $paths = [];

    public function __construct(string $moduleRoot)
    {
        if (!is_file($moduleRoot . '/config/config.php')) {
            return;
        }
        $root = rtrim(XOOPS_UPLOAD_PATH, '/\\');
        foreach ((new Configurator($moduleRoot))->uploadFolders as $path) {
            if (
                is_string($path)
                && PathContainment::isSafePath($path)
                && strcasecmp(rtrim($path, '/\\'), $root) !== 0
                && PathContainment::isInside($path, $root)
                && PathContainment::isAllowedPath($path, $root)
            ) {
                $this->paths[] = $path;
            }
        }
    }

    public function handle(): void
    {
        $op = Request::getString('op', '', 'POST');
        if (!in_array($op, ['mtools_createdir', 'mtools_setdirperm'], true)) {
            return;
        }

        $path = Request::getString('path', '', 'POST');
        $mode = Request::getString('mode', '', 'POST');
        if (!in_array($path, $this->paths, true) || PathContainment::normalizeMode($mode) !== self::mode()) {
            redirect_header('index.php', 2, _NOPERM);
            return;
        }

        DirectoryChecker::handleRequest('index.php', XOOPS_UPLOAD_PATH);
    }

    public function render(): string
    {
        if ($this->paths === []) {
            return '';
        }

        $html = '<fieldset class="xo-admin-upload-folders"><legend>'
            . HtmlBuilder::escape(defined('_AM_SYSTEM_UPLOAD_PATH') ? (string) constant('_AM_SYSTEM_UPLOAD_PATH') : 'Upload folders')
            . '</legend><ul>';
        foreach (array_unique($this->paths) as $path) {
            $html .= '<li>' . DirectoryChecker::getDirectoryStatus($path, self::mode(), 'index.php') . '</li>';
        }

        return $html . '</ul></fieldset>';
    }

    private static function mode(): int
    {
        // PHP exposes writable or read-only attributes on Windows, with no POSIX group/mode split.
        return PHP_OS_FAMILY === 'Windows' ? 0777 : 0755;
    }
}
