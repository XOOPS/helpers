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
