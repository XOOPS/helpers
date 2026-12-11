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

/**
 * In-memory array cache for testing.
 *
 * Stores cache values in a PHP array with TTL support.
 * Values are lost when the process ends.
 */
final class ArrayCache implements CacheLookupInterface
{
    /** @var array<string, array{value: mixed, expires: int}> */
    private array $store = [];

    public function get(string $key): mixed
    {
        return $this->lookup($key)['value'];
    }

    /**
     * @return array{found: bool, value: mixed}
     */
    public function lookup(string $key): array
    {
        if (!isset($this->store[$key])) {
            return ['found' => false, 'value' => null];
        }

        $entry = $this->store[$key];

        if ($entry['expires'] !== 0 && $entry['expires'] <= time()) {
            unset($this->store[$key]);

            return ['found' => false, 'value' => null];
        }

        return ['found' => true, 'value' => $entry['value']];
    }

    public function set(string $key, mixed $value, int $ttl = 3600): bool
    {
        if ($ttl < 0) {
            return $this->forget($key);
        }

        $now = time();
        $this->store[$key] = [
            'value' => $value,
            'expires' => $ttl > 0 ? $now + min($ttl, PHP_INT_MAX - $now) : 0,
        ];

        return true;
    }

    public function forget(string $key): bool
    {
        unset($this->store[$key]);

        return true;
    }

    public function flush(): bool
    {
        $this->store = [];

        return true;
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
        foreach ($values as $key => $value) {
            $this->set($key, $value, $ttl);
        }

        return true;
    }
}
