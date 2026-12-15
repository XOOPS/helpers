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

/**
 * In-memory array cache for testing.
 *
 * Stores cache values in a PHP array with TTL support.
 * Values are lost when the process ends.
 */
final class ArrayCache implements CacheLookupInterface
{
    use CacheOperations;

    /** @var array<string, array{value: mixed, expires: int}> */
    private array $store = [];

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
}
