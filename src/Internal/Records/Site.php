<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal\Records;

/**
 * The few things that pages and records take from the running site.
 *
 * @internal
 */
final class Site
{
    /** @legacy-global-accessor */
    public static function user(): ?\XoopsUser
    {
        $user = $GLOBALS['xoopsUser'] ?? null;

        return $user instanceof \XoopsUser ? $user : null;
    }

    /** Number of the member who is signed in; 0 for a guest. */
    public static function userId(): int
    {
        return (int) self::user()?->getVar('uid');
    }

    /**
     * Hours between the time of this person and UTC.
     *
     * @legacy-global-accessor
     */
    public static function timeZone(): float
    {
        return (float) (self::user()?->getVar('timezone_offset') ?? $GLOBALS['xoopsConfig']['default_TZ'] ?? 0);
    }

    /**
     * What is wrong with the token of a sent form; empty when it is valid.
     *
     * @legacy-global-accessor
     */
    public static function tokenError(): string
    {
        $security = $GLOBALS['xoopsSecurity'];

        return $security->check() ? '' : ((string) implode('<br>', $security->getErrors()) ?: _NOPERM);
    }

    /** @legacy-global-accessor */
    public static function addStylesheet(string $url): void
    {
        $GLOBALS['xoTheme']->addStylesheet($url);
    }
}
