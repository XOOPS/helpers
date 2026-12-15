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

use Xoops\Helpers\Contracts\UrlGeneratorInterface;
use Xoops\Helpers\Support\HostDefaults;

/**
 * Default URL generator using XOOPS constants.
 *
 * Uses XOOPS_URL as the base URL. Falls back to server
 * variables if XOOPS_URL is not defined.
 */
class DefaultUrlGenerator implements UrlGeneratorInterface
{
    public function generate(string $path = '', array $query = [], bool $secure = false): string
    {
        $base = $this->getBaseUrl($secure);
        $url = rtrim($base, '/');

        if ($path !== '') {
            $url .= '/' . ltrim($path, '/');
        }

        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        return $url;
    }

    public function asset(string $path, bool $secure = false): string
    {
        return $this->generate($path, [], $secure);
    }

    public function module(string $dirname, string $path = '', array $query = []): string
    {
        $modulePath = 'modules/' . $dirname;

        if ($path !== '') {
            $modulePath .= '/' . ltrim($path, '/');
        }

        return $this->generate($modulePath, $query);
    }

    public function theme(string $name, string $path = ''): string
    {
        $themePath = 'themes/' . $name;

        if ($path !== '') {
            $themePath .= '/' . ltrim($path, '/');
        }

        return $this->generate($themePath);
    }

    public function upload(string $path = '', array $query = [], bool $secure = false): string
    {
        if (defined('XOOPS_UPLOAD_URL')) {
            $url = rtrim((string) XOOPS_UPLOAD_URL, '/');

            if ($path !== '') {
                $url .= '/' . ltrim($path, '/');
            }

            if ($secure) {
                $url = $this->forceHttpsScheme($url);
            }

            if ($query !== []) {
                $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
            }

            return $url;
        }

        // Fallback only when XOOPS_UPLOAD_URL is undefined.
        $relative = 'uploads' . ($path !== '' ? '/' . ltrim($path, '/') : '');

        return $this->generate($relative, $query, $secure);
    }

    public function moduleUpload(string $dirname, string $path = '', array $query = []): string
    {
        $subPath = $dirname . ($path !== '' ? '/' . ltrim($path, '/') : '');

        return $this->upload($subPath, $query);
    }

    private function forceHttpsScheme(string $url): string
    {
        // Swap only the scheme so the host, port, path, query and fragment are
        // all preserved. (Reconstructing from parse_url() dropped query/fragment.)
        return preg_replace('#^http://#i', 'https://', $url) ?? $url;
    }

    private function getBaseUrl(bool $secure): string
    {
        $url = HostDefaults::siteUrl();
        if ($url !== null) {
            if ($secure) {
                /** @var array<string, string|int>|false $parts */
                $parts = parse_url($url);

                if (is_array($parts) && isset($parts['host']) && is_string($parts['host'])) {
                    $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
                    $path = isset($parts['path']) && is_string($parts['path']) ? $parts['path'] : '';

                    return 'https://' . $parts['host'] . $port . $path;
                }
            }

            return $url;
        }

        $scheme = $secure
            ? 'https'
            : ((($_SERVER['HTTPS'] ?? 'off') !== 'off') ? 'https' : 'http');

        // Validate host to prevent host-header injection
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));

        if (!preg_match('/^[A-Za-z0-9.\-]+(?::(\d{1,5}))?$/', $host, $matches)) {
            $host = 'localhost';
        } elseif (isset($matches[1]) && ((int) $matches[1] < 1 || (int) $matches[1] > 65535)) {
            $host = 'localhost';
        }

        return $scheme . '://' . $host;
    }
}
