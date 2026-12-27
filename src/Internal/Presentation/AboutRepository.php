<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal\Presentation;

/** @internal */
final class AboutRepository
{
    /** @param array<string, mixed> $metadata */
    public static function url(array $metadata, string $dirname): string
    {
        if (array_key_exists('module_github_repository', $metadata)) {
            $repository = $metadata['module_github_repository'];
            return is_string($repository) && self::valid($repository) ? 'https://github.com/' . $repository : '';
        }
        // All modules of the project are in one organization. An author who works elsewhere names the repository.
        $repository = 'XoopsModules/' . $dirname;
        if (!self::valid($repository) || !class_exists(\XoopsCache::class)) {
            return '';
        }

        $key = 'moduletools_about_' . hash('sha256', XOOPS_URL . '|' . strtolower($repository));
        $status = \XoopsCache::read($key);
        if (!in_array($status, ['found', 'missing', 'failed'], true)) {
            $status = self::lookup($repository, 2000);
            \XoopsCache::write($key, $status, (match ($status) {
                'found' => 30, 'missing' => 7, default => 1,
            }) * 86400);
        }

        return $status === 'found' ? 'https://github.com/' . $repository : '';
    }

    private static function valid(string $repository): bool
    {
        return preg_match('/\A[A-Za-z0-9](?:[A-Za-z0-9-]{0,37}[A-Za-z0-9])?\/(?!\.{1,2}\z)[A-Za-z0-9_.-]{1,100}\z/', $repository) === 1;
    }

    private static function lookup(string $repository, int $timeout): string
    {
        if (!function_exists('curl_init')) {
            return 'failed';
        }
        $handle = curl_init('https://api.github.com/repos/' . $repository);
        if ($handle === false) {
            return 'failed';
        }
        curl_setopt_array($handle, [
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => $timeout,
            CURLOPT_CONNECTTIMEOUT_MS => $timeout,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_USERAGENT => 'XOOPS ModuleTools',
        ]);
        $status = curl_exec($handle) === false ? 0 : curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        return self::state($status);
    }

    /** GitHub forwards the address of a repository that has a new owner or name, so the link still works. */
    private static function state(int $status): string
    {
        return match ($status) {
            200, 301, 302, 307, 308 => 'found', 404 => 'missing', default => 'failed',
        };
    }
}
