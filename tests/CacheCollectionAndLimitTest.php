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

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Integration\XoopsCollection;
use Xoops\Helpers\Utility\Filesystem;
use Xoops\Helpers\Utility\Str;

/**
 * Cache::remember() with an adapter subclass, XoopsCollection::pluckVar() without a key
 * field, Filesystem::resolveDirWithin() for the root, and Str::limitBytes() with a negative
 * byte count.
 */
final class CacheCollectionAndLimitTest extends TestCase
{
    /** As released: without a key field the result is numbered from 0. */
    #[Test]
    public function pluckVarWithoutAKeyFieldNumbersFromZero(): void
    {
        self::assertSame([0 => 'item'], (new XoopsCollection([9 => ['name' => 'item']]))->pluckVar('name')->all());
    }

    /** An empty relative path or `.` names the root, so `resolveDirWithin()` returns the root's real path. */
    #[Test]
    public function resolveDirWithinAnswersTheRootForAnEmptyOrDotPath(): void
    {
        $root = (string) realpath(__DIR__);
        self::assertSame($root, Filesystem::resolveDirWithin(__DIR__, ''));
        self::assertSame($root, Filesystem::resolveDirWithin(__DIR__, '.'));
    }

    /** A negative `$bytes` throws \InvalidArgumentException. */
    #[Test]
    public function limitBytesRejectsANegativeByteCount(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Str::limitBytes('abcdef', -1);
    }
}
