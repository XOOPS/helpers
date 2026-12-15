<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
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
