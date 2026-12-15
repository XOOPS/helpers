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

/** @internal Shared operations for cache providers. */
trait CacheOperations
{
    /** @return array{found: bool, value: mixed} */
    abstract public function lookup(string $key): array;

    abstract public function set(string $key, mixed $value, int $ttl = 3600): bool;

    public function get(string $key): mixed
    {
        return $this->lookup($key)['value'];
    }

    public function has(string $key): bool
    {
        return $this->lookup($key)['found'];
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
            if (!$this->set((string) $key, $value, $ttl)) {
                $success = false;
            }
        }

        return $success;
    }
}
