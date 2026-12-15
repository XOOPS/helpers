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

final class LocalizedFile
{
    /**
     * Real path of "<baseDir>/<language>/<file>", else of "<baseDir>/<fallback>/<file>", else null.
     *
     * For any folder laid out by language (module language files, theme language files,
     * help pages). A language or fallback is used only as a plain ASCII folder name (letters,
     * digits, "_", "-" and "."; not "." or ".."), so "../x", a NUL byte or a non-ASCII name
     * is never used; $file may have subfolders but no ".." segment. A link that
     * leads outside $baseDir is refused, and a missing file gives null without a warning.
     */
    public static function resolve(string $baseDir, string $language, string $file, string $fallback = 'english'): ?string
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
