<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Tests\Fixtures;

// Static analysis only. PHPStan fails on missing or mismatched diagnostics.
function hostSymbols(): array
{
    return [
        'XOOPS_URL',                    // @phpstan-ignore helpers.hostSymbol (plain string)
        defined('XOOPS_URL'),           // @phpstan-ignore helpers.hostRead (existence check)
        constant('XOOPS_URL'),          // @phpstan-ignore helpers.hostRead (dynamic read)
        XOOPS_URL,                      // @phpstan-ignore helpers.hostRead (direct read)
        define('XOOPS_URL', 'example'), // @phpstan-ignore helpers.hostSymbol (definition)
        'Xoops\Helpers\Service\Cache',                  // @phpstan-ignore helpers.hostSymbol (host facade)
        '\Xoops\Helpers\Contracts\PathLocatorInterface', // @phpstan-ignore helpers.hostSymbol (host contract)
        'XoopsCache',                                   // @phpstan-ignore helpers.hostSymbol (global host class)
        'Xoops\Helpers\Utility\Environment',             // Allowed toolkit class.
    ];
}
