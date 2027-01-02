# Records: pages, forms and rights from a description of the tables

Since 1.13.0 (API 1.10.0). For modules on XOOPS 2.8.0 with XMF 1.6.0 or later. The public API may still change until XOOPS 2.8.0 final.

A module describes each table once, in a class. `Xoops\ModuleTools\Records` then gives it:

- administration pages: overview, lists with filters, forms, deletion, reviews, permissions
- public pages: overview, lists, one record with everything that links to it, forms for members
- checks before saving: required, length, range, pattern, fixed values, existing links, order of two dates
- rights to view, submit, edit and delete, for groups and for single users
- an update that adds new tables, columns and indexes, and takes the values of renamed columns along

ModuleCreator writes such modules. They can be written by hand as well.

## The smallest module

`class/Helper.php` names the records and their pages:

```php
namespace XoopsModules\Kitchen;

final class Helper extends \Xoops\ModuleTools\Records\ModuleHelper
{
    public const DIRNAME = 'kitchen';
    public const RECORDS = ['recipe' => 'Recipe'];           // page in admin/ => class
    public const PUBLIC_PAGES = ['Recipe' => 'recipe.php'];  // class => page
    public const FIRST_READERS = ['Recipe' => [XOOPS_GROUP_ADMIN, XOOPS_GROUP_USERS, XOOPS_GROUP_ANONYMOUS]];
}
```

`class/Recipe.php` describes the table, and `class/RecipeHandler.php` finds and saves its records:

```php
namespace XoopsModules\Kitchen;

use Xoops\ModuleTools\Records\{Field, Record, RecordHandler};

final class Recipe extends Record
{
    public static function table(): string { return 'kitchen_recipe'; }
    public static function key(): string { return 'id'; }
    public static function titleField(): string { return 'name'; }
    public static function label(): string { return _CO_KITCHEN_RECIPE; }

    public static function fields(): array
    {
        return [
            'name' => new Field('name', 'text', _CO_KITCHEN_NAME, role: 'title', required: true, length: 100),
            'steps' => new Field('steps', 'longtext', _CO_KITCHEN_STEPS, role: 'text'),
        ];
    }
}

final class RecipeHandler extends RecordHandler
{
    public function __construct(\XoopsDatabase $db)
    {
        parent::__construct($db, Recipe::class);
    }
}
```

A page is then three lines:

```php
$page = new \Xoops\ModuleTools\Records\PublicPage(Helper::getInstance());
$GLOBALS['xoopsOption']['template_main'] = $page->records('Recipe');
require XOOPS_ROOT_PATH . '/header.php';
$page->show($GLOBALS['xoopsTpl']);
```

The templates belong to the module: `<dirname>_index.tpl`, `_list`, `_show`, `_form`, `_delete`, `_own` and `_menu`.
They get one variable with the name of the module folder.

## Pictures

A field with the role `image` lets people choose: a file from the computer, an address on the web, or the image manager of
the core. The column holds the name of an uploaded file, a whole address, or an address on this site that begins with `/`.
`Record::fileUrl()` makes the address for a page from all three. A copy from the web is only taken from public addresses,
up to 5 MB, and only when it is a JPEG, PNG, GIF or WebP file.

## Preferences that Records knows

`StandardConfig::append($modversion, 'kitchen', ['displaySampleButton', 'editorAdmin', 'editorUser', 'usetag', 'adminTheme'])`

| Name | What it does |
|---|---|
| `displaySampleButton` | sample data on the start page of the administration |
| `editorAdmin`, `editorUser` | editor for long texts; `site` for the one of the site (System, "general editor") |
| `usetag` | a field for tags in the classes of `TAGGED`, when the module Tag is active |
| `adminTheme` | another admin theme for the pages of this module; `site` for the one of the site |

## Tags

`Helper::TAGGED` names the classes whose records can have tags. The module Tag asks `include/plugin.tag.php`:

```php
function kitchen_tag_iteminfo(array &$items): bool
{
    return Helper::getInstance()->describeTagged($items);
}

function kitchen_tag_synchronization(int $mid): bool
{
    return Helper::getInstance()->cleanTags();
}
```

It gets only records that the visitor may see.

## Rules of your own

What no description can say goes into `class/Own/<Record>Rules.php`, a class that extends `Records\Rules`.
Replace only the methods you need: `check()` refuses, `lock()` lets people save one after the other, `saved()` and
`deleted()` react, `page()` and `list()` add to the public pages, `control()` and `posted()` bring an own form element.

## Install, update, uninstall

```php
Helper::getInstance()->installed($module);    // first rights
Helper::getInstance()->updated($module);      // compares the database with sql/mysql.sql
Helper::getInstance()->uninstalled($module);  // rules for single users
```

Steps of your own after an update: a class `Own\AfterUpdate` with a static method `run(\XoopsModule $module)`. It runs after
each complete update, so it has to leave alone what it has done already.

`Records\TableUpdate` can be used alone by any module. It never deletes a column, and it reports what a person has to decide.
It compares the type of a column and whether it may be empty. It does not compare defaults and the columns of an index.

## Texts

Texts that all modules share, such as "Saved.", are in `resources/language/english/records.php`. A language pack translates
them once in `language/<language>/moduletools/records.php`. Labels of tables and fields stay in the module.

## What is public API

The classes in `Xoops\ModuleTools\Records`. Everything in `Internal\Records` may change.
