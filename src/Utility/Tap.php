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
 * Tap helper for side-effect operations in value chains.
 *
 * Calls a callback with a value, then returns the original value unchanged.
 * Useful for logging, debugging, or triggering side effects
 * within a fluent chain.
 *
 * Usage:
 *   $user = Tap::tap($user, fn($u) => $logger->info("Created user {$u->id}"));
 */
final class Tap
{
    /**
     * Call a callback with the value and return the value unchanged.
     */
    public static function tap(mixed $value, callable $callback): mixed
    {
        $callback($value);

        return $value;
    }
}
