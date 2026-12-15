<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Support;

/**
 * Optional values supplied by the host bootstrap. Read them on demand so
 * loading the toolkit before the host does not freeze missing defaults.
 *
 * @internal
 */
final class HostDefaults
{
    public static function rootPath(): ?string
    {
        return defined('XOOPS_ROOT_PATH') ? self::path(XOOPS_ROOT_PATH) : null;
    }

    public static function varPath(): ?string
    {
        return defined('XOOPS_VAR_PATH') ? self::path(XOOPS_VAR_PATH) : null;
    }

    public static function siteUrl(): ?string
    {
        return defined('XOOPS_URL') ? (string) XOOPS_URL : null;
    }

    public static function environment(): ?string
    {
        return defined('XOOPS_ENVIRONMENT') ? (string) constant('XOOPS_ENVIRONMENT') : null;
    }

    /** Never build an absolute path by appending a suffix to an empty base. */
    private static function path(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
