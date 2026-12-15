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
use Xoops\Helpers\Utility\Filesystem;

/** Use a private local directory. Cached data never instantiates classes. */
final class FileCache implements CacheLookupInterface
{
    use CacheOperations;

    private readonly string $directory;
    private readonly string $scope;

    public function __construct(string $directory, string $prefix = '')
    {
        $directory = rtrim($directory, DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/');
        if ($directory === '' || str_contains($directory, "\0") || str_contains($directory, '://')) {
            throw new \InvalidArgumentException('Expected a local cache directory.');
        }
        $this->directory = $directory;
        $this->scope = hash('sha256', $prefix) . '-';
    }

    private function cacheFilePath(string $key): string
    {
        return $this->directory . '/' . $this->scope . hash('sha256', $key) . '.cache';
    }

    /**
     * A warning can accompany a partial result (notably from unserialize).
     * Discard it and restore even a caller's throwing handler.
     *
     * @template T
     * @phpstan-param \Closure(): T $operation
     * @phpstan-return T|null
     */
    private static function attempt(\Closure $operation): mixed
    {
        $failed = false;
        set_error_handler(static function () use (&$failed): bool {
            $failed = true;

            return true;
        }, E_WARNING | E_NOTICE);
        try {
            $result = $operation();

            return $failed ? null : $result;
        } finally {
            restore_error_handler();
        }
    }

    private function privateDirectory(): bool
    {
        clearstatcache(true, $this->directory);
        if (is_link($this->directory) || !is_dir($this->directory)) {
            return false;
        }
        if (DIRECTORY_SEPARATOR === '\\') {
            // Windows callers must supply a directory protected by the account's ACL.
            return true;
        }

        $stat = lstat($this->directory);

        return $stat !== false && ($stat['mode'] & 0077) === 0
            && (!function_exists('posix_geteuid') || $stat['uid'] === posix_geteuid());
    }

    /** @return array{found: bool, value: mixed} */
    public function lookup(string $key): array
    {
        $data = self::attempt(fn () => $this->read($this->cacheFilePath($key)));

        return ['found' => $data !== null, 'value' => $data['value'] ?? null];
    }

    /** @return array{value: mixed, expires: int|float}|null */
    private function read(string $file): ?array
    {
        if (!$this->privateDirectory() || is_link($file) || !is_file($file)) {
            return null;
        }

        $content = file_get_contents($file);
        $data = $content === false ? null : unserialize($content, ['allowed_classes' => false]);
        if (!is_array($data) || !array_key_exists('value', $data)) {
            return null;
        }

        // Leave stale entries in place. A concurrent writer could have replaced the file.
        $expires = $data['expires'] ?? null;
        $valid = is_int($expires) || (is_float($expires) && is_finite($expires));

        return $valid && ($expires === 0 || $expires > time()) ? $data : null;
    }

    public function set(string $key, mixed $value, int $ttl = 3600): bool
    {
        if ($ttl < 0) {
            return $this->forget($key);
        }

        $now = time();
        $payload = serialize([
            'value' => $value,
            'expires' => $ttl > 0 ? $now + min($ttl, PHP_INT_MAX - $now) : 0,
        ]);

        return self::attempt(fn () => Filesystem::mkdir($this->directory, 0700, true)
            && $this->privateDirectory()
            && $this->replace($this->cacheFilePath($key), $payload)) ?? false;
    }

    private function replace(string $file, string $payload): bool
    {
        // Create exclusively and rename over the entry, never write through a link.
        $tmp = $this->directory . '/' . bin2hex(random_bytes(8)) . '.tmp';
        $handle = fopen($tmp, 'xb');
        if ($handle === false) {
            return false;
        }

        $private = DIRECTORY_SEPARATOR === '\\' || chmod($tmp, 0600);
        $written = $private && fwrite($handle, $payload) === strlen($payload);
        if (fclose($handle) && $written && rename($tmp, $file)) {
            return true;
        }

        if (!unlink($tmp)) {
            error_log('XOOPS Helpers could not remove a temporary cache file.');
        }

        return false;
    }

    public function forget(string $key): bool
    {
        return self::attempt(function () use ($key): bool {
            if (!$this->privateDirectory()) {
                return $this->directoryMissing();
            }
            $file = $this->cacheFilePath($key);

            return (!is_link($file) && !file_exists($file)) || unlink($file);
        }) ?? false;
    }

    public function flush(): bool
    {
        return self::attempt(function (): bool {
            if (!$this->privateDirectory()) {
                return $this->directoryMissing();
            }
            $files = scandir($this->directory);

            return $files !== false && $this->deleteEntries($files);
        }) ?? false;
    }

    private function directoryMissing(): bool
    {
        return !is_link($this->directory) && !file_exists($this->directory);
    }

    /** @param string[] $files */
    private function deleteEntries(array $files): bool
    {
        $pattern = '/^' . $this->scope . '[a-f0-9]{64}\.cache$/D';
        $success = true;
        foreach ($files as $file) {
            if (preg_match($pattern, $file) && !unlink($this->directory . '/' . $file)) {
                $success = false;
            }
        }

        return $success;
    }
}
