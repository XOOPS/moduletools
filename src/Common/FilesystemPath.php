<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Common;

use Xoops\ModuleTools\Internal\PathContainment;

/** Local filesystem checks for paths used by module administrators. */
final class FilesystemPath
{
    /** Check path syntax before passing a local path to filesystem functions. */
    public static function isSafe(string $path): bool
    {
        return PathContainment::isSafePath($path);
    }

    /** Check lexical and resolved containment, including the base directory itself. */
    public static function isWithin(string $path, string $base): bool
    {
        return self::isSafe($base)
            && PathContainment::isInside($path, $base)
            && PathContainment::isAllowedPath($path, $base);
    }

    /** Detect a symbolic link or a Windows directory junction at the given path. */
    public static function isLink(string $path): bool
    {
        return self::isSafe($path) && PathContainment::isLink($path);
    }
}
