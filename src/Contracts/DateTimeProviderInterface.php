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

use Psr\Clock\ClockInterface;

/**
 * Contract for providing the current date/time.
 *
 * Allows the Date utility to be tested with fixed
 * or deterministic time sources.
 */
interface DateTimeProviderInterface extends ClockInterface
{
}
