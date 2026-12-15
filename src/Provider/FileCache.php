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
     * @return array{found: bool, value: mixed}
     */
    public function lookup(string $key): array
    {
        $file = $this->cacheFilePath($key);
        if (is_link($this->directory) || is_link($file) || !is_file($file)) {
            return ['found' => false, 'value' => null];
        }

        // Leave stale entries in place. A concurrent writer could have replaced the file.
        $data = $this->read($file);

        return ['found' => $data !== null, 'value' => $data['value'] ?? null];
    }

    /** @return array{value: mixed, expires: int|float}|null */
    private function read(string $file): ?array
    {
        // A concurrent deletion or a damaged record is a miss even under a strict error handler.
        set_error_handler(static fn (): bool => true, E_WARNING | E_NOTICE);
        try {
            $content = file_get_contents($file);
            $data = $content === false ? null : unserialize($content, ['allowed_classes' => false]);
        } finally {
            restore_error_handler();
        }

        if (!is_array($data) || !array_key_exists('value', $data)) {
            return null;
        }

        // Old writers could overflow an integer deadline to a float.
        $expires = $data['expires'] ?? null;
        if (!is_int($expires) && !(is_float($expires) && is_finite($expires))) {
            return null;
        }

        return $expires === 0 || $expires > time() ? $data : null;
    }

    public function set(string $key, mixed $value, int $ttl = 3600): bool
    {
        if ($ttl < 0) {
            return $this->forget($key);
        }

        $dir = $this->directory;
        if (is_link($dir) || !Filesystem::mkdir($dir, 0700, true)) {
            return false;
        }

        $now = time();
        $payload = serialize([
            'value' => $value,
            'expires' => $ttl > 0 ? $now + min($ttl, PHP_INT_MAX - $now) : 0,
        ]);

        return $this->replace($this->cacheFilePath($key), $payload);
    }

    private function replace(string $file, string $payload): bool
    {
        // Write a freshly, exclusively created file and rename it over the entry:
        // rename() replaces whatever sits at the entry name, a symlink included,
        // instead of writing through it the way file_put_contents() would.
        $tmp = $this->directory . '/' . bin2hex(random_bytes(8)) . '.tmp';
        set_error_handler(static fn (): bool => true, E_WARNING);
        try {
            $handle = fopen($tmp, 'xb');
            if ($handle === false) {
                return false;
            }

            $written = fwrite($handle, $payload) === strlen($payload);
            if (fclose($handle) && $written && rename($tmp, $file)) {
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

    public function forget(string $key): bool
    {
        $dir = $this->directory;

        if (is_link($dir)) {
            return false;
        }

        $file = $this->cacheFilePath($key);

        if (is_link($file) || file_exists($file)) {
            set_error_handler(static fn (): bool => true, E_WARNING);
            try {
                return unlink($file);
            } finally {
                restore_error_handler();
            }
        }

        return true;
    }

    public function flush(): bool
    {
        // A caller's throwing warning handler must not stop the remaining deletions.
        set_error_handler(static fn (): bool => true, E_WARNING);
        try {
            $dir = $this->directory;

            if (is_link($dir)) {
                return false;
            }
            if (!file_exists($dir)) {
                return true;
            }

            $files = scandir($dir);

            return $files !== false && $this->deleteEntries($files);
        } finally {
            restore_error_handler();
        }
    }

    /** @param list<string> $files */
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
