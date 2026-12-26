<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Records\Fixture;

use Xoops\ModuleTools\Records\ModuleHelper;

final class Helper extends ModuleHelper
{
    public const DIRNAME = 'fixture';
    public const RECORDS = ['dish' => 'Dish', 'stray' => 'Stray'];
    public const PUBLIC_PAGES = ['Dish' => 'dish.php'];
}
