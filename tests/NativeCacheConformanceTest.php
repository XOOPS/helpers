<?php
/**
 * Known helpers adapter behavior with the native XOOPS file cache.
 *
 * @category  Tests
 * @package   Helpers
 * @author    XOOPS Development Team
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @link      https://xoops.org
 */

declare(strict_types=1);

namespace Xoops\Helpers\Tests;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Provider\XoopsCacheAdapter;
use Xoops\Helpers\Utility\Filesystem;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class NativeCacheConformanceTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        if (!defined('XOOPS_ROOT_PATH') || !is_file(XOOPS_ROOT_PATH . '/class/cache/xoopscache.php')) {
            self::markTestSkipped('The native file cache requires the XOOPS core test bootstrap.');
        }
        require_once XOOPS_ROOT_PATH . '/class/cache/xoopscache.php';
        $dir = str_replace('\\', '/', sys_get_temp_dir()) . '/helpers-native-' . bin2hex(random_bytes(8));
        if (!@mkdir($dir, 0700)) {
            self::markTestSkipped('Cannot create a private cache under the system temporary directory.');
        }
        $this->dir = $dir;
        $config = \XoopsCache::getInstance()->config('default', [
            'engine' => 'file', 'path' => $this->dir, 'probability' => 0,
        ]);
        self::assertSame(realpath($this->dir), realpath($config['settings']['path']));
    }

    protected function tearDown(): void
    {
        if (isset($this->dir)) {
            self::assertTrue(Filesystem::deleteDirectory($this->dir), 'Could not remove the temporary cache.');
        }
    }

    public function testNativeKeysSurviveCoreNormalizationAndIgnoreLegacyEntries(): void
    {
        $cache = new XoopsCacheAdapter('ab');
        $other = new XoopsCacheAdapter('a');
        $old = 'xmf1:' . base64_encode(serialize('legacy'));
        self::assertTrue(\XoopsCache::write('abc', $old, 60));
        self::assertFalse($cache->has('c'));
        self::assertFalse($other->has('bc'));
        self::assertTrue($other->set('bc', 'other'));
        $keys = ['c', 'a.b', 'a_b', 'a/b', 'a\\b', 'A.B', '日本語', str_repeat('a', 64)];
        foreach ($keys as $key) {
            self::assertTrue($cache->set($key, $key));
        }
        foreach ($keys as $key) {
            self::assertSame($key, $cache->get($key));
            self::assertTrue($cache->forget($key));
            self::assertFalse($cache->has($key));
        }
        self::assertSame('other', $other->get('bc'));
        self::assertSame($old, \XoopsCache::read('abc'));
    }

    /** Known issue: an empty subclass treats a stored null as absent. */
    public function testInheritedLookupMissesStoredNullButFindsFalse(): void
    {
        $base = new XoopsCacheAdapter();
        $subclass = new class extends XoopsCacheAdapter {};
        self::assertTrue($base->set('value', null));
        self::assertSame(['found' => true, 'value' => null], $base->lookup('value'));
        self::assertSame(['found' => false, 'value' => null], $subclass->lookup('value'));
        self::assertTrue($base->set('value', false));
        self::assertSame(['found' => true, 'value' => false], $subclass->lookup('value'));
    }

    /** Known issue: native file entries remain readable in their expiry second. */
    public function testNativeFileExpiryEqualityIsAHit(): void
    {
        $adapter = new XoopsCacheAdapter();
        self::assertTrue($adapter->set('boundary', 7));
        $files = glob($this->dir . '/*xmf2_*.php');
        self::assertCount(1, $files);
        $path = $files[0];
        $record = file_get_contents($path);
        $payload = substr($record, strcspn($record, "\r\n"));
        // Discard a sample only if the wall clock ticked between stamping and reading.
        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $second = time();
            file_put_contents($path, $second . $payload);
            $result = $adapter->lookup('boundary');
            if (time() === $second) {
                self::assertSame(['found' => true, 'value' => 7], $result);
                file_put_contents($path, ($second - 1) . $payload);
                self::assertSame(['found' => false, 'value' => null], $adapter->lookup('boundary'));
                return;
            }
        }
        self::fail('Could not sample a cache read within its stamped second.');
    }

    /** Known issue: PHP 8.2 accepts trailing bytes in a native adapter payload. */
    public function testTrailingBytesAreAcceptedOnlyOnPhp82(): void
    {
        $adapter = new XoopsCacheAdapter();
        self::assertTrue(\XoopsCache::write('xmf2_' . hash('sha256', serialize(['xmf_', 'damaged'])), 'xmf1:' . base64_encode('i:7;extra'), 60));
        $expected = PHP_VERSION_ID < 80300 ? ['found' => true, 'value' => 7] : ['found' => false, 'value' => null];
        self::assertSame($expected, $adapter->lookup('damaged'));
    }
}
