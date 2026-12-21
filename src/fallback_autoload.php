<?php

declare(strict_types=1);

// Stock XOOPS can retain an authoritative Composer map from an older bundle
// when administrators replace only the ModuleTools directory.
spl_autoload_register(static function (string $class): void {
    $prefix = 'Xoops\\ModuleTools\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    if (1 !== preg_match('/\A[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*\z/', $relative)) {
        return;
    }

    $root = (realpath(__DIR__) ?: __DIR__) . DIRECTORY_SEPARATOR;
    $file = realpath($root . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php');
    if (false !== $file && str_starts_with($file, $root) && is_file($file)) {
        require_once $file;
    }
}, prepend: false);
