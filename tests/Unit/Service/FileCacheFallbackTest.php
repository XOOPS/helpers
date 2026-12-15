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

use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Provider\FileCache;
use Xoops\Helpers\Utility\Filesystem;

/**
 * XoopsCacheAdapter's temp-directory file fallback. The bootstrap defines
 * XOOPS_VAR_PATH, so each case runs tests/fixtures/file-cache.php in a child
 * process whose temp directory points at a scratch dir.
 */
final class FileCacheFallbackTest extends TestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = XOOPS_ROOT_PATH . '/cache_fallback_' . bin2hex(random_bytes(4));
        self::assertTrue(mkdir($this->tmp, 0700, true));
    }

    protected function tearDown(): void
    {
        Filesystem::deleteDirectory($this->tmp);
    }

    public function testSeparateInstancesShareAndOverwriteEntries(): void
    {
        if (DIRECTORY_SEPARATOR === '/' && !function_exists('posix_geteuid')) {
            self::markTestSkipped('the file cache is disabled on POSIX without ext-posix');
        }

        self::assertSame(
            [true, 'one', true, 'two', true, null],
            $this->runOps([['set', 'k', 'one'], ['get', 'k'], ['set', 'k', 'two'], ['get', 'k'], ['forget', 'k'], ['get', 'k']]),
        );
    }

    public function testPlantedEntrySymlinkIsReplacedNotWrittenThrough(): void
    {
        $dir = $this->posixCacheDir();
        self::assertTrue(mkdir($dir, 0700));
        $sentinel = $this->tmp . '/sentinel.txt';
        $content = serialize(['expires' => 0, 'value' => 'untouched']);
        file_put_contents($sentinel, $content);
        $entry = $dir . '/' . hash('sha256', 'xmf_') . '-' . hash('sha256', 'k') . '.cache';
        if (!@symlink($sentinel, $entry)) {
            self::markTestSkipped('symlinks not supported in this environment');
        }

        self::assertSame([null, true, 'v'], $this->runOps([['get', 'k'], ['set', 'k', 'v'], ['get', 'k']]));
        self::assertSame($content, file_get_contents($sentinel));
        self::assertFalse(is_link($entry));
    }

    public function testLinkedCacheDirectoryIsRefused(): void
    {
        $dir = $this->posixCacheDir();
        $elsewhere = $this->tmp . '/elsewhere';
        // Private target: only the link itself (lstat, not stat) can cause the refusal.
        self::assertTrue(mkdir($elsewhere, 0700));
        if (!@symlink($elsewhere, $dir)) {
            self::markTestSkipped('symlinks not supported in this environment');
        }

        self::assertSame([false, null], $this->runOps([['set', 'k', 'v'], ['get', 'k']]));
        $direct = new FileCache($dir . '/');
        self::assertFalse($direct->set('k', 'v'));
        self::assertFalse($direct->has('k'));
        self::assertFalse($direct->forget('k'));
        self::assertFalse($direct->flush());
        self::assertSame([], glob($elsewhere . '/*'));
    }

    public function testFlushLeavesRefusedDirectoryUntouched(): void
    {
        $dir = $this->posixCacheDir();
        $elsewhere = $this->tmp . '/elsewhere';
        // Private target: only the link itself (lstat, not stat) can cause the refusal.
        self::assertTrue(mkdir($elsewhere, 0700));
        $victim = $elsewhere . '/keep.cache';
        self::assertNotFalse(file_put_contents($victim, 'keep'));
        if (!@symlink($elsewhere, $dir)) {
            self::markTestSkipped('symlinks not supported in this environment');
        }

        self::assertSame([true], $this->runOps([['flush']]));
        self::assertFileExists($victim);
    }

    public function testOwnCacheDirectoryOpenToOthersIsRefused(): void
    {
        $dir = $this->posixCacheDir();
        self::assertTrue(mkdir($dir));
        self::assertTrue(chmod($dir, 0770));

        self::assertSame([false, null], $this->runOps([['set', 'k', 'v'], ['get', 'k']]));
        self::assertSame([], glob($dir . '/*'));
    }

    public function testPrivateFilesAndDirectoryPermissionsAreCheckedOnEveryOperation(): void
    {
        $dir = $this->posixCacheDir();
        $cache = new FileCache($dir);
        $mask = umask(0022);
        try {
            self::assertTrue($cache->set('key', 7));
        } finally {
            umask($mask);
        }
        $files = glob($dir . '/*.cache');
        self::assertCount(1, $files);
        self::assertSame(0600, fileperms($files[0]) & 0777);
        self::assertTrue(chmod($dir, 0755));
        self::assertFalse($cache->has('key'));
        self::assertFalse($cache->set('key', 8));
        self::assertFalse($cache->forget('key'));
        self::assertFalse($cache->flush());
        self::assertTrue(chmod($dir, 0700));
        self::assertSame(7, $cache->get('key'));
    }

    public function testCacheDirectoryOwnedByAnotherAccountIsRefused(): void
    {
        $dir = $this->posixCacheDir();
        if (posix_geteuid() !== 0) {
            self::markTestSkipped('needs root to hand the directory to another account');
        }
        self::assertTrue(mkdir($dir, 0777));
        if (!@chown($dir, 65534)) {
            self::markTestSkipped('could not hand the directory to another account');
        }

        self::assertSame([false, null], $this->runOps([['set', 'k', 'v'], ['get', 'k']]));
        self::assertSame([], glob($dir . '/*'));
    }

    public function testRestrictedDirectoryFailsQuietlyAndRestoresTheCallerHandler(): void
    {
        self::assertSame([null, false, false, false, false], $this->runOps([['restricted']]));
    }

    public function testFailedWriteReportsCleanupFailureWithoutExposingKeyOrPath(): void
    {
        if (DIRECTORY_SEPARATOR === '/') {
            $this->posixCacheDir();
        }
        self::assertSame(
            [false, ['XOOPS Helpers could not remove a temporary cache file.'], null],
            $this->runOps([['failCleanup', 'private-key', 'value'], ['get', 'private-key']]),
        );
    }

    public function testFlushReportsFailureAndContinuesUnderAThrowingHandler(): void
    {
        $dir = DIRECTORY_SEPARATOR === '\\'
            ? $this->tmp . '/xmf_cache'
            : $this->posixCacheDir();
        self::assertTrue(mkdir($dir, 0700));
        // Sort before the hashed entry. unlink() cannot remove a directory.
        $blocked = $dir . '/' . hash('sha256', 'xmf_') . '-' . str_repeat('0', 64) . '.cache';
        self::assertTrue(mkdir($blocked));
        self::assertSame(
            [true, false, null],
            $this->runOps([['set', 'good', 'value'], ['flush'], ['get', 'good']]),
        );
        self::assertTrue(rmdir($blocked));
        self::assertSame(
            [true, false, 'value', true, null, true],
            $this->runOps([['set', 'k', 'value'], ['flush', 'failScan'], ['get', 'k'], ['flush'], ['get', 'k'], ['flush']]),
        );
    }

    private function posixCacheDir(): string
    {
        if (DIRECTORY_SEPARATOR === '\\' || !function_exists('posix_geteuid')) {
            self::markTestSkipped('POSIX-only: per-user temp cache directory');
        }

        return $this->tmp . '/xmf_cache_' . posix_geteuid();
    }

    /**
     * @param list<array{0: string, 1?: string, 2?: string}> $ops
     * @return list<mixed>
     */
    private function runOps(array $ops): array
    {
        $env = getenv() + ['TMPDIR' => '', 'TMP' => '', 'TEMP' => ''];
        $env['TMPDIR'] = $env['TMP'] = $env['TEMP'] = $this->tmp;

        $process = proc_open(
            [PHP_BINARY, '-d', 'apc.enable_cli=0', dirname(__DIR__, 2) . '/fixtures/file-cache.php', json_encode($ops)],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            $env,
        );
        self::assertIsResource($process);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        $exit = proc_close($process);

        self::assertSame(0, $exit, $err . $out);

        return json_decode((string) $out, true, 8, JSON_THROW_ON_ERROR);
    }
}
