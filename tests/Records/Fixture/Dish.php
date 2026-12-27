<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Records\Fixture;

use Xoops\ModuleTools\Records\Field;
use Xoops\ModuleTools\Records\Record;

final class Dish extends Record
{
    public static function table(): string
    {
        return 'fixture_dish';
    }

    public static function key(): string
    {
        return 'id';
    }

    public static function titleField(): string
    {
        return 'name';
    }

    public static function label(): string
    {
        return 'Dish';
    }

    public static function fields(): array
    {
        return [
            'name' => new Field('name', 'text', 'Name', role: 'title'),
            'secret' => new Field('secret', 'number', 'Changed', role: 'created', public: false),
            'published' => new Field('published', 'time', 'Published', role: 'published'),
            'hits' => new Field('hits', 'number', 'Read', role: 'counter'),
        ];
    }
}
