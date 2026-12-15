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

use Xoops\Helpers\Service\Url;
use Xoops\Helpers\Utility\HtmlBuilder;

/**
 * Smarty plugin for generating asset URLs.
 *
 * Template usage (XOOPS delimiters):
 *   <{asset_url path="js/main.js"}>
 *   <{asset_url path="css/style.css" secure=true}>
 *
 * Register in module bootstrap:
 *   AssetUrlPlugin::register($smarty);
 */
final class AssetUrlPlugin
{
    /**
     * Register this plugin with a Smarty instance.
     */
    public static function register(object $smarty): void
    {
        if (method_exists($smarty, 'registerPlugin')) {
            $smarty->registerPlugin('function', 'asset_url', [self::class, 'render']);
        }
    }

    /**
     * Smarty function callback.
     *
     * @param array<string, mixed> $params  Template parameters
     * @param object               $smarty  Template context supplied by Smarty for callback compatibility
     */
    public static function render(array $params, object $smarty): string
    {
        $path = (string) ($params['path'] ?? '');
        $secureParam = $params['secure'] ?? false;
        $secure = is_bool($secureParam)
            ? $secureParam
            : (filter_var($secureParam, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false);

        // Smarty prints function output unescaped, and templates put it in attributes.
        return HtmlBuilder::escape(Url::asset($path, $secure));
    }
}
