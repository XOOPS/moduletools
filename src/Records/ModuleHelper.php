<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Records;

use Xoops\ModuleTools\Internal\PackageLanguage;
use Xoops\ModuleTools\Internal\Records\Rights;
use Xoops\ModuleTools\Internal\Records\Tags;

/**
 * The centre of a module whose tables are described by {@see Record} classes.
 *
 * A module extends this class once, as `XoopsModules\<Dirname>\Helper`, and
 * names its records in the constants. Classes of the records and their
 * handlers lie beside it.
 *
 * Needs XOOPS 2.8.0 and XMF 1.6.0.
 */
abstract class ModuleHelper extends \Xmf\Module\Helper
{
    /** Folder of the module. */
    public const DIRNAME = '';

    /** @var array<string, string> class of the records by administration page */
    public const RECORDS = [];

    /** @var array<string, string> public page by class; a class without one is for the administration only */
    public const PUBLIC_PAGES = [];

    /** @var list<string> classes that only connect two others */
    public const LINK_TABLES = [];

    /** @var list<string> classes of which each member reads and changes only the own records */
    public const PERSONAL = [];

    /** Class that visitors may comment on; empty for none. */
    public const COMMENTED = '';

    /** @var list<string> classes whose records can have tags of the module Tag */
    public const TAGGED = [];

    /** @var array<string, list<int|string>> groups that may read the records of a new module, by class */
    public const FIRST_READERS = [];

    /** @var array<string, RecordHandler> */
    private array $recordHandlers = [];

    final public function __construct()
    {
        parent::__construct(static::DIRNAME);
        self::loadTexts();
        $this->loadLanguage('common');
        if (is_file($this->path('locale/en/own.php'))) {
            $this->loadLanguage('own');
        }
    }

    /** One helper for each module. */
    final public static function getInstance(): static
    {
        /** @var array<class-string, static> $instances */
        static $instances = [];

        return $instances[static::class] ??= new static();
    }

    /** Texts that all modules share, such as "Saved." and "Permissions". */
    public static function loadTexts(): void
    {
        PackageLanguage::load('records', PackageLanguage::siteLanguage());
    }

    /**
     * The language files of a module may return arrays, which only the core can read yet.
     *
     * @param string $name name of the file without extension
     */
    public function loadLanguage($name): bool
    {
        return (bool) xoops_loadLanguage($name, $this->dirname());
    }

    /** @return class-string<Record> */
    public static function className(string $record): string
    {
        $class = self::space() . $record;
        if (!in_array($record, static::RECORDS, true) || !is_subclass_of($class, Record::class)) {
            throw new \InvalidArgumentException("There are no records of the type {$record}.");
        }

        return $class;
    }

    /**
     * XMF looks for handlers without a namespace, so the module finds its own.
     *
     * @param string $name class of the records, such as "Recipe"
     */
    public function getHandler($name): RecordHandler
    {
        if (!isset($this->recordHandlers[$name])) {
            $class = self::className($name) . 'Handler';
            if (!is_subclass_of($class, RecordHandler::class)) {
                throw new \LogicException($class . ' has to extend ' . RecordHandler::class . '.');
            }
            $this->recordHandlers[$name] = new $class(\XoopsDatabaseFactory::getDatabaseConnection());
        }

        return $this->recordHandlers[$name];
    }

    /**
     * Whether this visitor may do something with the records of a table. A rule
     * for a single user comes first, then the rights of the groups. Webmasters
     * and administrators of the module may always do everything.
     *
     * @param string $right view, submit, edit or delete
     */
    public function allows(string $right, string $record): bool
    {
        return Rights::allow($this, $right, $record);
    }

    /**
     * Answers the module Tag, which asks `include/plugin.tag.php` about the records of a tag.
     *
     * @param array<int, array<int, mixed>> $items by number of the table and of the record
     * @return bool whether this visitor may see any of them
     */
    public function describeTagged(array &$items): bool
    {
        return Tags::describe($this, $items);
    }

    /** Removes the tags of records that do not exist any more. */
    public function cleanTags(): bool
    {
        return Tags::clean($this);
    }

    /** To be called when the module was installed: gives the first rights. */
    public function installed(\XoopsModule $module): void
    {
        Rights::grantDefaults($this, (int) $module->getVar('mid'));
    }

    /**
     * To be called when the module was updated: adds the tables and columns
     * that sql/mysql.sql has and the database does not. What a person has to
     * decide is listed on the page of the update.
     *
     * @param array<string, array<string, list<string>>> $formerly earlier names of columns, by table and column
     * @return bool false when something is left to do
     */
    public function updated(\XoopsModule $module, array $formerly = []): bool
    {
        $update = new TableUpdate(\XoopsDatabaseFactory::getDatabaseConnection());
        $file = $this->path('sql/mysql.sql');
        $sql = is_readable($file) ? (string) file_get_contents($file) : '';
        if ($sql === '') {
            $module->setErrors(htmlspecialchars(sprintf(_CO_MTOOLS_RECORD_TABLE_FAILED, 'sql/mysql.sql'), ENT_QUOTES));

            return false;
        }
        $update->run($sql, $formerly);
        $id = (int) $module->getVar('mid');
        $isFirst = Rights::areMissing($this, $id);
        Rights::grantDefaults($this, $id, $isFirst ? null : $update->created());
        if ($isFirst) {
            $module->setErrors(_CO_MTOOLS_RECORD_RIGHTS_FIRST);
        }
        foreach ($update->messages() as $message) {
            $module->setErrors($message);
        }

        // What only this module knows, such as values that moved from one column to another.
        $own = [self::space() . 'Own\\AfterUpdate', 'run'];
        if ($update->isComplete() && is_callable($own)) {
            $own($module);
        }

        return $update->isComplete();
    }

    /** To be called when the module was uninstalled: removes the rules for single users. */
    public function uninstalled(\XoopsModule $module): void
    {
        Rights::forget((int) $module->getVar('mid'));
    }

    private static function space(): string
    {
        return substr(static::class, 0, (int) strrpos(static::class, '\\') + 1);
    }
}
