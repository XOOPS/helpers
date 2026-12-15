<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Service;

use Xoops\Helpers\Contracts\UrlGeneratorInterface;
use Xoops\Helpers\Provider\DefaultUrlGenerator;
use Xoops\Helpers\Support\HostDefaults;
use Xoops\Helpers\Utility\Redirect;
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
        // Keep the request-based default separate from the generator set by use().
        static $default = new DefaultUrlGenerator();
        return self::$generator ?? $default;
    }

    public static function isLocalPath(string $path): bool
    {
        return Redirect::isLocalPath($path);
    }

    public static function localPath(string $path, string $fallback = 'index.php'): string
    {
        return Redirect::localPath($path, $fallback);
    }

    /** Allow off-site HTTP(S) links. Use onSiteTarget() for same-site redirects. */
    public static function navigationTarget(string $url, string $fallback = 'index.php'): string
    {
        return Redirect::navigationTarget($url, $fallback);
    }

    /**
     * Use the explicitly configured generator or the site's configured URL.
     * Never infer the trusted site from request headers.
     */
    public static function onSiteTarget(string $target, string $fallback = 'index.php'): string
    {
        $siteUrl = self::$generator?->generate() ?? HostDefaults::siteUrl() ?? '';
        return Redirect::onSiteTarget($target, $siteUrl, $fallback);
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
