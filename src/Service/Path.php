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

use Xoops\Helpers\Contracts\PathLocatorInterface;
use Xoops\Helpers\Provider\DefaultPathLocator;
use Xoops\Helpers\Utility\Filesystem;

/**
 * Static facade for XOOPS path resolution.
 *
 * Zero-config: works out of the box using XOOPS constants.
 * Override via Path::use() for testing or custom installations.
 *
 * Usage:
 *   Path::base();                       // XOOPS_ROOT_PATH
 *   Path::storage('caches/xmf');        // XOOPS_VAR_PATH/caches/xmf
 *   Path::uploads('images/logo.png');   // XOOPS_UPLOAD_PATH/images/logo.png
 *   Path::module('news', 'class');      // XOOPS_ROOT_PATH/modules/news/class
 */
final class Path
{
    private static ?PathLocatorInterface $locator = null;

    /**
     * Inject a custom path locator (useful for testing).
     */
    public static function use(PathLocatorInterface $locator): void
    {
        self::$locator = $locator;
    }

    /**
     * Reset to the default locator.
     */
    public static function reset(): void
    {
        self::$locator = null;
    }

    public static function base(string $path = ''): string
    {
        return self::locator()->basePath($path);
    }

    public static function public(string $path = ''): string
    {
        return self::locator()->publicPath($path);
    }

    public static function storage(string $path = ''): string
    {
        return self::locator()->storagePath($path);
    }

    /** @internal A custom locator can still inherit the default root-based storage path. */
    public static function hasCustomStorage(): bool
    {
        return self::$locator !== null
            && (new \ReflectionMethod(self::$locator, 'storagePath'))->getDeclaringClass()->getName() !== DefaultPathLocator::class;
    }

    public static function uploads(string $path = ''): string
    {
        return self::locator()->uploadsPath($path);
    }

    /**
     * Filesystem path under a module's uploads subfolder (the counterpart of Url::moduleUpload()).
     *
     * e.g. moduleUpload('quotes', 'author') -> XOOPS_UPLOAD_PATH/quotes/author
     */
    public static function moduleUpload(string $dirname, string $path = ''): string
    {
        $sub = $dirname . ($path !== '' ? '/' . ltrim($path, '/') : '');

        return self::locator()->uploadsPath($sub);
    }

    public static function modules(string $path = ''): string
    {
        return self::locator()->modulesPath($path);
    }

    public static function themes(string $path = ''): string
    {
        return self::locator()->themesPath($path);
    }

    public static function module(string $dirname, string $path = ''): string
    {
        return self::locator()->modulePath($dirname, $path);
    }

    public static function theme(string $name, string $path = ''): string
    {
        return self::locator()->themePath($name, $path);
    }

    /**
     * Resolve the path to a module language file with English fallback.
     *
     * Checks for the file in the requested language directory first.
     * Falls back to 'english' if the language-specific file does not exist.
     * Returns the primary (most specific) path if neither file exists,
     * so the caller can handle a missing file in the normal way.
     *
     * Replaces the standard XOOPS boilerplate:
     *
     *   // Old — 6 lines, XOOPS_ROOT_PATH repeated 4 times
     *   $f = XOOPS_ROOT_PATH . '/modules/' . $dir . '/language/' . $lang . '/main.php';
     *   if (!is_file($f) && $lang !== 'english') {
     *       $f = XOOPS_ROOT_PATH . '/modules/' . $dir . '/language/english/main.php';
     *   }
     *
     *   // New — one line
     *   $f = Path::languageFile($dir, $lang, 'main.php');
     *
     * @param string $dirname  Module directory name
     * @param string $language Language code (e.g. 'english', 'french')
     * @param string $file     Filename within the language directory (e.g. 'main.php')
     */
    public static function languageFile(string $dirname, string $language, string $file): string
    {
        // No file has a NUL byte in its name, and is_file() throws on one as of PHP 8.6.
        $isFile = static fn(string $path): bool => !str_contains($path, "\0") && is_file($path);
        $primary = self::module($dirname, 'language/' . $language . '/' . $file);

        if ($isFile($primary)) {
            return $primary;
        }

        if ($language !== 'english') {
            $fallback = self::module($dirname, 'language/english/' . $file);

            if ($isFile($fallback)) {
                return $fallback;
            }
        }

        return $primary;
    }

    private static function locator(): PathLocatorInterface
    {
        return self::$locator ??= new DefaultPathLocator();
    }

    /**
     * Real path of "<baseDir>/<language>/<file>", else of "<baseDir>/<fallback>/<file>", else null.
     *
     * For any folder laid out by language (module language files, theme language files,
     * help pages). A language or fallback is used only as a plain ASCII folder name (letters,
     * digits, "_", "-" and "."; not "." or ".."), so "../x", a NUL byte or a non-ASCII name
     * is never used; $file may have subfolders but no ".." segment. A link that
     * leads outside $baseDir is refused, and a missing file gives null without a warning.
     */
    public static function resolveLocalizedFile(string $baseDir, string $language, string $file, string $fallback = 'english'): ?string
    {
        $file = ltrim(str_replace('\\', '/', $file), '/');

        foreach (array_unique([$language, $fallback]) as $candidate) {
            if (
                preg_match('/\A[A-Za-z0-9_.-]+\z/', $candidate) === 1 && $candidate !== '.' && $candidate !== '..'
                && null !== ($path = Filesystem::resolveFileWithin($baseDir, $candidate . '/' . $file))
            ) {
                return $path;
            }
        }

        return null;
    }
}
