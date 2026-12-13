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
use Xoops\Helpers\Provider\XoopsCacheAdapter;
use Xoops\Helpers\Service\Cache;
use Xoops\Helpers\Utility\Filesystem;
use Xoops\Helpers\Utility\Str;

/**
 * Cache::remember() with an adapter subclass, XoopsCollection::pluckVar() without a key
 * field, Filesystem::resolveDirWithin() for the root, and Str::limitBytes() with a negative
 * byte count.
 */
final class CacheCollectionAndLimitTest extends TestCase
{
    #[Test]
    public function rememberHonorsTheAdapterSubclassPresenceCheck(): void
    {
        $adapter = $this->getMockBuilder(XoopsCacheAdapter::class)->onlyMethods(['has', 'get', 'set'])->getMock();
        $adapter->expects(self::exactly(2))->method('has')->willReturnMap([['miss', false], ['hit', true]]);
        $adapter->expects(self::once())->method('get')->with('hit')->willReturn(false);
        $adapter->expects(self::once())->method('set')->with('miss', 'fresh', 60)->willReturn(true);
        Cache::use($adapter);
        try {
            self::assertSame('fresh', Cache::remember('miss', 60, static fn () => 'fresh'));
            self::assertFalse(Cache::remember('hit', 60, static fn () => self::fail('Recomputed a hit')));
        } finally {
            Cache::reset();
        }
    }

    #[Test]
    public function aSubclassThatOverridesOnlyGetIsReadOnce(): void
    {
        // The entry expires right after the first read.
        $adapter = new class extends XoopsCacheAdapter {
            public int $reads = 0;

            public function get(string $key): mixed
            {
                return ++$this->reads === 1 ? 'first' : null;
            }
        };
        Cache::use($adapter);
        try {
            self::assertSame('first', Cache::remember('key', 60, static fn () => self::fail('Recomputed a hit')));
            self::assertSame(1, $adapter->reads);
        } finally {
            Cache::reset();
        }
        $adapter->reads = 0;
        self::assertSame(['found' => true, 'value' => 'first'], $adapter->lookup('key'));
        self::assertSame(['found' => false, 'value' => null], $adapter->lookup('key'));
        self::assertSame(2, $adapter->reads);
    }

    #[Test]
    public function anEntryThatExpiresBetweenPresenceAndReadIsAMiss(): void
    {
        $adapter = new class extends XoopsCacheAdapter {
            /** @var array<string, list<bool>> has() answers per key, in order */
            public array $present = ['expired' => [true, false], 'null' => [true, true]];

            public function has(string $key): bool
            {
                return array_shift($this->present[$key]) ?? false;
            }

            public function get(string $key): mixed
            {
                return null;
            }
        };
        self::assertSame(['found' => false, 'value' => null], $adapter->lookup('expired'));
        self::assertSame(['found' => true, 'value' => null], $adapter->lookup('null'), 'a stored null is still found');
    }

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
