<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Provider;

use Xoops\Helpers\Contracts\CacheLookupInterface;
use Xoops\Helpers\Support\HostDefaults;
use Xoops\Helpers\Utility\Filesystem;

/**
 * Multi-tier cache adapter with automatic fallback.
 *
 * Tries backends in order of preference:
 * 1. XoopsCache (native XOOPS cache, if available)
 * 2. APCu (if extension loaded and enabled)
 * 3. File-based cache (when private storage is available)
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
    use CacheOperations;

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
        if (class_exists('XoopsCache', false)) {
            return $this->decodeNative(\XoopsCache::read($this->nativeKey($key)));
        }

        return $this->fallback()?->lookup($key) ?? ['found' => false, 'value' => null];
    }

    public function set(string $key, mixed $value, int $ttl = 3600): bool
    {
        if ($ttl < 0) {
            return $this->forget($key);
        }

        if (class_exists('XoopsCache', false)) {
            $payload = self::NATIVE_TAG . base64_encode(serialize($value));

            return \XoopsCache::write($this->nativeKey($key), $payload, $ttl);
        }

        return $this->fallback()?->set($key, $value, $ttl) ?? false;
    }

    public function forget(string $key): bool
    {
        if (class_exists('XoopsCache', false)) {
            return \XoopsCache::delete($this->nativeKey($key));
        }

        return $this->fallback()?->forget($key) ?? true;
    }

    /** Native XOOPS clears the whole store. Fallbacks clear only their prefix. */
    public function flush(): bool
    {
        if (class_exists('XoopsCache', false)) {
            return \XoopsCache::getInstance()->clear();
        }

        return $this->fallback()?->flush() ?? true;
    }

    private function fallback(): ?CacheLookupInterface
    {
        if (ApcuCache::available()) {
            return new ApcuCache($this->prefix);
        }

        $directory = $this->cacheDir();

        return $directory === null ? null : new FileCache($directory, $this->prefix);
    }

    /** The core normalizes punctuation. Never read ambiguous 1.x concatenated keys. */
    private function nativeKey(string $key): string
    {
        return 'xmf2_' . hash('sha256', serialize([$this->prefix, $key]));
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

    /**
     * Cache directory, or null when no trustworthy one is available (run uncached).
     */
    private function cacheDir(): ?string
    {
        $storage = HostDefaults::varPath();
        if ($storage !== null) {
            return $storage . '/caches/xmf';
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

        if (!Filesystem::mkdir($dir, 0700, false)) {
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
}
