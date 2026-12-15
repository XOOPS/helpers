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

use Xoops\Helpers\Utility\HtmlBuilder;

/**
 * Smarty plugin for conditional CSS class rendering.
 *
 * Template usage (XOOPS delimiters):
 *   <{css_classes classes=$classArray}>
 *
 * Where $classArray is assigned in the controller as:
 *   $tpl->assign('classArray', [
 *       'btn',
 *       'btn-primary' => $isPrimary,
 *       'disabled' => $isDisabled,
 *   ]);
 *
 * Register:
 *   CssClassesPlugin::register($smarty);
 */
final class CssClassesPlugin
{
    /**
     * Register this plugin with a Smarty instance.
     */
    public static function register(object $smarty): void
    {
        if (method_exists($smarty, 'registerPlugin')) {
            $smarty->registerPlugin('function', 'css_classes', [self::class, 'render']);
        }
    }

    /**
     * Smarty function callback.
     *
     * @param array<string, mixed> $params Template parameters
     * @param object               $smarty Template context supplied by Smarty for callback compatibility
     */
    public static function render(array $params, object $smarty): string
    {
        $classes = $params['classes'] ?? [];

        if (!is_array($classes)) {
            return HtmlBuilder::escape((string) $classes);
        }

        return HtmlBuilder::classes($classes);
    }
}
