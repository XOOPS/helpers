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

use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Provider\ApcuCache;
use Xoops\Helpers\Provider\FileCache;
use Xoops\Helpers\Psr\SimpleCacheAdapter;
use Xoops\Helpers\Utility\Filesystem;

final class FileCacheTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/helpers-[file]-' . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->dir)) {
            self::assertTrue(Filesystem::deleteDirectory($this->dir));
        }
    }

    public function testSharedDirectoryKeepsStoresAndOtherFilesSeparate(): void
    {
        $cache = new FileCache($this->dir, 'ab');
        $other = new FileCache($this->dir, 'a');
        self::assertTrue($cache->putMany(['c' => null, 'd' => false, 'e' => 7], 0));
        self::assertTrue($other->set('bc', 'other', PHP_INT_MAX));
        self::assertTrue($cache->has('c'));
        self::assertSame(['c' => null, 'd' => false, 'x' => 1], $cache->many(['c', 'd', 'x'], 1));
        self::assertSame(7, (new FileCache($this->dir, 'ab'))->get('e'));
        self::assertTrue($cache->set('e', 8, -1));
        self::assertFalse($cache->has('e'));
        file_put_contents($this->dir . '/other.cache', 'keep');
        self::assertTrue($cache->flush());
        self::assertFalse($cache->has('c'));
        self::assertFalse($cache->has('d'));
        self::assertSame('other', $other->get('bc'));
        self::assertSame('keep', file_get_contents($this->dir . '/other.cache'));
    }

    public function testObjectsAreNeverRestoredAndExpiredEntriesAreMisses(): void
    {
        $cache = new FileCache($this->dir);
        self::assertTrue($cache->set('../key', new \stdClass()));
        self::assertInstanceOf(\__PHP_Incomplete_Class::class, $cache->get('../key'));
        $entries = array_diff(scandir($this->dir), ['.', '..']);
        self::assertCount(1, $entries);
        $path = $this->dir . '/' . reset($entries);
        file_put_contents($path, serialize(['expires' => time(), 'value' => 3]));
        self::assertFalse($cache->has('../key'));
        file_put_contents($path, 'damaged');
        set_error_handler(static function (int $level, string $message): never {
            throw new \ErrorException($message, 0, $level);
        });
        try {
            self::assertFalse($cache->has('../key'));
            if (PHP_VERSION_ID >= 80300) {
                file_put_contents($path, serialize(['expires' => 0, 'value' => 7]) . 'extra');
                self::assertFalse($cache->has('../key'));
            }
        } finally {
            restore_error_handler();
        }
        self::assertTrue($cache->forget('../key'));
        self::assertFileDoesNotExist($path);
    }

    public function testUnavailableStoresReportFailure(): void
    {
        file_put_contents($this->dir, 'keep');
        try {
            $cache = new FileCache($this->dir);
            self::assertFalse($cache->putMany(['a' => 1]));
            self::assertFalse($cache->flush());
        } finally {
            unlink($this->dir);
        }
        if (!ApcuCache::available()) {
            $apcu = new ApcuCache('app_');
            self::assertFalse($apcu->set('x', 1));
            self::assertFalse($apcu->has('x'));
            self::assertFalse($apcu->flush());
            self::assertFalse($apcu->forget('x'));
            $cache = new SimpleCacheAdapter($apcu);
            self::assertFalse($cache->setMultiple(['a' => 1]));
            self::assertFalse($cache->deleteMultiple(['a']));
            self::assertFalse($cache->clear());
        }
    }
}
