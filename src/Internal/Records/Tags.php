<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal\Records;

use Xmf\Request;
use Xoops\ModuleTools\Records\ModuleHelper;
use Xoops\ModuleTools\Records\Record;

/**
 * Tags of records, kept by the module Tag. Without that module, or when the
 * preference "usetag" is off, nothing of this is visible.
 *
 * @internal
 */
final class Tags
{
    public const FIELD = 'record_tags';

    private const LENGTH = 64;

    /** Whether the records of this table have tags on this site. */
    public static function areOn(ModuleHelper $helper, string $record): bool
    {
        return in_array($record, $helper::TAGGED, true) && (int) $helper->getConfig('usetag', 0) === 1 && self::isInstalled();
    }

    private static function isInstalled(): bool
    {
        static $isInstalled = null;
        if ($isInstalled === null) {
            $modules = xoops_getHandler('module');
            $module = $modules instanceof \XoopsModuleHandler ? $modules->getByDirname('tag') : false;
            $loader = XOOPS_ROOT_PATH . '/modules/tag/preloads/autoloader.php';
            $isInstalled = $module instanceof \XoopsModule && (int) $module->getVar('isactive') === 1 && is_file($loader);
            if ($isInstalled) {
                require_once $loader;
                $isInstalled = class_exists(\XoopsModules\Tag\TagHandler::class);
            }
        }

        return $isInstalled;
    }

    /** The module Tag tells the tables of a module apart by this number. */
    public static function table(string $record): int
    {
        return crc32($record) & 0x7FFFFFFF;
    }

    public static function element(Record $record): ?\XoopsFormElement
    {
        if (!self::areOn($record::helper(), $record::shortName())) {
            return null;
        }
        $isSent = Request::hasVar(self::FIELD, 'POST');
        $text = $isSent ? Request::getString(self::FIELD, '', 'POST') : implode(', ', $record->isNew() ? [] : self::of($record));
        // Tag takes a number for the number of a record, and it does not escape the text.
        $text = is_numeric(trim($text)) ? trim($text) . ',' : $text;

        return new \XoopsModules\Tag\Form\FormTag(self::FIELD, 60, 255, htmlspecialchars($text, ENT_QUOTES));
    }

    /** Saves the tags of a form that had the field. */
    public static function save(Record $record): void
    {
        if (!Request::hasVar(self::FIELD, 'POST') || !self::areOn($record::helper(), $record::shortName())) {
            return;
        }
        $tags = \XoopsModules\Tag\Utility::parseTag(Request::getString(self::FIELD, '', 'POST'));
        $tags = array_map(static fn (string $tag): string => mb_substr(trim($tag), 0, self::LENGTH), $tags);
        self::store($record, array_values(array_unique(array_filter($tags, static fn (string $tag): bool => $tag !== ''))));
    }

    /** Called when a record was deleted; also when the preference is off now. */
    public static function forget(Record $record): void
    {
        if (in_array($record::shortName(), $record::helper()::TAGGED, true) && self::isInstalled()) {
            self::store($record, []);
        }
    }

    /** Safe HTML: links to the pages of the tags. */
    public static function links(Record $record): string
    {
        $tags = self::areOn($record::helper(), $record::shortName()) ? self::of($record) : [];

        return $tags === [] ? '' : implode(', ', (new \XoopsModules\Tag\Tagbar())->getTagbar($tags)['tags'] ?? []);
    }

    /** @return list<string> */
    public static function of(Record $record): array
    {
        return array_values(array_map(strval(...), self::handler()->getByItem($record->id(), self::module($record::helper()), self::table($record::shortName()))));
    }

    /** @param list<string> $tags */
    private static function store(Record $record, array $tags): void
    {
        self::handler()->updateByItem($tags, $record->id(), self::module($record::helper()), self::table($record::shortName()));
    }

    /**
     * Fills in what Tag asks about records: only those that this visitor may see.
     *
     * @param array<int, array<int, mixed>> $items by number of the table and of the record
     */
    public static function describe(ModuleHelper $helper, array &$items): bool
    {
        $isFound = false;
        foreach ($helper::TAGGED as $name) {
            $table = self::table($name);
            $handler = $helper->getHandler($name);
            // A class without a public page is for the administration only.
            if (!isset($items[$table], $helper::PUBLIC_PAGES[$name]) || !self::areOn($helper, $name) || !$handler->isOpen()) {
                continue;
            }
            $criteria = $handler->visible();
            $criteria->add(new \Criteria($handler->keyName, array_map(intval(...), array_keys($items[$table])), 'IN'));
            foreach ($handler->getObjects($criteria) as $record) {
                $owner = $record::publicRole('owner');
                $date = $record::publicRole('published', 'created');
                $items[$table][$record->id()] = [
                    'title' => htmlspecialchars($record->name(), ENT_QUOTES),
                    'uid' => $owner === null ? 0 : (int) $record->getVar($owner->name, 'n'),
                    'link' => substr($record::pageUrl($record->id()), strlen($helper->url(''))),
                    'time' => $date === null || $date->type !== 'time' ? 0 : (int) $record->getVar($date->name, 'n'),
                    'tags' => self::of($record),
                    'content' => htmlspecialchars(mb_strimwidth($record->card()['text'], 0, 300, '…'), ENT_QUOTES),
                ];
                $isFound = true;
            }
        }

        return $isFound;
    }

    /** Removes tags of records that do not exist any more. */
    public static function clean(ModuleHelper $helper): bool
    {
        if (!self::isInstalled()) {
            return false;
        }
        $links = \XoopsModules\Tag\Helper::getInstance()->getHandler('Link');
        $isDone = true;
        foreach ($helper::TAGGED as $name) {
            $handler = $helper->getHandler($name);
            $isDone = $handler->db->exec(sprintf(
                'DELETE FROM `%s` WHERE `tag_modid` = %d AND `tag_catid` = %d AND `tag_itemid` NOT IN (SELECT `%s` FROM `%s`)',
                $links->table,
                self::module($helper),
                self::table($name),
                $handler->keyName,
                $handler->table,
            )) !== false && $isDone;
        }

        return $isDone;
    }

    private static function module(ModuleHelper $helper): int
    {
        return (int) $helper->getModule()->getVar('mid');
    }

    private static function handler(): \XoopsModules\Tag\TagHandler
    {
        $handler = \XoopsModules\Tag\Helper::getInstance()->getHandler('Tag');
        assert($handler instanceof \XoopsModules\Tag\TagHandler);

        return $handler;
    }
}
