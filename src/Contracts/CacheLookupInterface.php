<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Contracts;

/**
 * Optional single-read cache lookup contract for adapters that distinguish
 * a stored null/false value from a cache miss in one backend read.
 *
 * Service\Cache::remember() uses lookup() when the configured adapter implements
 * this interface, avoiding redundant get()+has() round-trips while keeping
 * third-party CacheInterface adapters fully backwards-compatible.
 */
interface CacheLookupInterface extends CacheInterface
{
    /**
     * Fetch a cache entry and whether it was found in a single backend read.
     *
     * @param string $key Cache key
     * @return array{found: bool, value: mixed} where value is null when not found
     */
    public function lookup(string $key): array;
}
