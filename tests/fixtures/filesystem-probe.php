<?php
/**
 * Controlled file operations for isolated filesystem conformance tests.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Tests
 * @package   Helpers
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=1);

namespace Xoops\Helpers\Utility;

// Loaded only in a fresh test process, before the helper resolves these functions.
final class FilesystemProbe
{
    public static ?string $unmeasurable = null;
    public static ?\Closure $open = null;
    public static ?\Closure $read = null;
    public static ?\Closure $write = null;
    public static ?\Closure $rename = null;
    public static ?\Closure $link = null;
    public static ?\Closure $chmod = null;
    public static ?\Closure $scandir = null;
    public static ?\Closure $lstat = null;
    public static ?\Closure $mkdir = null;
    public static ?\Closure $isLink = null;
    public static ?\Closure $readlink = null;
    public static ?\Closure $symlink = null;
    public static ?\Closure $stat = null;
    public static ?\Closure $realpath = null;
}

function realpath(string $path): string|false
{
    return (FilesystemProbe::$realpath ?? \realpath(...))($path);
}

/** @return array<int|string, int>|false */
function stat(string $filename): array|false
{
    return (FilesystemProbe::$stat ?? \stat(...))($filename);
}

function is_link(string $filename): bool
{
    return (FilesystemProbe::$isLink ?? \is_link(...))($filename);
}

function readlink(string $path): string|false
{
    return (FilesystemProbe::$readlink ?? \readlink(...))($path);
}

function symlink(string $target, string $link): bool
{
    return (FilesystemProbe::$symlink ?? \symlink(...))($target, $link);
}

function mkdir(string $directory, int $permissions = 0777, bool $recursive = false): bool
{
    return (FilesystemProbe::$mkdir ?? \mkdir(...))($directory, $permissions, $recursive);
}

/** @return array<int|string, int>|false */
function lstat(string $filename): array|false
{
    return (FilesystemProbe::$lstat ?? \lstat(...))($filename);
}

function filesize(string $filename): int|false
{
    return realpath($filename) === FilesystemProbe::$unmeasurable ? false : \filesize($filename);
}

function fopen(string $path, string $mode)
{
    return (FilesystemProbe::$open ?? \fopen(...))($path, $mode);
}

function fread($stream, int $length): string|false
{
    return (FilesystemProbe::$read ?? \fread(...))($stream, $length);
}

function fwrite($stream, string $data): int|false
{
    return (FilesystemProbe::$write ?? \fwrite(...))($stream, $data);
}

function rename(string $from, string $to): bool
{
    return (FilesystemProbe::$rename ?? \rename(...))($from, $to);
}

function link(string $from, string $to): bool
{
    return (FilesystemProbe::$link ?? \link(...))($from, $to);
}

function chmod(string $filename, int $permissions): bool
{
    return (FilesystemProbe::$chmod ?? \chmod(...))($filename, $permissions);
}

/** @return list<string>|false */
function scandir(string $directory): array|false
{
    return (FilesystemProbe::$scandir ?? \scandir(...))($directory);
}
