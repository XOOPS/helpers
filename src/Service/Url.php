<?php

declare(strict_types=1);

/**
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

/**
 * @copyright    2000-2026 XOOPS Project (https://xoops.org/)
 * @license      GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author       XOOPS Development Team
 */

namespace Xoops\Helpers\Service;

use Xoops\Helpers\Contracts\UrlGeneratorInterface;
use Xoops\Helpers\Provider\DefaultUrlGenerator;
use Xoops\Helpers\Utility\Str;

/**
 * Static facade for XOOPS URL generation.
 *
 * Zero-config: works out of the box using XOOPS_URL constant.
 * Override via Url::use() for testing or reverse proxy setups.
 *
 * Usage:
 *   Url::to('modules/news/index.php');
 *   Url::asset('themes/starter/css/style.css');
 *   Url::module('news', 'article.php', ['id' => 42]);
 *   Url::theme('starter', 'css/style.css');
 */
final class Url
{
    private static ?UrlGeneratorInterface $generator = null;

    /**
     * Inject a custom URL generator (useful for testing).
     */
    public static function use(UrlGeneratorInterface $generator): void
    {
        self::$generator = $generator;
    }

    /**
     * Reset to the default generator.
     */
    public static function reset(): void
    {
        self::$generator = null;
    }

    /**
     * Generate a URL to a path.
     *
     * @param string              $path   Relative path
     * @param array<string,mixed> $query  Query parameters
     * @param bool                $secure Force HTTPS
     */
    public static function to(string $path = '', array $query = [], bool $secure = false): string
    {
        return self::generator()->generate($path, $query, $secure);
    }

    /**
     * Generate a URL to a static asset.
     */
    public static function asset(string $path, bool $secure = false): string
    {
        return self::generator()->asset($path, $secure);
    }

    /**
     * Generate a URL to a module path.
     *
     * @param string              $dirname Module directory name
     * @param string              $path    Relative path within the module
     * @param array<string,mixed> $query   Query parameters
     */
    public static function module(string $dirname, string $path = '', array $query = []): string
    {
        return self::generator()->module($dirname, $path, $query);
    }

    /**
     * Generate a URL to a theme asset.
     */
    public static function theme(string $name, string $path = ''): string
    {
        return self::generator()->theme($name, $path);
    }

    /**
     * Generate a URL under the uploads root (honors XOOPS_UPLOAD_URL).
     *
     * @param string              $path   Relative path within the uploads root
     * @param array<string,mixed> $query  Query parameters
     * @param bool                $secure Force HTTPS
     */
    public static function upload(string $path = '', array $query = [], bool $secure = false): string
    {
        return self::generator()->upload($path, $query, $secure);
    }

    /**
     * Generate an uploads URL for a module's subfolder.
     *
     * @param string              $dirname Module directory name
     * @param string              $path    Relative path within the module's uploads subfolder
     * @param array<string,mixed> $query   Query parameters
     */
    public static function moduleUpload(string $dirname, string $path = '', array $query = []): string
    {
        return self::generator()->moduleUpload($dirname, $path, $query);
    }

    private static function generator(): UrlGeneratorInterface
    {
        return self::$generator ??= new DefaultUrlGenerator();
    }

    public static function isLocalPath(string $path): bool
    {
        return $path !== '' && ltrim($path) === $path && !str_starts_with($path, '//')
            && !str_contains($path, '\\') && !preg_match('/[\x00-\x1f\x7f]|^[a-z][a-z0-9+.-]*:/i', $path);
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
        if (!str_contains($url, '\\') && !preg_match('/[\x00-\x1f\x7f]/', $url) && Str::isHttpUrl($url)) {
            return $url;
        }
        return self::localPath($url, $fallback);
    }

    /**
     * A redirect target that stays on this site: a local path, or an absolute URL that is
     * XOOPS_URL itself or lies under it (a referer is absolute by nature). After the site URL
     * only the end, "/", "?" or "#" may follow, so "https://site@evil" and "https://site.evil"
     * are refused. Anything else gives localPath()'s fallback. For redirect_header() after a
     * form post with a "return to" field.
     *
     * A target whose path (the part before any "?" or "#") holds an encoded slash or
     * backslash, "%2f" or "%5c" in any case, gives the fallback too: a server may decode it
     * into a separator the folder check never saw. So does a target that starts or ends with
     * a space: a browser trims it, and "/site/.. " would then leave the folder.
     *
     * Only an absolute URL is checked against XOOPS_URL's folder. Any other local path is
     * returned as it is, even one outside that folder: with XOOPS_URL
     * "https://example.org/shop", "/news" is returned, while "https://example.org/news"
     * gives the fallback.
     */
    public static function onSiteTarget(string $target, string $fallback = 'index.php'): string
    {
        if (preg_match('~\A[^?#]*%(?:2f|5c)|\A\x20|\x20\z~i', $target) === 1) {
            return self::localPath('', $fallback);
        }
        if (defined('XOOPS_URL') && !self::isLocalPath($target)
            && preg_match('/[\x00-\x1F\x7F]|\\\\/', $target) !== 1
        ) {
            // Keep the authority intact (including any explicit port) and userinfo out.
            $absolute = '~\A(https?://[^/?#@]+)(/[^?#]*)?(?:[?#]|\z)~i';
            if (preg_match($absolute, (string) XOOPS_URL, $site) === 1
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

    public static function share(string $network, string $url, string $title = ''): string
    {
        if (!Str::isHttpUrl($url)) {
            return '';
        }
        $url = rawurlencode($url);
        $title = rawurlencode($title);
        return match (strtolower($network)) {
            'x', 'twitter' => 'https://twitter.com/intent/tweet?url=' . $url . '&text=' . $title,
            'facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . $url,
            'linkedin' => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $url,
            'whatsapp' => 'https://api.whatsapp.com/send?text=' . ($title === '' ? '' : $title . '%20') . $url,
            'reddit' => 'https://www.reddit.com/submit?url=' . $url . '&title=' . $title,
            'email' => 'mailto:?subject=' . $title . '&body=' . $url,
            default => '',
        };
    }
}
