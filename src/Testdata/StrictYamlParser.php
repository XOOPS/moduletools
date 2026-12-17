<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Testdata;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Parses UTF-8 YAML strictly with plain mappings, lists, and scalars only.
 * Rejects duplicate keys, anchors, aliases, merge keys, YAML tags, and executable expressions.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */
final class StrictYamlParser
{
    public static function parse(string $yaml): mixed
    {
        if (!\mb_check_encoding($yaml, 'UTF-8') || \str_contains($yaml, "\0")) {
            throw new FieldMapException('Field map YAML must be valid UTF-8 without NUL bytes.');
        }

        $trimmed = \trim($yaml);
        if ('' === $trimmed) {
            throw new FieldMapException('Field map YAML must not be empty.');
        }

        self::rejectForbiddenSyntax($yaml);

        $flags = Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE | self::aliasFlag();
        try {
            $parsed = Yaml::parse($yaml, $flags);
        } catch (ParseException $error) {
            throw new FieldMapException('Invalid YAML in field map: ' . $error->getMessage(), 0, $error);
        }

        self::assertPlainData($parsed);

        return $parsed;
    }

    private static function rejectForbiddenSyntax(string $yaml): void
    {
        if (1 === \preg_match('/<\?(?:php|=|\s)/i', $yaml)) {
            throw new FieldMapException('Field map YAML must not contain PHP or executable code.');
        }

        $stripped = self::stripQuotedAndComments($yaml);

        if (1 === \preg_match('/(?:^|[\s,\[\{:])(?:&\S+|\*\S+)/', $stripped)) {
            throw new FieldMapException('Field map YAML must not use anchors or aliases.');
        }

        if (1 === \preg_match('/(?:^|[\s,\{])<<\s*:/', $stripped)) {
            throw new FieldMapException('Field map YAML must not use merge keys.');
        }

        if (1 === \preg_match('/(?:^|[\s,\[\{:])!!?\S+/', $stripped)) {
            throw new FieldMapException('Field map YAML must not use YAML tags.');
        }

        if (1 === \preg_match('/(?:^|:\s*|-\s*)@=/m', $stripped)) {
            throw new FieldMapException('Field map YAML must not contain expression syntax.');
        }
    }

    /**
     * Blank out single-quoted strings, double-quoted strings, and YAML comments so literal text
     * values do not trigger structural syntax rejections.
     */
    private static function stripQuotedAndComments(string $yaml): string
    {
        $out = '';
        $len = \strlen($yaml);
        $inSingle = false;
        $inDouble = false;
        $inComment = false;
        $canStartQuote = true;
        $atLineStart = true;

        for ($i = 0; $i < $len; ++$i) {
            $ch = $yaml[$i];
            if ($inComment) {
                if ("\n" === $ch || "\r" === $ch) {
                    $inComment = false;
                    $canStartQuote = true;
                    $atLineStart = true;
                    $out .= $ch;
                }
                continue;
            }
            if ($inSingle) {
                if ("'" === $ch) {
                    if ($i + 1 < $len && "'" === $yaml[$i + 1]) {
                        ++$i;
                        continue;
                    }
                    $inSingle = false;
                    $canStartQuote = false;
                    $out .= "'";
                }
                continue;
            }
            if ($inDouble) {
                if ('\\' === $ch && $i + 1 < $len) {
                    ++$i;
                    continue;
                }
                if ('"' === $ch) {
                    $inDouble = false;
                    $canStartQuote = false;
                    $out .= '"';
                }
                continue;
            }
            if ("\n" === $ch || "\r" === $ch) {
                $canStartQuote = true;
                $atLineStart = true;
                $out .= $ch;
                continue;
            }
            if (' ' === $ch || "\t" === $ch) {
                $out .= $ch;
                continue;
            }
            if ('#' === $ch && $atLineStart || ('#' === $ch && $i > 0 && (' ' === $yaml[$i - 1] || "\t" === $yaml[$i - 1]))) {
                $inComment = true;
                $atLineStart = false;
                continue;
            }
            if ("'" === $ch && $canStartQuote) {
                $inSingle = true;
                $canStartQuote = false;
                $atLineStart = false;
                $out .= "'";
                continue;
            }
            if ('"' === $ch && $canStartQuote) {
                $inDouble = true;
                $canStartQuote = false;
                $atLineStart = false;
                $out .= '"';
                continue;
            }
            if ('[' === $ch || '{' === $ch || ',' === $ch) {
                $canStartQuote = true;
                $atLineStart = false;
                $out .= $ch;
                continue;
            }
            $next = $i + 1 < $len ? $yaml[$i + 1] : '';
            $followedBySeparator = '' === $next || ' ' === $next || "\t" === $next || "\n" === $next || "\r" === $next;
            if (':' === $ch && $followedBySeparator) {
                $canStartQuote = true;
                $atLineStart = false;
                $out .= $ch;
                continue;
            }
            if (($atLineStart && ('-' === $ch || '?' === $ch)) && $followedBySeparator) {
                $canStartQuote = true;
                $atLineStart = false;
                $out .= $ch;
                continue;
            }
            $canStartQuote = false;
            $atLineStart = false;
            $out .= $ch;
        }

        return $out;
    }

    private static function assertPlainData(mixed $value): void
    {
        if (null === $value || \is_string($value) || \is_int($value) || \is_bool($value)) {
            return;
        }
        if (\is_float($value)) {
            if (!\is_finite($value)) {
                throw new FieldMapException('Field map YAML must not contain NaN or infinite floats.');
            }
            return;
        }
        if (\is_array($value)) {
            foreach ($value as $item) {
                self::assertPlainData($item);
            }
            return;
        }

        throw new FieldMapException('Field map YAML must contain only plain mappings, lists, and scalars.');
    }

    /**
     * Compatibility guard for Symfony YAML <6.4.40 / <7.4.12 under the ^6.0 || ^7.0 constraint;
     * rejectForbiddenSyntax() already blocks anchors and aliases before parsing.
     */
    private static function aliasFlag(): int
    {
        return \defined(Yaml::class . '::PARSE_EXCEPTION_ON_ALIAS')
            ? (int) \constant(Yaml::class . '::PARSE_EXCEPTION_ON_ALIAS')
            : 0;
    }
}
