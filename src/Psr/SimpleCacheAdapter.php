<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Psr;

use DateInterval;
use DateTimeImmutable;
use Psr\SimpleCache\CacheInterface;
use Xoops\Helpers\Provider\ApcuCache;
use Xoops\Helpers\Provider\ArrayCache;

/** Only stores with type-preserving object reads and an isolated flush qualify. */
final class SimpleCacheAdapter implements CacheInterface
{
    public function __construct(private readonly ArrayCache|ApcuCache $cache)
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $entry = $this->cache->lookup(self::key($key));

        return $entry['found'] ? $entry['value'] : $default;
    }

    public function set(string $key, mixed $value, DateInterval|int|null $ttl = null): bool
    {
        return $this->cache->set(self::key($key), $value, self::seconds($ttl));
    }

    public function delete(string $key): bool
    {
        return $this->cache->forget(self::key($key));
    }

    public function clear(): bool
    {
        return $this->cache->flush();
    }

    public function has(string $key): bool
    {
        return $this->cache->has(self::key($key));
    }

    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        return $this->cache->many(self::keys($keys), $default);
    }

    /** @param iterable<array-key, mixed> $values */
    public function setMultiple(iterable $values, DateInterval|int|null $ttl = null): bool
    {
        $entries = [];
        foreach ($values as $key => $value) {
            $entries[self::key($key)] = $value;
        }

        return $this->cache->putMany($entries, self::seconds($ttl));
    }

    public function deleteMultiple(iterable $keys): bool
    {
        $success = true;
        foreach (self::keys($keys) as $key) {
            if (!$this->cache->forget($key)) {
                $success = false;
            }
        }

        return $success;
    }

    /**
     * Validate the whole input before changing the store, including one-shot iterators.
     *
     * @param iterable<mixed> $keys
     * @return string[]
     * @phpstan-return list<string>
     */
    private static function keys(iterable $keys): array
    {
        $validated = [];
        foreach ($keys as $key) {
            $validated[] = self::key($key);
        }

        return $validated;
    }

    private static function key(mixed $key): string
    {
        if (!is_string($key) || $key === '' || strpbrk($key, '{}()/\\@:') !== false) {
            throw new InvalidCacheKey('Expected a non-empty string without PSR-16 reserved characters.');
        }

        return $key;
    }

    /** The providers use zero for no expiry and negative TTL for deletion. */
    private static function seconds(DateInterval|int|null $ttl): int
    {
        if ($ttl === null) {
            return 0;
        }
        if ($ttl instanceof DateInterval) {
            $now = new DateTimeImmutable();
            $end = $now->add($ttl);
            $ttl = $end->getTimestamp() - $now->getTimestamp();
            // Providers have whole-second precision. Round fractional durations up.
            if ($end->format('u') > $now->format('u')) {
                ++$ttl;
            }
        }

        return $ttl > 0 ? $ttl : -1;
    }
}
