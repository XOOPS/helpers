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

/** Validate navigation and redirect targets without depending on a host. */
final class Redirect
{
    /** ASCII control characters and backslashes are invalid in every target. */
    private const INVALID_CHARACTERS = '/[\x00-\x1f\x7f\\\\]/';

    public static function isLocalPath(string $path): bool
    {
        return $path !== '' && ltrim($path) === $path && !str_starts_with($path, '//')
            && preg_match(self::INVALID_CHARACTERS, $path) === 0
            && preg_match('/^[a-z][a-z0-9+.-]*:/i', $path) === 0;
    }

    public static function localPath(string $path, string $fallback = 'index.php'): string
    {
        if (self::isLocalPath($path)) {
            return $path;
        }
        return self::isLocalPath($fallback) ? $fallback : 'index.php';
    }

    /**
     * A navigation target: any http(s) URL, on this site or not, or a local path. Anything
     * else gives localPath()'s fallback. It does not check the site: for a redirect that must
     * stay on this site use onSiteTarget().
     */
    public static function navigationTarget(string $url, string $fallback = 'index.php'): string
    {
        if (preg_match(self::INVALID_CHARACTERS, $url) === 0 && Str::isHttpUrl($url)) {
            return $url;
        }
        return self::localPath($url, $fallback);
    }

    /**
     * Accept a local path or an absolute URL within the trusted site URL.
     * The folder restriction applies only to absolute URLs. A local "/news"
     * remains local even when the application lives under "/shop".
     * Pass an empty site URL to allow only local paths.
     */
    public static function onSiteTarget(string $target, string $siteUrl, string $fallback = 'index.php'): string
    {
        if (preg_match('~\A[^?#]*%(?:2f|5c)|\A\x20|\x20\z~i', $target) === 1) {
            return self::localPath('', $fallback);
        }
        if ($siteUrl !== '' && !self::isLocalPath($target)
            && preg_match(self::INVALID_CHARACTERS, $target) === 0
        ) {
            // Keep the authority intact (including any explicit port) and userinfo out.
            $absolute = '~\A(https?://[^/?#@]+)(/[^?#]*)?(?:[?#]|\z)~i';
            if (preg_match($absolute, $siteUrl, $site) === 1
                && preg_match($absolute, $target, $url) === 1
                && strcasecmp($url[1], $site[1]) === 0
            ) {
                $base = rtrim(self::normalizedUrlPath($site[2] ?? ''), '/');
                $path = self::normalizedUrlPath($url[2] ?? '');
                if ($path === $base || str_starts_with($path, $base . '/')) {
                    return $target;
                }
            }
        }

        return self::localPath($target, $fallback);
    }

    private static function normalizedUrlPath(string $path): string
    {
        $parts = [];
        foreach (explode('/', substr($path, 1)) as $part) {
            $dot = str_ireplace('%2e', '.', $part);
            if ($dot === '..') {
                array_pop($parts);
            } elseif ($dot !== '.') {
                $parts[] = $part;
            }
        }

        return '/' . implode('/', $parts);
    }
}
