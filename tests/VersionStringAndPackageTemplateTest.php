<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Internal\Presentation\PackageTemplate;
use Xoops\ModuleTools\Internal\VersionString;

/**
 * Version normalization and the choice of a package template, in cases the other tests do not
 * cover.
 *
 * @category  Test
 * @package   ModuleTools
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class VersionStringAndPackageTemplateTest extends TestCase
{
    /** The pre-release part is dropped only when it ends the string. */
    #[Test]
    public function aPreReleasePartIsDroppedOnlyAtTheEnd(): void
    {
        self::assertSame('1.4.0', VersionString::normalize('1.4.0-RC1'));
        self::assertSame('1.0-rc1-hotfix', VersionString::normalize('1.0-rc1-hotfix'));
    }

    /** A template object without templateExists() gets the package's own template. */
    #[Test]
    public function withoutTemplateExistsThePackageTemplateIsUsed(): void
    {
        $resolved = PackageTemplate::resolve(new \stdClass(), 'mymodule_nav.tpl', 'nav.tpl');

        self::assertStringStartsWith('file:', $resolved);
        self::assertStringEndsWith('/resources/templates/nav.tpl', $resolved);
    }
}
