<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Integration\Smarty;

/**
 * Register all XOOPS Helpers Smarty plugins at once.
 *
 * Usage in module bootstrap or theme setup:
 *   PluginRegistrar::register($smarty);
 */
final class PluginRegistrar
{
    /**
     * Register all helper Smarty plugins.
     */
    public static function register(object $smarty): void
    {
        AssetUrlPlugin::register($smarty);
        FormatNumberPlugin::register($smarty);
        CssClassesPlugin::register($smarty);
    }
}
