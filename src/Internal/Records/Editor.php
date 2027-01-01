<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal\Records;

use Xoops\ModuleTools\Common\StandardConfig;
use Xoops\ModuleTools\Records\Field;
use Xoops\ModuleTools\Records\Record;

/**
 * The editor for long texts: one for the administration and one for members,
 * as the preferences "editorAdmin" and "editorUser" of the module say.
 *
 * @internal
 */
final class Editor
{
    /** A text that an editor for HTML has written begins and ends with a tag. */
    private const HTML = '~^<(p|h[1-6]|ul|ol|div|table|blockquote|figure|pre|hr)\b.*>$~isD';

    public static function element(Field $field, Record $record, bool $isAdmin): ?\XoopsFormElement
    {
        $name = (string) $record::helper()->getConfig($isAdmin ? 'editorAdmin' : 'editorUser', '');
        if ($name === '' || $name === StandardConfig::SITE) {
            $name = (string) \xoops_getModuleOption('general_editor', 'system');
        }
        \xoops_load('XoopsEditorHandler');
        // An editor that is not there any more: the element of ModuleTools stays.
        if (!isset(\XoopsEditorHandler::getInstance()->getList()[$name])) {
            return null;
        }

        return new \XoopsFormEditor($field->label, $field->name, [
            'editor' => $name,
            'name' => $field->name,
            'value' => $record->getVar($field->name, 'e'),
            'rows' => 12,
            'cols' => 60,
            'width' => '100%',
            'height' => '400px',
        ]);
    }

    public static function isHtml(string $text): bool
    {
        return preg_match(self::HTML, trim($text)) === 1;
    }
}
