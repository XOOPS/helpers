<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Provider\ApcuCache;
use Xoops\Helpers\Provider\XoopsCacheAdapter;

/**
 * Native cases load XoopsCache in child processes so APCu remains testable.
 */
final class XoopsCacheAdapterTest extends TestCase
{
    public function testApcuFlushOnlyDeletesKeysWithTheLiteralPrefix(): void
    {
        if (!function_exists('apcu_enabled') || !apcu_enabled()) {
            self::markTestSkipped('Requires APCu with apc.enable_cli=1.');
        }
        self::assertFalse(class_exists('XoopsCache', false));
        $id = bin2hex(random_bytes(8));
        $prefix = $id . 'site.1~';
        $similar = $id . 'siteX1~one';
        $embedded = 'other-' . $prefix . 'one';
        $cache = new XoopsCacheAdapter($prefix);
        $direct = new ApcuCache($prefix);

        try {
            self::assertTrue($cache->set('one', 1));
            self::assertSame(1, $direct->get('one'));
            self::assertTrue($direct->set('two', 2));
            self::assertSame(2, $cache->get('two'));
            self::assertTrue(apcu_store($similar, 3));
            self::assertTrue(apcu_store($embedded, 4));

            self::assertTrue($cache->flush());
            self::assertFalse(apcu_exists($prefix . 'one'));
            self::assertFalse(apcu_exists($prefix . 'two'));
            foreach ([new ApcuCache(''), new XoopsCacheAdapter('')] as $unscoped) {
                self::assertFalse($unscoped->has($similar));
                self::assertNull($unscoped->get($similar));
                self::assertFalse($unscoped->set($similar, 'changed'));
                self::assertFalse($unscoped->forget($similar));
                self::assertFalse($unscoped->flush());
            }
            self::assertSame(3, apcu_fetch($similar));
            self::assertSame(4, apcu_fetch($embedded));
        } finally {
            apcu_delete([$prefix . 'one', $prefix . 'two', $similar, $embedded]);
        }
    }

    private static function nativeKey(string $key): string
    {
        return 'xmf2_' . hash('sha256', serialize(['xmf_', $key]));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNativeBranchRoutesEveryOperationThroughXoopsCache(): void
    {
        require_once dirname(__DIR__, 2) . '/fixtures/XoopsCache.php';

        $cache = new XoopsCacheAdapter();

        \XoopsCache::$store['xmf_a'] = 'xmf1:' . base64_encode(serialize('legacy'));
        self::assertFalse($cache->has('a'));
        self::assertTrue($cache->set('a', 'one'));
        self::assertTrue($cache->set('b', 'two'));
        self::assertSame('one', $cache->get('a'));
        self::assertArrayHasKey(self::nativeKey('a'), \XoopsCache::$store);

        self::assertTrue($cache->forget('a'));
        self::assertNull($cache->get('a'));

        self::assertArrayHasKey('xmf_a', \XoopsCache::$store);
        self::assertTrue($cache->flush());
        self::assertSame([], \XoopsCache::$store);
        self::assertNull($cache->get('b'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNativeBranchReturnsValuesWithTheirTypes(): void
    {
        require_once dirname(__DIR__, 2) . '/fixtures/XoopsCache.php';

        $cache = new XoopsCacheAdapter();
        $value = ['n' => 5, 'f' => 1.5, 'b' => true, 'off' => false, 'nil' => null, 'path' => 'C:\dir\file'];

        self::assertTrue($cache->set('typed', $value));
        self::assertSame($value, $cache->get('typed'));
        self::assertTrue($cache->has('typed'));

        self::assertTrue($cache->set('int', 0));
        self::assertSame(0, $cache->get('int'));
        self::assertTrue($cache->set('false', false));
        self::assertFalse($cache->get('false'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNativeBranchTreatsForeignOrDamagedEntriesAsMisses(): void
    {
        require_once dirname(__DIR__, 2) . '/fixtures/XoopsCache.php';

        $cache = new XoopsCacheAdapter();

        // The array shape written by 1.1.1 and earlier.
        \XoopsCache::$store[self::nativeKey('old')] = ['__xmf_hit' => true, 'value' => 'v'];
        \XoopsCache::$store[self::nativeKey('other')] = 'plain string';
        \XoopsCache::$store[self::nativeKey('damaged')] = 'xmf1:%%%';
        \XoopsCache::$store[self::nativeKey('garbled')] = 'xmf1:' . base64_encode('a:1:{i:0;s:9:"short";}');
        // unserialize() warns but still returns PHP_INT_MAX here, on every supported PHP.
        \XoopsCache::$store[self::nativeKey('overflow')] = 'xmf1:' . base64_encode('i:999999999999999999999999;');
        \XoopsCache::$store[self::nativeKey('empty')] = 'xmf1:';
        \XoopsCache::$store[self::nativeKey('object')] = 'xmf1:' . base64_encode(serialize(new \ArrayObject([1])));

        self::assertNull($cache->get('old'));
        self::assertNull($cache->get('other'));
        self::assertNull($cache->get('damaged'));
        self::assertNull($cache->get('garbled'));
        self::assertNull($cache->get('overflow'));
        self::assertNull($cache->get('empty'));
        self::assertInstanceOf(\__PHP_Incomplete_Class::class, $cache->get('object'));
    }
}
