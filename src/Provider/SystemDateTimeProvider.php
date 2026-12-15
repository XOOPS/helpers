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

use DateTimeImmutable;
use Xoops\Helpers\Contracts\DateTimeProviderInterface;

/**
 * Default DateTime provider using the system clock.
 */
final class SystemDateTimeProvider implements DateTimeProviderInterface
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now');
    }
}
