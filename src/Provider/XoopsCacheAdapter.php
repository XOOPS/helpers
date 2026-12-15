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

namespace Xoops\Helpers\Provider;

use Xoops\Helpers\Contracts\CacheLookupInterface;
use Xoops\Helpers\Utility\Filesystem;

/**
 * Multi-tier cache adapter with automatic fallback.
 *
 * Tries backends in order of preference:
 * 1. XoopsCache (native XOOPS cache, if available)
 * 2. APCu (if extension loaded and enabled)
 * 3. File-based cache (always available)
 *
 * The file cache stores serialized data with expiration timestamps
 * in XOOPS_VAR_PATH/caches/xmf/ (or a per-user system temp directory).
 *
 * Cache scalars and arrays. On the XoopsCache and file backends an object comes
 * back as __PHP_Incomplete_Class, because cached data is unserialized without
 * classes; only the APCu backend returns objects intact.
 */
class XoopsCacheAdapter implements CacheLookupInterface
{
    /** Starts every native-cache entry this adapter writes; base64(serialize($value)) follows. */
    private const NATIVE_TAG = 'xmf1:';

    public function __construct(
        private readonly string $prefix = 'xmf_',
    ) {}

    public function get(string $key): mixed
    {
        return $this->readEntry($key)['value'];
    }

    /**
     * Single-lookup fetch returning ['found' => bool, 'value' => mixed] so Service\Cache::remember()
     * and many() can distinguish stored null/false from a miss in one read.
     *
     * A subclass answers through its own methods: one that overrides has() gets a has() call
     * and, on a hit, a get() call; a null value is then checked with has() once more, so an
     * entry that expired between the calls is a miss. Any other subclass gets one get() call,
     * and a value of null counts as a miss. So a subclass that keeps the inherited has(), even
     * one that overrides nothing, cannot tell a stored null from a miss, while a stored false
     * is found; one that overrides has() reports a stored null as its has() does. These are
     * separate reads: a subclass whose entries can change between them (another process
     * writing a non-null value) and that needs one consistent answer overrides lookup().
     *
     * @return array{found: bool, value: mixed}
     */
    public function lookup(string $key): array
    {
        // Existing subclasses can supply their own store through get() and has().
        if (static::class !== self::class) {
            if ((new \ReflectionMethod($this, 'has'))->getDeclaringClass()->getName() === self::class) {
                // The inherited has() is get() !== null: one read answers both.
                $value = $this->get($key);

                return ['found' => $value !== null, 'value' => $value];
            }
            if (!$this->has($key)) {
                return ['found' => false, 'value' => null];
            }
            $value = $this->get($key);

            // A null may be a stored null or an entry that expired after has(): ask again.
            return ['found' => $value !== null || $this->has($key), 'value' => $value];
        }

        return $this->readEntry($key);
    }

    /**
     * @return array{found: bool, value: mixed}
     */
    private function readEntry(string $key): array
    {
        $prefixed = $this->prefix . $key;

        if (class_exists('XoopsCache', false)) {
            $raw = \XoopsCache::read($prefixed);

            return $this->decodeNative($raw);
        }

        if ($this->apcuAvailable()) {
            $success = false;
            $value = apcu_fetch($prefixed, $success);

            return ['found' => $success, 'value' => $success ? $value : null];
        }

        return $this->fileGet($prefixed);
    }

    public function set(string $key, mixed $value, int $ttl = 3600): bool
    {
        if ($ttl < 0) {
            return $this->forget($key);
        }

        $prefixed = $this->prefix . $key;

        if (class_exists('XoopsCache', false)) {
            $payload = self::NATIVE_TAG . base64_encode(serialize($value));

            return \XoopsCache::write($prefixed, $payload, $ttl);
        }

        if ($this->apcuAvailable()) {
            return apcu_store($prefixed, $value, $ttl);
        }

        return $this->fileSet($prefixed, $value, $ttl);
    }

    public function forget(string $key): bool
    {
        $prefixed = $this->prefix . $key;

        if (class_exists('XoopsCache', false)) {
            return \XoopsCache::delete($prefixed);
        }

        if ($this->apcuAvailable()) {
            return apcu_delete($prefixed);
        }

        return $this->fileForget($prefixed);
    }

    /**
     * APCu clears only this prefix. Native XOOPS and file backends still
     * clear the whole backing store or fallback directory. The file backend
     * attempts every deletion and reports a failed scan or deletion as false.
     */
    public function flush(): bool
    {
        if (class_exists('XoopsCache', false)) {
            // clear() is an instance method on the core class; read/write/delete are static.
            return \XoopsCache::getInstance()->clear();
        }

        return $this->apcuAvailable() ? $this->apcuFlush() : $this->fileFlush();
    }

    private function apcuFlush(): bool
    {
        if ($this->prefix === '' || !class_exists(\APCUIterator::class, false)) {
            return false;
        }

        $pattern = '~^' . preg_quote($this->prefix, '~') . '~';

        // APCu returns a boolean for iterators and a list of failed keys for arrays.
        return apcu_delete(new \APCUIterator($pattern, APC_ITER_KEY)) === true;
    }

    /**
     * The core file engine runs stripslashes() over every element of a cached
     * array, turning each scalar into a string, so the value travels as one
     * base64 string, which every engine returns unchanged. Unrecognized formats
     * and decoding errors are misses. PHP 8.2 silently accepts trailing bytes
     * after a valid value. PHP 8.3 and later warn, so those entries are misses.
     *
     * @return array{found: bool, value: mixed}
     */
    private function decodeNative(mixed $payload): array
    {
        if (!is_string($payload) || !str_starts_with($payload, self::NATIVE_TAG)) {
            return ['found' => false, 'value' => null];
        }

        $serialized = base64_decode(substr($payload, strlen(self::NATIVE_TAG)), true);

        if ($serialized === false) {
            return ['found' => false, 'value' => null];
        }

        // Same rule as the file fallback: cached data never instantiates objects. A
        // damaged entry is a miss, not a warning on the page, and so is any entry
        // unserialize() complains about, because it can still return a value then
        // (an integer clamped to PHP_INT_MAX, a prefix with trailing bytes ignored).
        $damaged = false;
        set_error_handler(static function () use (&$damaged): bool {
            $damaged = true;

            return true;
        }, E_WARNING | E_NOTICE);

        try {
            $value = unserialize($serialized, ['allowed_classes' => false]);
        } finally {
            restore_error_handler();
        }

        if ($damaged || ($value === false && $serialized !== serialize(false))) {
            return ['found' => false, 'value' => null];
        }

        return ['found' => true, 'value' => $value];
    }

    /**
     * Whether $key holds an entry now: an entry can expire, or be written, between two calls.
     *
     * @phpstan-impure
     */
    public function has(string $key): bool
    {
        return static::class === self::class ? $this->readEntry($key)['found'] : $this->get($key) !== null;
    }

    public function many(array $keys, mixed $default = null): array
    {
        $result = [];

        foreach ($keys as $key) {
            ['found' => $found, 'value' => $value] = $this->lookup($key);
            $result[$key] = $found ? $value : $default;
        }

        return $result;
    }

    public function putMany(array $values, int $ttl = 3600): bool
    {
        $success = true;

        foreach ($values as $key => $value) {
            if (!$this->set($key, $value, $ttl)) {
                $success = false;
            }
        }

        return $success;
    }

    // ── File cache backend ─────────────────────────────────

    /**
     * @return array{found: bool, value: mixed}
     */
    private function fileGet(string $key): array
    {
        $dir = $this->cacheDir();

        if ($dir === null) {
            return ['found' => false, 'value' => null];
        }

        $file = $this->cacheFilePath($dir, $key);

        if (!file_exists($file)) {
            return ['found' => false, 'value' => null];
        }

        $content = @file_get_contents($file);

        if ($content === false) {
            return ['found' => false, 'value' => null];
        }

        // File backend only supports scalar/array payloads — disallow object instantiation
        $data = @unserialize($content, ['allowed_classes' => false]);

        if (!is_array($data) || !array_key_exists('value', $data)) {
            return ['found' => false, 'value' => null];
        }

        // Old writers could overflow an integer deadline to a float.
        $expires = $data['expires'] ?? null;

        if (!is_int($expires) && !(is_float($expires) && is_finite($expires))) {
            return ['found' => false, 'value' => null];
        }

        if ($expires !== 0 && $expires <= time()) {
            // Do not unlink on read: a concurrent writer may already be renaming a fresh
            // entry into place; set()/forget()/flush() replace stale entries atomically.
            return ['found' => false, 'value' => null];
        }

        return ['found' => true, 'value' => $data['value']];
    }

    private function fileSet(string $key, mixed $value, int $ttl): bool
    {
        $dir = $this->cacheDir();

        if ($dir === null) {
            return false;
        }

        if (!Filesystem::mkdir($dir, 0755, true)) {
            return false;
        }

        $now = time();
        $payload = serialize([
            'value' => $value,
            'expires' => $ttl > 0 ? $now + min($ttl, PHP_INT_MAX - $now) : 0,
        ]);

        // Write a freshly, exclusively created file and rename it over the entry:
        // rename() replaces whatever sits at the entry name, a symlink included,
        // instead of writing through it the way file_put_contents() would.
        $tmp = $dir . '/' . bin2hex(random_bytes(8)) . '.tmp';
        set_error_handler(static fn (): bool => true, E_WARNING);
        try {
            $handle = fopen($tmp, 'xb');
            if ($handle === false) {
                return false;
            }

            $written = fwrite($handle, $payload) === strlen($payload);
            if (fclose($handle) && $written && rename($tmp, $this->cacheFilePath($dir, $key))) {
                return true;
            }

            if (!unlink($tmp)) {
                error_log('XOOPS Helpers could not remove a temporary cache file.');
            }

            return false;
        } finally {
            restore_error_handler();
        }
    }

    private function fileForget(string $key): bool
    {
        $dir = $this->cacheDir();

        if ($dir === null) {
            return true;
        }

        $file = $this->cacheFilePath($dir, $key);

        if (file_exists($file)) {
            return @unlink($file);
        }

        return true;
    }

    private function fileFlush(): bool
    {
        // A caller's throwing warning handler must not stop the remaining deletions.
        set_error_handler(static fn (): bool => true, E_WARNING);
        try {
            $dir = $this->cacheDir();

            if ($dir === null || !is_dir($dir)) {
                return true;
            }

            $files = glob($dir . '/*.cache', GLOB_ERR);
            if ($files === false) {
                return false;
            }

            $success = true;
            foreach ($files as $file) {
                if (!unlink($file)) {
                    $success = false;
                }
            }

            return $success;
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Cache directory, or null when no trustworthy one is available (run uncached).
     */
    private function cacheDir(): ?string
    {
        if (defined('XOOPS_VAR_PATH')) {
            return XOOPS_VAR_PATH . '/caches/xmf';
        }

        // On Windows %TEMP% is normally per-account, and planting a symlink needs a
        // privilege that ordinary accounts do not hold.
        if (DIRECTORY_SEPARATOR === '\\') {
            return sys_get_temp_dir() . '/xmf_cache';
        }

        // The POSIX temp dir is shared by every local account. Use a per-user
        // directory and refuse it when it is a link or another account owns it:
        // its owner could plant entry symlinks there. Without ext-posix the owner
        // cannot be checked, so the file cache stays off.
        if (!function_exists('posix_geteuid')) {
            return null;
        }

        $uid = posix_geteuid();
        $dir = sys_get_temp_dir() . '/xmf_cache_' . $uid;

        if (!@mkdir($dir, 0700) && !is_dir($dir)) {
            return null;
        }

        $stat = @lstat($dir);

        // Must be a real directory, ours, and closed to group/other (0700).
        if (
            $stat === false
            || ($stat['mode'] & 0170000) !== 0040000
            || $stat['uid'] !== $uid
            || ($stat['mode'] & 0077) !== 0
        ) {
            return null;
        }

        return $dir;
    }

    private function cacheFilePath(string $dir, string $key): string
    {
        return $dir . '/' . hash('sha256', $key) . '.cache';
    }

    private function apcuAvailable(): bool
    {
        return extension_loaded('apcu') && function_exists('apcu_enabled') && apcu_enabled();
    }
}
