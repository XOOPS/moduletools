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
        if (!self::valid('XoopsModules27x/' . $dirname) || !class_exists(\XoopsCache::class)) {
            return '';
        }

        $deadline = hrtime(true) + 2_000_000_000;
        $asked = false;
        foreach (['XoopsModules27x', 'XoopsModules25x', 'XoopsModules'] as $organization) {
            $repository = $organization . '/' . $dirname;
            $key = 'moduletools_about_' . hash('sha256', XOOPS_URL . '|' . strtolower($repository));
            $status = \XoopsCache::read($key);
            if (!in_array($status, ['found', 'missing', 'failed'], true)) {
                $remaining = (int) floor(($deadline - hrtime(true)) / 1_000_000);
                if ($remaining <= 0) {
                    return '';
                }
                $status = self::lookup($repository, $remaining);
                if ($status === 'failed' && $asked) {
                    // The answers before took a part of the time. They are stored, so the next visit has all of it.
                    return '';
                }
                $asked = true;
                \XoopsCache::write($key, $status, (match ($status) {
                    'found' => 30, 'missing' => 7, default => 1,
                }) * 86400);
            }
            if ($status === 'found') {
                return 'https://github.com/' . $repository;
            }
            if ($status === 'failed') {
                return '';
            }
        }
        return '';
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
