<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Utility;

/**
 * Sentinel object representing an absent value.
 *
 * Used by Arr::get() and Arr::has() to distinguish between
 * "key exists with null value" and "key does not exist".
 *
 * Usage:
 *   $result = Arr::get($data, 'key', Value::missing());
 *   if ($result instanceof MissingValue) {
 *       // key was not found
 *   }
 */
final class MissingValue
{
}
