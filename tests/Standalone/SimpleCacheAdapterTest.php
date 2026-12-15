<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Tests\Standalone;

use DateInterval;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;
use Xoops\Helpers\Provider\ApcuCache;
use Xoops\Helpers\Provider\ArrayCache;
use Xoops\Helpers\Psr\SimpleCacheAdapter;

final class SimpleCacheAdapterTest extends TestCase
{
    public static function stores(): iterable
    {
        yield 'array' => [false];
        if (ApcuCache::available()) {
            yield 'APCu' => [true];
        }
    }

    private function cache(bool $apcu): CacheInterface
    {
        return new SimpleCacheAdapter($apcu ? new ApcuCache(bin2hex(random_bytes(8)) . '_') : new ArrayCache());
    }

    /** @dataProvider stores */
    #[DataProvider('stores')]
    public function testTypesBulkOperationsAndClearScope(bool $apcu): void
    {
        $cache = $this->cache($apcu);
        $other = $this->cache($apcu);
        try {
            $object = (object) ['at' => new \DateTimeImmutable('@123')];
            self::assertTrue($other->set('a.b', 'other'));
            self::assertSame('miss', $cache->get('a.b', 'miss'));
            $values = ['a.b' => null, 'a_b' => false, 'A.b' => 2, 'zero' => 0.0, 'text' => '0'];
            self::assertTrue($cache->setMultiple((static function () use ($values) {
                yield from $values;
            })()));
            self::assertTrue($cache->has('a.b'));
            self::assertNull($cache->get('a.b', 'miss'));
            self::assertFalse($cache->get('a_b', 'miss'));
            $keys = new \ArrayIterator([...array_keys($values), 'missing']);
            self::assertSame($values + ['missing' => 'miss'], $cache->getMultiple($keys, 'miss'));
            $long = str_repeat('Z', 64);
            self::assertTrue($cache->set($long, $object));
            self::assertEquals($object, $cache->get($long));
            self::assertTrue($cache->setMultiple((static function () use ($object) {
                yield '123' => [$object];
            })()));
            self::assertEquals([$object], $cache->get('123'));
            self::assertTrue($cache->deleteMultiple((static function () {
                yield 'a.b';
                yield 'a_b';
            })()));
            self::assertFalse($cache->has('a.b'));
            self::assertFalse($cache->has('a_b'));
            self::assertTrue($cache->delete('missing'));
            self::assertTrue($cache->clear());
            self::assertFalse($cache->has($long));
            self::assertSame('other', $other->get('a.b'));
        } finally {
            $cache->clear();
            $other->clear();
        }
    }

    /** @dataProvider stores */
    #[DataProvider('stores')]
    public function testTimeToLive(bool $apcu): void
    {
        $cache = $this->cache($apcu);
        $past = new DateInterval('P1D');
        $past->invert = 1;
        try {
            foreach ([0, -1, $past, new DateInterval('PT0S')] as $ttl) {
                self::assertTrue($cache->set('a', 7, new DateInterval('PT1M')));
                self::assertTrue($cache->has('a'));
                self::assertTrue($cache->set('a', 8, $ttl));
                self::assertFalse($cache->has('a'));
                self::assertTrue($cache->setMultiple(['b' => 1]));
                self::assertTrue($cache->setMultiple(['b' => 2], $ttl));
                self::assertFalse($cache->has('b'));
            }
            $fraction = new DateInterval('PT0S');
            $fraction->f = 0.000001;
            self::assertTrue($cache->set('fraction', 1, $fraction));
            self::assertSame(1, $cache->get('fraction'));
            $fraction->invert = 1;
            self::assertTrue($cache->setMultiple(['fraction' => 2], $fraction));
            self::assertFalse($cache->has('fraction'));
            self::assertTrue($cache->set('permanent', true, null));
            self::assertTrue($cache->set('short', 1, 1));
            self::assertTrue($cache->setMultiple(['interval' => 2], new DateInterval('PT1S')));
            sleep(2);
            self::assertFalse($cache->has('short'));
            self::assertSame('expired', $cache->get('interval', 'expired'));
            self::assertTrue($cache->get('permanent'));
        } finally {
            $cache->clear();
        }
    }

    /** @dataProvider stores */
    #[DataProvider('stores')]
    public function testInvalidKeysAreRejectedBeforeAnyMutation(bool $apcu): void
    {
        $cache = $this->cache($apcu);
        try {
            foreach (['', ...str_split('{}()/\\@:')] as $bad) {
                $this->assertInvalid(fn () => $cache->get($bad));
                $this->assertInvalid(fn () => $cache->set($bad, 1));
                $this->assertInvalid(fn () => $cache->delete($bad));
                $this->assertInvalid(fn () => $cache->has($bad));
                $this->assertInvalid(fn () => $cache->setMultiple(['ok' => 1, $bad => 2]));
                self::assertFalse($cache->has('ok'));
                $this->assertInvalid(fn () => $cache->getMultiple(['good', $bad]));
                $cache->set('keep', true);
                $this->assertInvalid(fn () => $cache->deleteMultiple(['keep', $bad]));
                self::assertTrue($cache->has('keep'));
            }
            $this->assertInvalid(fn () => $cache->getMultiple([123]));
            $this->assertInvalid(fn () => $cache->deleteMultiple([null]));
            self::assertTrue($cache->set('123', 'keep'));
            $this->assertInvalid(fn () => $cache->setMultiple([123 => 'overwrite']));
            $this->assertInvalid(fn () => $cache->setMultiple((static function () {
                yield 'ok' => 1;
                yield 123 => 'overwrite';
            })()));
            self::assertFalse($cache->has('ok'));
            self::assertSame('keep', $cache->get('123'));
        } finally {
            $cache->clear();
        }
    }

    private function assertInvalid(callable $operation): void
    {
        try {
            $operation();
            self::fail('Expected a PSR-16 invalid key exception.');
        } catch (InvalidArgumentException $exception) {
            self::assertNotEmpty($exception->getMessage());
        }
    }
}
