<?php

declare(strict_types=1);

/**
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

/**
 * @copyright    2000-2026 XOOPS Project (https://xoops.org/)
 * @license      GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author       XOOPS Development Team
 */
namespace Xoops\Helpers\Tests;

use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Integration\XoopsCollection;

final class CollectionExportTest extends TestCase
{
    public function testPreservesKeysAndValueTypes(): void
    {
        $values = ['id' => 7, 'none' => null, 'label' => '<tag>', 'empty' => [], 'flag' => false];
        self::assertSame($values, (new XoopsCollection($values))->toArray());
        self::assertSame([], (new XoopsCollection([]))->toArray());
        $object = new class {
            public function getValues(): array
            {
                return ['id' => 42];
            }
        };
        self::assertSame([['id' => 42], ['x' => 1]], (new XoopsCollection([$object, (object) ['x' => 1]]))->toArray());
    }
}
