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

namespace Xoops\Helpers\Utility;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * Filesystem utility helpers.
 *
 * Provides file and directory operations including JSON I/O,
 * MIME detection, recursive operations, and zip archiving.
 */
final class Filesystem
{
    /** Default cap on the total uncompressed size unzip() extracts (1 GiB). */
    public const UNZIP_MAX_BYTES = 1024 ** 3;

    /**
     * Whether a path holds a NUL byte, so that no file can be named by it.
     *
     * Every public method checks its paths with this first and reports a failure:
     * the filesystem functions throw a ValueError on such a path, all of them
     * as of PHP 8.6.
     */
    private static function hasNul(string ...$paths): bool
    {
        return str_contains(implode('', $paths), "\0");
    }

    /**
     * Read a file in chunks, calling a callback for each chunk.
     *
     * Return false from the callback to stop reading.
     *
     * @param string   $path      File path
     * @param int      $chunkSize Bytes per chunk
     * @param callable $callback  Receives chunk string; return false to stop
     */
    public static function readChunked(string $path, int $chunkSize, callable $callback): bool
    {
        if ($chunkSize < 1 || self::hasNul($path)) {
            return false;
        }

        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $ok = true;

        try {
            while (!feof($handle)) {
                $chunk = fread($handle, $chunkSize);

                if ($chunk === false) {
                    $ok = false;
                    break;
                }

                // fread() can return '' at EOF before feof() flips — don't emit
                // a trailing empty chunk to the callback.
                if ($chunk === '') {
                    break;
                }

                if ($callback($chunk) === false) {
                    break;
                }
            }
        } finally {
            fclose($handle);
        }

        return $ok;
    }

    /**
     * Read and decode a JSON file.
     *
     * @return array<string, mixed>|null Decoded data or null on failure
     */
    public static function readJson(string $path): ?array
    {
        // Quietly: an unknown stream wrapper or an open_basedir limit gives null, not a warning.
        $json = self::hasNul($path) ? false : self::quietly(
            static fn (): string|false => is_file($path) && is_readable($path) ? file_get_contents($path) : false,
        );

        if ($json === false || !str_starts_with(ltrim($json), '{')) {
            return null;
        }

        $data = json_decode($json, true);

        // Contract is an object (associative array), per the @return type — a
        // bare JSON list (e.g. "[1,2,3]") is not a valid config object.
        return is_array($data) ? $data : null;
    }

    /**
     * Encode data and write it to a JSON file.
     *
     * Written through putAtomic(), so the process must be able to create entries in the
     * file's folder: where it can write only the existing file, the result is false and
     * the file is unchanged. Replacement preserves permission bits but does not
     * copy the original file's owner or access control list.
     *
     * @param string $path  File path
     * @param mixed  $data  Data to encode
     * @param int    $flags JSON encoding flags
     */
    public static function putJson(string $path, mixed $data, int $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES): bool
    {
        $json = self::hasNul($path) ? false : json_encode($data, $flags);

        if ($json === false) {
            return false;
        }

        return self::putAtomic($path, $json . "\n");
    }

    /**
     * Detect the MIME type of a file using finfo.
     */
    public static function mimeType(string $path): ?string
    {
        if (self::hasNul($path) || !file_exists($path) || !function_exists('finfo_open')) {
            return null;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);

        if ($finfo === false) {
            return null;
        }

        // No finfo_close(): the object is freed when it goes out of scope, and the
        // call is deprecated as of PHP 8.5.
        $mime = finfo_file($finfo, $path);

        return $mime !== false ? $mime : null;
    }

    /**
     * Get the file extension (lowercase).
     */
    public static function extension(string $path): string
    {
        return self::hasNul($path) ? '' : strtolower(pathinfo($path, PATHINFO_EXTENSION));
    }

    /**
     * Check if a file is an image by extension or MIME type.
     */
    public static function isImage(string $filename): bool
    {
        $imageExtensions = ['jpg', 'jpeg', 'gif', 'png', 'bmp', 'webp', 'avif', 'svg'];

        if (in_array(self::extension($filename), $imageExtensions, true)) {
            return true;
        }

        $mime = self::mimeType($filename);

        return is_string($mime) && str_starts_with($mime, 'image/');
    }

    /**
     * Check if a directory and all its contents are writable.
     *
     * Directory links and junctions are checked as entries; their targets are not.
     * Takes a local path: a stream URL (file://) returns false, as in copyDirectory().
     */
    public static function isWritableRecursive(string $directory): bool
    {
        // is_dir() before realpath(): it is false for '', which realpath() turns into the
        // working directory.
        if (self::hasNul($directory) || !is_dir($directory)) {
            return false;
        }

        // Canonical, so isLinked() tells a link from a relative or linked-parent path.
        $real = realpath($directory);

        if ($real === false || !is_writable($real)) {
            return false;
        }

        $directory = rtrim($real, DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/');
        $entries = scandir($real);

        if ($entries === false) {
            return false;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $entry;

            // A directory link is checked as an entry, not followed: a link to an
            // ancestor would recurse until the path grows too long.
            if (is_dir($path) && !self::isLinked($path)) {
                if (!self::isWritableRecursive($path)) {
                    return false;
                }
            } elseif (!is_writable($path)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Create a directory, optionally recursively.
     *
     * True when the directory exists afterwards, also when another process created it
     * first. Native mkdir() warnings are handled locally, even when the caller's
     * error handler would throw.
     */
    public static function mkdir(string $directory, int $mode = 0775, bool $recursive = true): bool
    {
        if (self::hasNul($directory)) {
            return false;
        }

        if (is_dir($directory)) {
            return true;
        }

        // Quietly: a folder another process just made is no error to report.
        return self::quietly(static fn (): bool => mkdir($directory, $mode, $recursive)) || is_dir($directory);
    }

    /**
     * Copy a single file, creating the destination directory if needed.
     *
     * For directories use copyDirectory().
     */
    public static function copy(string $source, string $destination): bool
    {
        if (self::hasNul($source, $destination) || !is_file($source)) {
            return false;
        }

        $dir = \dirname($destination);

        if (!is_dir($dir) && !self::mkdir($dir)) {
            return false;
        }

        return @copy($source, $destination);
    }

    /**
     * Delete a single file, symlink or junction, never a link's target. Returns true
     * if already absent.
     *
     * Refuses real directories — use deleteDirectory() for those.
     */
    public static function delete(string $path): bool
    {
        // lstat(), unlike file_exists() and is_link(), also sees a junction whose target is gone.
        if (self::hasNul($path) || @lstat($path) === false) {
            return true;
        }

        // "dir/." and "dir/.." name a directory, but realpath() drops the dot entry, so
        // isLinked() would take the directory for a link and removeLink() would rmdir() it.
        if (\in_array(basename($path), ['.', '..'], true)) {
            return false;
        }

        // isLinked() compares against realpath(), so it needs a canonical path: resolve the
        // parent, keep the entry itself unresolved.
        $parent = self::safeRealpath(dirname($path));
        $entry = $parent === false ? false : rtrim($parent, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . basename($path);

        // Not a directory: a file, or a dangling junction that only removeLink()'s rmdir() removes.
        return $entry !== false && self::isLinked($entry)
            ? self::removeLink($entry)
            : !is_dir($path) && self::removeLink($path);
    }

    /**
     * Remove a link itself. Windows removes a directory symlink or a junction with rmdir(),
     * which, unlike on a real directory, leaves the target alone.
     */
    private static function removeLink(string $path): bool
    {
        return @unlink($path) || @rmdir($path);
    }

    /**
     * Move/rename a single file, creating the destination directory if needed.
     *
     * Falls back to copy-then-delete when rename() cannot cross filesystems
     * (e.g. moving between devices/mount points), mirroring moveDirectory().
     * For directories use moveDirectory().
     */
    public static function move(string $source, string $destination): bool
    {
        if (self::hasNul($source, $destination) || !is_file($source)) {
            return false;
        }

        $dir = \dirname($destination);

        if (!is_dir($dir) && !self::mkdir($dir)) {
            return false;
        }

        if (@rename($source, $destination)) {
            return true;
        }

        // Cross-filesystem fallback: copy then remove the source.
        if (@copy($source, $destination)) {
            return @unlink($source);
        }

        return false;
    }

    /**
     * Alias of move() for call sites that read more naturally as a rename.
     */
    public static function rename(string $source, string $destination): bool
    {
        return self::move($source, $destination);
    }

    /**
     * Create a directory and drop an anti-listing index.html guard.
     *
     * Matches the XOOPS convention: the guard contains the JS history-back
     * redirect that modules currently write by hand after each mkdir. An existing
     * regular guard file is left as it is; a link in its place fails. A new guard is
     * written in full before it appears under its name (see publishNew()), so a reader
     * never sees half a guard.
     *
     * Uses mkdir() for directory creation. A failed creation returns false unless
     * another process created the directory first.
     */
    public static function secureDir(string $directory, int $mode = 0775): bool
    {
        // A NUL refuses before any file call (link()/fopen() throw on one).
        if (self::hasNul($directory) || !self::mkdir($directory, $mode)) {
            return false;
        }

        return self::publishNew(
            // A "\" ends a POSIX name: only separators are trimmed.
            rtrim($directory, DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/') . DIRECTORY_SEPARATOR . 'index.html',
            '<script>history.go(-1);</script>',
        );
    }

    /**
     * Create $path with $content unless it already exists: true when it is (now) a regular
     * file, false when a link or anything else holds the name.
     *
     * The content goes to a temporary file in the same folder and is published with a hard
     * link, which, unlike rename(), fails when the name is taken, so a file another process
     * published first is kept. If link() is unavailable or fails for any reason, rename()
     * is attempted only if the name still appears free. Another file published between
     * that check and the rename can be replaced. The guard always appears complete.
     */
    private static function publishNew(string $path, string $content): bool
    {
        // File type bits of whatever holds the name now, or null for nothing.
        $type = static function () use ($path): ?int {
            clearstatcache(true, $path);
            $stat = self::safeLstat($path);

            return $stat === false ? null : $stat['mode'] & 0170000;
        };

        if ($type() !== null) {
            return $type() === 0100000;
        }

        $tmp = dirname($path) . DIRECTORY_SEPARATOR . '.' . bin2hex(random_bytes(8)) . '.tmp';
        $out = self::quietly(static fn () => fopen($tmp, 'xb'));

        if ($out === false) {
            return false;
        }

        try {
            $written = fwrite($out, $content) === strlen($content) && fflush($out);
            $written = fclose($out) && $written;

            // A failed link() or rename() warns. The warning is kept from the error handler,
            // which could throw past the rename fallback and the removal of the staged file.
            if ($written && !(function_exists('link') && self::quietly(static fn (): bool => link($tmp, $path))) && $type() === null) {
                // Check-then-rename can replace a file a concurrent writer published in between.
                // PHP has no rename that refuses an existing name; secureDir() writers publish the
                // same complete guard, so only a different file published in that moment is lost.
                self::quietly(static fn (): bool => rename($tmp, $path));
            }
        } finally {
            if (is_resource($out)) {
                fclose($out);
            }
            is_file($tmp) && self::quietly(static fn (): bool => unlink($tmp));
        }

        return $type() === 0100000;
    }

    /**
     * Recursively delete a directory and all its contents.
     *
     * A linked root (symlink or junction), a path ending in "." or ".." and a filesystem
     * root are refused (false, nothing deleted): deleting through a linked root would empty
     * its target. Use delete() to remove a link itself. Links inside the tree are removed,
     * never followed. That check runs on each path before the delete it guards, and PHP has
     * no descriptor-relative unlink: a directory swapped for a link in between is deleted
     * through. Do not delete a tree that an untrusted party can modify concurrently.
     */
    public static function deleteDirectory(string $directory): bool
    {
        $real = self::unlinkedRealDirectory($directory);

        return $real !== false && self::deleteTree($real);
    }

    private static function deleteTree(string $directory): bool
    {
        $entries = scandir($directory);

        if ($entries === false) {
            return false;
        }

        foreach (array_diff($entries, ['.', '..']) as $entry) {
            $path = $directory . DIRECTORY_SEPARATOR . $entry;

            // Remove links (junctions too) themselves — never follow into external trees
            $removed = match (true) {
                self::isLinked($path) => self::removeLink($path),
                is_dir($path) => self::deleteTree($path),
                // A dangling junction is neither isLinked() nor is_dir(); only rmdir() removes it.
                default => self::removeLink($path),
            };

            if (!$removed) {
                return false;
            }
        }

        return @rmdir($directory);
    }

    /**
     * Recursively copy a directory.
     *
     * Directory links are recreated as links with the same target, never descended into,
     * so a link cycle cannot multiply the copy. A destination that resolves to the source,
     * inside it, or to one of its ancestors is refused (false, nothing written).
     * A link already inside the destination is never written through (false), except a
     * directory link identical to the one being copied, so a repeated copy succeeds.
     *
     * On Windows, PHP's readlink() returns a relative link's target as a resolved absolute
     * path, so the original relative text is lost. A directory link whose target is a source
     * directory, or inside one (a folder skip leaves out too), is therefore refused (false,
     * the entries copied before it stay in place),
     * as its copy would point into the source; one leading outside the source is recreated
     * as an absolute link to the same directory.
     *
     * The checks run before the writes they guard: do not copy from or into a tree that an
     * untrusted party can modify concurrently. Copy a snapshot into a fresh private
     * directory instead.
     *
     * Options (an unknown key throws InvalidArgumentException, so a typing error never
     * silently selects a default):
     *  - links:    'copy' (default, as above) or 'fail': any link or junction in the source,
     *              or in a folder named by the source or destination path (a ".." returns to
     *              the folder before it), fails the whole call, and each file is opened only
     *              when lstat() and fstat() agree it is the regular file named, then written
     *              with putAtomic(), which replaces a destination file (a hard link too)
     *              instead of writing into it.
     *  - skip:     callable(string $relativePath, bool $isDir): bool returning true for an
     *              entry to leave out.
     *  - fileMode: mode applied to every copied file (default: as copied).
     *  - dirMode:  mode for created directories (default 0775; Windows ignores it). On POSIX
     *              it is taken less the umask as for mkdir() and, where umask() is available,
     *              less the umask in force when the copy began too, so a callback that loosens
     *              the umask widens no directory. Where umask() is available, one that so
     *              withholds owner write or search (0555, or any mode under a umask of 0200)
     *              is set once that directory's entries are copied.
     *  - onFile:   callable(string $destinationFile): void, called after each file is written,
     *              so a caller can name the files a failed copy already wrote. A callback
     *              that replaces a folder from the destination root down to the file, or
     *              a parent created above that root, fails the copy before the next entry
     *              is written when the change is detectable by device and inode or a link.
     *
     * @param array{links?: 'copy'|'fail', skip?: callable(string, bool): bool, fileMode?: int|null, dirMode?: int, onFile?: callable(string): void} $options
     *
     * @throws \InvalidArgumentException for an unknown option or an invalid value
     */
    public static function copyDirectory(string $source, string $destination, array $options = []): bool
    {
        $options = self::copyOptions($options);
        // Read before any callback runs, so a callback that loosens the umask widens no folder
        // of the copy. Null where umask() is disabled: the mask is then unknown.
        $options['umask'] = function_exists('umask') ? umask() : null;

        // Checked on the paths as given: realpath('') is the working directory.
        if (self::hasNul($source, $destination) || !is_dir($source) || $destination === '') {
            return false;
        }

        // With links 'fail' the walk that checks every named folder for a link is the walk
        // that resolves the path, so a ".." cannot lead the copy through a link it never saw.
        if ($options['links'] === 'fail') {
            $walked = self::unlinkedPath($source);
            $realSource = $walked === null ? false : realpath($walked);
            $realDest = self::unlinkedPath($destination);
        } else {
            $realSource = realpath($source);
            $realDest = self::resolvePath($destination);
        }

        if ($realSource === false || $realDest === null) {
            return false;
        }

        $separators = DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/';
        $prefix = self::comparablePath(rtrim($realSource, $separators)) . '/';
        $destPrefix = self::comparablePath(rtrim($realDest, $separators)) . '/';

        // Either nesting direction is refused before the first write: a destination inside
        // the source would walk its own output, and a destination that holds the source
        // ("p/c" into "p") would write the source's entries over its own parent.
        if (str_starts_with($destPrefix, $prefix) || str_starts_with($prefix, $destPrefix)) {
            return false;
        }

        $sourceIds = [];
        $selected = [];

        // A destination that does not exist yet holds no file that could alias a source file.
        if (!self::collectSourceIds($realSource, $sourceIds, self::quietly(static fn (): bool => file_exists($realDest)), $options, $selected)) {
            return false;
        }

        // An alias no path check sees (a bind mount, a UNC path to a local folder) is caught
        // by identity: no existing ancestor of the destination may be a source directory.
        $path = $realDest;
        $reachable = false;

        while (true) {
            // Quietly: an ancestor above an open_basedir limit reads as absent.
            $exists = self::quietly(static fn (): bool => file_exists($path));
            $reachable = $reachable || $exists;
            $id = $exists ? self::identity($path) : null;

            if ($id !== null && isset($sourceIds[$id])) {
                return false;
            }

            $parent = dirname($path);

            if ($parent === $path) {
                break;
            }

            $path = $parent;
        }

        // No folder on the way can be read (all of it above an open_basedir limit, a drive
        // or share that cannot be found): nothing can be made there.
        if (!$reachable) {
            return false;
        }

        // The checked paths are the ones used: mkdir() would apply a ".." in $destination
        // lexically ("src/link/../out" makes src/out) where the check followed the link.
        $created = [];

        return self::copyTree($realSource, $realDest, $sourceIds, $created, $options, $selected);
    }

    /**
     * True for a link, and for any entry that resolves somewhere other than where it sits
     * in a canonical parent: a Windows junction is neither is_link() nor is_dir() to PHP.
     */
    private static function isLinked(string $path): bool
    {
        if (is_link($path)) {
            return true;
        }

        $real = realpath($path);

        return $real !== false && self::comparablePath($real) !== self::comparablePath($path);
    }

    /**
     * Collect the identity of every directory copyTree() will read, and of each directory a
     * skip callback leaves out (not walked), and, with $withFiles,
     * of every file it will read (through a file link, the target it reads). Directory
     * links and junctions are skipped as copyTree() skips them. False when a directory
     * contains itself further down (a bind mount of an ancestor), which the copy would
     * follow without end.
     *
     * @param array<string, true> $ids
     * @param array{links: string, skip: callable|null} $options
     * @param array<string, true> $selected paths admitted by a skip callback
     * @param array<string, true> $ancestors
     */
    private static function collectSourceIds(string $directory, array &$ids, bool $withFiles, array $options, array &$selected, string $relative = '', array $ancestors = []): bool
    {
        $id = self::identity($directory);

        if ($id !== null) {
            if (isset($ancestors[$id])) {
                return false;
            }

            $ids[$id] = $ancestors[$id] = true;
        }

        $entries = scandir($directory);

        if ($entries === false) {
            return false;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = rtrim($directory, DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/') . DIRECTORY_SEPARATOR . $entry;

            $linked = self::isLinked($path);
            $rel = $relative === '' ? $entry : $relative . '/' . $entry;
            $type = $options['links'] === 'fail' || $options['skip'] !== null
                ? self::quietly(static fn (): string|false => filetype($path)) : null;
            if ($options['skip'] !== null) {
                if (($options['skip'])($rel, !$linked && $type === 'dir') === true) {
                    // A folder left out is not walked, but it is still the source: its own
                    // identity is kept, so a Windows link to it by another name is refused.
                    if (!$linked && $type === 'dir' && ($skippedId = self::identity($path)) !== null) {
                        $ids[$skippedId] = true;
                    }
                    continue;
                }
                $selected[$path] = true;
            }
            if ($options['links'] === 'fail' && ($linked || in_array($type, [false, 'link', 'unknown'], true))) {
                return false;
            }

            if (is_dir($path)) {
                if (!$linked && !self::collectSourceIds($path, $ids, $withFiles, $options, $selected, $rel, $ancestors)) {
                    return false;
                }
            } elseif ($withFiles && ($fileId = self::identity($path)) !== null) {
                $ids[$fileId] = true;
            }
        }

        return true;
    }

    /**
     * Identities catch what paths cannot (bind mounts): a destination directory that is any
     * source directory would overwrite the source, and a source directory that is one the
     * copy created would walk the output.
     *
     * @param array<string, true> $sourceIds identities of every source directory
     * @param array<string, true> $selected paths admitted by a skip callback
     * @param array<string, true> $created   identities of every destination directory so far
     * @param array{links: string, skip: callable|null, fileMode: int|null, dirMode: int, onFile: callable|null, umask: int|null} $options
     * @param list<array{string, string|null}> $enclosing destination folders around this one, with their identities
     */
    private static function copyTree(string $source, string $destination, array $sourceIds, array &$created, array $options, array $selected, array $enclosing = []): bool
    {
        $sourceId = self::identity($source);

        if ($sourceId !== null && isset($created[$sourceId])) {
            return false;
        }

        // A mode that keeps the owner from writing or searching (a dirMode of 0555, or a
        // umask of 0200) would stop the copy in its own folders: each folder it creates,
        // missing ancestors too, is made one at a time and opened to the owner (chmod() is
        // not masked) before anything goes into it, and given the mode mkdir() would have
        // made once its entries are in place; a folder whose mode cannot be set fails the
        // copy. (Windows mkdir() ignores the mode, where chmod() would set the read-only
        // attribute.) The mask is the one the copy began with and the one in force now
        // together, and every folder is made with dirMode less it: a callback that loosens
        // the umask widens no folder, and one that tightens it still has its folders opened.
        // With the mask unknown (umask() disabled) nothing is opened: only mkdir(), which
        // applies the real umask, sets a mode, so no folder is made wider than it allows.
        // Only a folder this call's own mkdir() made is opened and set: one another process
        // made meanwhile keeps its mode, and is used if it lets the copy in. A made folder is
        // set only while it is still the one made (device and inode): one a callback moved
        // away and replaced keeps the replacement's mode, and the copy fails.
        $dirMode = $options['dirMode'];
        $umask = $options['umask'] === null ? null : $options['umask'] | umask();
        $mode = $umask === null ? $dirMode : $dirMode & ~$umask;
        $open = $umask !== null && DIRECTORY_SEPARATOR === '/' && ($mode & 0300) !== 0300;
        $trackParents = $options['onFile'] !== null && $enclosing === [];
        $missingDirs = [];
        if ($open || $trackParents) {
            for ($dir = $destination; !is_dir($dir) && dirname($dir) !== $dir; $dir = dirname($dir)) {
                $missingDirs[] = $dir;
            }
        }

        $copied = true;
        $madeDirs = [];
        try {
            // The shallowest first: each is made inside a folder already opened.
            foreach ($open ? array_reverse($missingDirs) : [] as $dir) {
                if (!$copied) {
                    break;
                }
                // Quietly: a folder another process just made is no error to report.
                if (self::quietly(static fn (): bool => mkdir($dir, $mode | 0300))) {
                    // A setgid bit inherited from the parent (Linux) is kept in both mode
                    // changes, so folders made inside keep the parent's group; a chmod() that
                    // drops it (a user outside the group) fails the copy before anything goes in.
                    $setgid = self::quietly(static fn (): int|false => fileperms($dir));
                    $setgid = $setgid === false ? 0 : $setgid & 02000;
                    $madeDirs[] = [$dir, self::identity($dir), $setgid];
                    $copied = self::chmodKeeping($dir, $mode | 0300, $setgid);
                } else {
                    $copied = is_dir($dir);
                }
            }
            $copied = $copied && self::mkdir($destination, $mode) && is_dir($destination);
            if ($copied && $trackParents) {
                // copyEntries adds the destination itself. Include its newly created parents too.
                foreach (array_slice($missingDirs, 1) as $parent) {
                    $enclosing[] = [$parent, self::identity($parent)];
                }
            }
            $copied = $copied
                && self::copyEntries($source, $destination, $sourceIds, $created, $options, $selected, $enclosing);
        } finally {
            $restored = true;
            // The deepest first: a folder's parent may lose owner search once set. The caches are
            // cleared first, as after a callback (see copyEntries()): a callback that threw has
            // not reached that check, and a folder put in place of one made here is not set.
            if ($madeDirs !== []) {
                clearstatcache(true);
            }
            foreach (array_reverse($madeDirs) as [$dir, $id, $setgid]) {
                $restored = $id !== null && !is_link($dir) && self::identity($dir) === $id
                    && self::chmodKeeping($dir, $mode, $setgid) && $restored;
            }
        }

        return $copied && $restored;
    }

    /**
     * copyTree() inside a destination directory that exists.
     *
     * @param array<string, true> $sourceIds
     * @param array<string, true> $created
     * @param array{links: string, skip: callable|null, fileMode: int|null, dirMode: int, onFile: callable|null, umask: int|null} $options
     * @param array<string, true> $selected
     * @param list<array{string, string|null}> $enclosing destination folders around this one, with their identities
     */
    private static function copyEntries(string $source, string $destination, array $sourceIds, array &$created, array $options, array $selected, array $enclosing = []): bool
    {
        $separators = DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/';
        $destinationId = self::identity($destination);
        $chain = [...$enclosing, [$destination, $destinationId]];

        if ($destinationId !== null) {
            if (isset($sourceIds[$destinationId])) {
                return false;
            }

            $created[$destinationId] = true;
        }

        $entries = scandir($source);

        if ($entries === false) {
            return false;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            // Trimmed so a root ("C:\", "/") does not double the separator isLinked() compares.
            $srcPath = rtrim($source, $separators) . DIRECTORY_SEPARATOR . $entry;
            $dstPath = rtrim($destination, $separators) . DIRECTORY_SEPARATOR . $entry;
            if ($options['skip'] !== null && !isset($selected[$srcPath])) {
                continue;
            }

            $isLink = self::isLinked($srcPath)
                || self::quietly(static fn (): string|false => filetype($srcPath)) === 'unknown';
            if ($isLink && $options['links'] === 'fail') {
                $copied = false;
            } elseif (is_link($srcPath) && is_dir($srcPath)) {
                $copied = self::copyDirectoryLink($srcPath, $dstPath, $sourceIds);
            } elseif (!is_link($srcPath) && self::isLinked($srcPath)) {
                // A junction cannot be recreated portably, and following it could loop.
                $copied = false;
            } elseif (self::isLinked($dstPath)) {
                // An existing link could lead back into the source or anywhere else.
                $copied = false;
            } elseif (is_dir($srcPath)) {
                $copied = self::copyTree($srcPath, $dstPath, $sourceIds, $created, $options, $selected, $chain);
            } else {
                if ($options['links'] === 'fail') {
                    // The mode is set on the staged file, before the file appears.
                    $written = $copied = self::copyRegularFileStrict($srcPath, $dstPath, $options['fileMode']);
                } else {
                    // The mode is set after the copy: a file whose mode fails is still written.
                    $written = self::copyFileInto($srcPath, $dstPath, $sourceIds);
                    $fileMode = $options['fileMode'];
                    $copied = $written
                        && ($fileMode === null || self::quietly(static fn (): bool => chmod($dstPath, $fileMode)));
                }

                if ($written && $options['onFile'] !== null) {
                    ($options['onFile'])($dstPath);
                    // A callback that moved this folder, or one around it, away (and put
                    // another, or a link, in its place) would have the next entries written into
                    // a folder the copy did not make, and the ones before it missing: the copy
                    // fails instead, before the next entry. Checked here, right after the
                    // callback, so each folder is checked once per file. Where the filesystem
                    // gives no identity (no inode), a folder put in place is not seen: failing
                    // there would fail every copy with onFile. The stat and realpath caches are
                    // cleared first, all of them: a callback that read a folder and had another
                    // process replace it, or a folder above it, would otherwise be answered from
                    // the cache (a realpath entry per folder would leave the ones above it).
                    clearstatcache(true);
                    foreach ($chain as [$dir, $id]) {
                        if (self::isLinked($dir) || !is_dir($dir) || self::identity($dir) !== $id) {
                            return false;
                        }
                    }
                }
            }

            if (!$copied) {
                return false;
            }
        }

        return true;
    }

    /** Check every named component before canonicalisation can hide a link. */
    private static function hasLinkedComponent(string $path, bool $refuseParent = true): bool
    {
        if ($path === '' || str_contains($path, '://')) {
            return true;
        }
        while (dirname($path) !== $path) {
            $name = basename($path);
            if ($refuseParent && $name === '..') {
                return true;
            }
            $parent = dirname($path);
            // A folder above an open_basedir limit resolves to false here; it is not checked.
            $realParent = self::safeRealpath($parent);
            if ($realParent !== false && $name !== '.' && $name !== '..') {
                $entry = rtrim($realParent, DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/') . DIRECTORY_SEPARATOR . $name;
                if (self::isLinked($entry) || (self::safeLstat($entry) !== false && realpath($entry) === false)) {
                    return true;
                }
            }
            $path = $parent;
        }
        return false;
    }

    /**
     * The absolute path $path names, found by one walk that is both the check and the
     * resolution, or null. The longest leading part without ".." that realpath() resolves
     * (whatever its root: a drive, a share, the working directory) must hold no link, as
     * hasLinkedComponent() checks it; from there the rest is followed one name at a time.
     * Each name must be a folder that is not a link or junction, or not exist: a name that
     * does not exist is taken as written, so the rest can be created later. The root is
     * the path's own (a share, a drive, the working directory), and no ".." climbs above
     * a share, drive or filesystem root: a share that cannot be reached gives a path on
     * that share, never a local folder.
     */
    private static function unlinkedPath(string $path): ?string
    {
        if ($path === '' || self::hasNul($path) || str_contains($path, '://')) {
            return null;
        }

        $separators = DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/';
        $windows = DIRECTORY_SEPARATOR === '\\';

        // The root the path starts from; nothing below resolves outside it. Windows: a share
        // (\\server\share), a drive ("C:\", and "C:", which PHP reads as the same root), the
        // current drive (\); a device or long-path prefix (\\?\, \\.\) is not taken.
        $m = [];
        if ($windows && preg_match('~\A[\\\\/]{2}(?![?.][\\\\/])([^\\\\/]+)[\\\\/]+([^\\\\/]+)~', $path, $m) === 1) {
            $root = '\\\\' . $m[1] . '\\' . $m[2];
        } elseif ($windows && preg_match('~\A[\\\\/]{2}~', $path) === 1) {
            return null;
        } elseif ($windows && preg_match('~\A[A-Za-z]:[\\\\/]?~', $path, $m) === 1) {
            $root = substr($m[0], 0, 2) . '\\';
        } elseif (strpbrk($path[0], $separators) !== false) {
            $root = DIRECTORY_SEPARATOR;
            $m = [DIRECTORY_SEPARATOR];
        } else {
            $root = '';
            $m = [''];
        }

        $names = preg_split($windows ? '~[\\\\/]+~' : '~/+~', substr($path, strlen($m[0])), -1, PREG_SPLIT_NO_EMPTY);
        $names = array_values(array_filter($names, static fn (string $name): bool => $name !== '.'));
        // The path of the root and the first $count names.
        $prefix = static function (int $count) use ($root, $names, $separators): string {
            $tail = implode(DIRECTORY_SEPARATOR, array_slice($names, 0, $count));
            if ($root === '' || $count === 0) {
                return $root === '' ? ($tail === '' ? '.' : $tail) : $root;
            }

            return rtrim($root, $separators) . DIRECTORY_SEPARATOR . $tail;
        };
        $first = count($names);

        foreach ($names as $i => $name) {
            if ($name === '..') {
                $first = $i;
                break;
            }
        }

        // The longest part before the first ".." that resolves.
        $current = false;
        for ($known = $first; $known >= 0; $known--) {
            $current = self::safeRealpath($prefix($known));

            if ($current !== false) {
                break;
            }
        }

        if ($current === false) {
            // Nothing before the first ".." can be read (above an open_basedir limit, a share
            // that cannot be reached): the walk starts at the root as written.
            $known = 0;
            $current = $root === '' ? getcwd() : $root;
            if ($current === false) {
                return null;
            }
        } elseif (self::hasLinkedComponent($prefix($known), false)) {
            return null;
        }

        return self::quietly(static function () use ($current, $names, $known, $separators): ?string {
            $rest = array_slice($names, $known);

            if ($rest !== [] && file_exists($current) && !is_dir($current)) {
                return null; // a file cannot hold the rest
            }

            // Each folder the walk entered, to return to on "..": back from a name that does
            // not exist by the name, as mkdir() resolves it, and from a real folder to the one
            // the walk came from, never through a link. A share's root is its top, as Windows
            // resolves "\\server\share\..".
            $trail = [];

            foreach ($rest as $name) {
                if ($name === '..') {
                    $parent = dirname($current);
                    $share = DIRECTORY_SEPARATOR === '\\' && preg_match('~\A[\\\\/]{2}[^\\\\/]+[\\\\/]+[^\\\\/]+~', $current, $m) === 1 ? $m[0] : '';
                    $current = $trail !== [] ? array_pop($trail) : (strlen($parent) < strlen($share) ? $current : $parent);
                    continue;
                }

                $entry = rtrim($current, $separators) . DIRECTORY_SEPARATOR . $name;
                $trail[] = $current;

                // An entry that cannot be read (above an open_basedir limit) or does not exist
                // is taken as written.
                if (self::isLinked($entry) || (lstat($entry) !== false && !is_dir($entry))) {
                    return null; // a link, a file, or a dangling entry
                }

                $current = $entry;
            }

            return $current;
        });
    }

    /**
     * Replace a local file with a string or the remaining bytes from a readable stream.
     * Stage beside the destination, on POSIX in a new owner-only folder (so no other user can
     * read the bytes before they are published). Preserve an existing regular file's permission bits
     * (mode & 0777) unless $mode is supplied. Replacement does not copy the old file's
     * owner, access control list, setuid, setgid or sticky bits.
     * The caller owns the input stream. Use a trusted local parent with no linked ancestors.
     * Keep the parent in place throughout the read. Moving it can leave staged data behind.
     * A stream is read until feof() reports its end, so a transfer that a closed or reset
     * connection cut short can be published with only the bytes that arrived: check the length
     * or a hash of network input, or download it to a local file first.
     *
     * @param string|resource $content
     */
    public static function putAtomic(string $path, mixed $content, ?int $mode = null): bool
    {
        if (!is_string($content) && (!is_resource($content) || get_resource_type($content) !== 'stream'
            || !strpbrk(stream_get_meta_data($content)['mode'], 'r+'))) {
            throw new \InvalidArgumentException('Content must be a string or a readable stream.');
        }
        return self::publishContents($path, $content, $mode, true);
    }

    /**
     * The folder is found by unlinkedPath(), so an ordinary ".." works while a link in any
     * named folder is refused, and the file is published under that absolute folder: a
     * change of the working directory while a stream is read cannot move the destination.
     * Every call on the destination's folder runs quietly() (a failure is the false result,
     * not a warning); reading a caller's stream does not, so its warnings reach the
     * caller's error handler ($ownStream: the stream is the library's own, read quietly too).
     *
     * @param string|resource $contents
     */
    private static function publishContents(string $destination, $contents, ?int $mode, bool $replace, bool $ownStream = false): bool
    {
        $separators = DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/';
        if (self::hasNul($destination) || $destination === '' || str_contains($destination, '://')) {
            return false;
        }
        // Split at the last separator (or after a Windows "C:", PHP's "C:\"), never by
        // basename(), which takes "C:" itself for a name.
        $fromLast = strpbrk(strrev($destination), $separators);
        $cut = $fromLast === false ? 0 : strlen($fromLast);
        if ($cut === 0 && DIRECTORY_SEPARATOR === '\\' && preg_match('~\A[A-Za-z]:~', $destination) === 1) {
            $cut = 2;
        }
        $name = substr($destination, $cut);
        if ($name === '' || $name === '.' || $name === '..') {
            return false;
        }
        $parent = self::unlinkedPath($cut === 0 ? '.' : substr($destination, 0, $cut));
        if ($parent === null || !self::quietly(static fn (): bool => is_dir($parent))) {
            return false;
        }
        $parent = rtrim($parent, $separators);
        $target = $parent . DIRECTORY_SEPARATOR . $name;
        $existing = self::safeLstat($target);
        if ($existing !== false && ($existing['mode'] & 0170000) === 0100000) {
            $mode ??= $existing['mode'] & 0777;
        }
        // On POSIX, staged in a new folder beside the destination that only the owner can enter
        // (mkdir() takes bits from 0700, never adds any; owner access is restored if the umask
        // took it, keeping an inherited setgid bit), so no other user can open the staged file
        // and read what is written later. The file itself is made as it would be beside the
        // destination, so its mode and group are unchanged. Windows ignores the mode, and a
        // file there takes its access from its folder, so it is staged beside the destination.
        $stageName = '.helpers-' . bin2hex(random_bytes(16));
        $stage = DIRECTORY_SEPARATOR === '/' ? $parent . '/' . $stageName : null;
        if ($stage !== null && !self::quietly(static fn (): bool => mkdir($stage, 0700))) {
            return false;
        }
        $out = false;
        $temp = $stage === null ? $parent . DIRECTORY_SEPARATOR . $stageName . '.tmp' : $stage . '/staged.tmp';
        $published = false;
        try {
            // chmod() may drop setgid for a user outside the folder's group: then nothing is
            // staged, rather than publishing a file in the wrong group.
            $private = $stage === null || self::quietly(static function () use ($stage): bool {
                $perms = fileperms($stage);
                if (($perms & 0700) === 0700) {
                    return true;
                }
                $wanted = ($perms & 02000) | 0700;
                if (!chmod($stage, $wanted)) {
                    return false;
                }
                clearstatcache(true, $stage);

                return (fileperms($stage) & 02700) === $wanted;
            });
            $out = $private ? self::quietly(static fn () => fopen($temp, 'xb')) : false;
            if ($out === false
                || ($mode !== null && !self::quietly(static fn (): bool => chmod($temp, $mode)))
                || !self::writeContents($out, $contents, $ownStream)
                || !self::quietly(static fn (): bool => fflush($out) && fclose($out))) {
                return false;
            }
            // A hard link publishes a complete guard only if its name is still free.
            $published = self::quietly(static fn (): bool => $replace ? rename($temp, $target)
                : function_exists('link') && link($temp, $target));
            return $published;
        } finally {
            self::quietly(static function () use ($out, $temp, $stage, $published, $replace): void {
                if (is_resource($out)) {
                    fclose($out);
                }
                // Only a file this call opened is removed.
                if ($out !== false && (!$published || !$replace)) {
                    if ($stage === null && !$published && function_exists('chmod')) {
                        // Windows does not delete a read-only file, and the staged file may be
                        // one (a requested mode, or a umask without owner write).
                        chmod($temp, 0600);
                    }
                    unlink($temp);
                }
                if ($stage !== null) {
                    rmdir($stage);
                }
            });
        }
    }

    /**
     * Writes to $out run quietly(); reads from a caller's stream do not, unless $ownStream.
     *
     * @param resource        $out
     * @param string|resource $contents
     */
    private static function writeContents($out, $contents, bool $ownStream): bool
    {
        if (is_string($contents)) {
            return self::quietly(static fn (): bool => fwrite($out, $contents) === strlen($contents));
        }

        while (!feof($contents)) {
            $chunk = $ownStream ? self::quietly(static fn () => fread($contents, 65536)) : fread($contents, 65536);
            if ($chunk === false || ($chunk === '' && !feof($contents))) {
                return false;
            }
            if ($chunk !== '' && !self::quietly(static fn (): bool => fwrite($out, $chunk) === strlen($chunk))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Recreate a directory link as a link with the same target.
     *
     * @param array<string, true> $sourceIds identities of every source directory
     */
    private static function copyDirectoryLink(string $srcPath, string $dstPath, array $sourceIds): bool
    {
        $target = readlink($srcPath);

        if ($target === false) {
            return false;
        }

        // Windows readlink() returns a relative link's resolved absolute target, so a copy
        // of "..\sibling" would point into the source. The target and each folder above it
        // are checked, so a target inside a folder that skip left out (not walked, so only
        // its own identity is known) is refused too. The folders above the resolved target are
        // walked as well: stat() does not follow a junction, so one on the way ("C:\alias"
        // to a source folder) hides where the target is. A folder without an identity (one
        // that cannot be read) is passed over, not the end of the walk. Fails closed without
        // an identity for the target, or for a path whose root cannot be told.
        if (DIRECTORY_SEPARATOR === '\\') {
            if (self::identity($target) === null) {
                return false;
            }

            $real = realpath($target);
            foreach (array_unique([$target, $real === false ? $target : $real]) as $start) {
                $folders = self::windowsAncestors($start);
                if ($folders === null) {
                    return false;
                }
                foreach ($folders as $path) {
                    if (isset($sourceIds[self::identity($path) ?? ''])) {
                        return false;
                    }
                }
            }
        }

        // An identical link from an earlier copy is kept; a symlink() listed in
        // disable_functions throws rather than returning false.
        return is_link($dstPath)
            ? readlink($dstPath) === $target
            : function_exists('symlink') && @symlink($target, $dstPath);
    }

    /**
     * A Windows path and each folder above it, up to its root: a drive root ("C:\") or a
     * share root ("\\host\share"). Null for a path of any other form. dirname() alone would
     * go on from a share root to "\\host" and then "\", the current drive's root.
     *
     * @return list<string>|null
     */
    private static function windowsAncestors(string $path): ?array
    {
        if (preg_match('~\A(?:[A-Za-z]:|[/\\\\]{2}[^/\\\\?.][^/\\\\]*[/\\\\][^/\\\\]+)(?=[/\\\\]|\z)~', $path, $root) !== 1) {
            return null;
        }

        // Measured without trailing separators, so "\\host\share\\" ends there too.
        $folders = [$path];
        while (strlen(rtrim($path, '/\\')) > strlen($root[0]) && ($parent = dirname($path)) !== $path) {
            $folders[] = $path = $parent;
        }

        return $folders;
    }

    /**
     * copy() writes into an existing file, keeping its owner, mode and ACL. One with other
     * names (a hard link) or that is a source file (a file bind mount) is refused, as the
     * write would change those too.
     *
     * @param array<string, true> $sourceIds
     */
    private static function copyFileInto(string $srcPath, string $dstPath, array $sourceIds): bool
    {
        $stat = is_file($dstPath) ? @stat($dstPath) : false;

        if ($stat !== false && ($stat['nlink'] > 1 || isset($sourceIds[self::identity($dstPath) ?? '']))) {
            return false;
        }

        return @copy($srcPath, $dstPath);
    }

    /**
     * Move (copy then delete) a directory.
     *
     * Keep the source stable until this returns. Changes made during the copy
     * can be lost when the source is deleted. A failed copy leaves the source
     * in place and may leave a partial destination.
     *
     * A source that is, or contains, a link or junction is refused
     * (false, nothing written): the copy recreates a directory link with its old target,
     * which after the move would point into the deleted source or, for a relative link,
     * somewhere else, and deleting a linked source would empty its target. A source ending
     * in "." or ".." and a filesystem root are refused too; name the directory instead.
     *
     * @param array<string, mixed> $options
     */
    public static function moveDirectory(string $source, string $destination, array $options = []): bool
    {
        if (array_key_exists('skip', $options) || array_key_exists('onFile', $options)) {
            throw new \InvalidArgumentException('Directory moves do not support skip or onFile.');
        }
        self::copyOptions($options);
        $options['links'] = 'fail';
        $realSource = self::unlinkedRealDirectory($source);

        return $realSource !== false
            && !self::hasLinkedComponent($source)
            && self::copyDirectory($realSource, $destination, $options)
            && self::deleteTree($realSource);
    }

    /**
     * Canonical path of $directory, or false unless it is a real directory named by its own
     * entry: not a link or junction, not "." or "..", not a filesystem root.
     */
    private static function unlinkedRealDirectory(string $directory): string|false
    {
        if (self::hasNul($directory) || !is_dir($directory)) {
            return false;
        }

        $separators = DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/';
        $root = rtrim($directory, $separators);
        $real = realpath($directory);
        $parent = self::safeRealpath(dirname($root));

        // A filesystem root is its own parent ("/" and "C:\" trim to a path that the
        // comparison below would accept). A linked root (a junction too) resolves away
        // from where it sits in its parent.
        if (
            $real === false
            || $parent === false
            || dirname($real) === $real
            || is_link($root)
            || self::comparablePath($real) !== self::comparablePath(rtrim($parent, $separators) . DIRECTORY_SEPARATOR . basename($root))
        ) {
            return false;
        }

        return $real;
    }

    /**
     * Create a zip archive from a directory.
     *
     * @param string          $directory Source directory
     * @param string          $zipPath   Output zip file path
     * @param array<string>|null $include   Glob patterns to include (null = all)
     * @param array<string>|null $exclude   Glob patterns to exclude (null = none)
     *
     * Entries resolving outside $directory (e.g. escaping symlinks) are skipped, but the
     * check runs before ZipArchive reads each file at close(): do not zip a tree that an
     * untrusted party can modify concurrently — archive a snapshot of it instead.
     */
    public static function zip(string $directory, string $zipPath, ?array $include = null, ?array $exclude = null): bool
    {
        if (self::hasNul($directory, $zipPath) || !is_dir($directory) || !class_exists(ZipArchive::class)) {
            return false;
        }

        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return false;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        );

        $basePath = realpath($directory);

        if ($basePath === false) {
            $zip->close();

            return false;
        }

        $windows = DIRECTORY_SEPARATOR === '\\';

        // Strip any trailing separator so the prefix check and substr() below stay
        // correct for a root base path too ("/" or "C:\"); otherwise the guard would
        // build a doubled separator and skip every file, leaving an empty archive.
        $basePath = rtrim($basePath, $windows ? '/\\' : '/');
        $prefix = self::canonicalForm($basePath) . '/';

        foreach ($iterator as $file) {
            if ($file->isDir()) {
                continue;
            }

            $realPath = $file->getRealPath();

            if ($realPath === false) {
                continue;
            }

            // Skip anything that resolves outside the base directory (e.g. an escaping
            // symlink); otherwise the relative path below would be wrong/empty and could
            // leak external content into the archive. On Windows the comparison folds
            // separators only (see canonicalForm()); on POSIX it is a byte-exact prefix check.
            if (!str_starts_with(self::canonicalForm($realPath), $prefix)) {
                continue;
            }

            $relativePath = substr($realPath, strlen($basePath) + 1);

            if ($windows) {
                $relativePath = str_replace('\\', '/', $relativePath);
            } elseif (str_contains($relativePath, '\\')) {
                // A literal backslash would read as a separator when the archive is
                // extracted on Windows ("a\..\x"), so such files are left out.
                continue;
            }

            if (!self::matchesGlobs($relativePath, $include, $exclude)) {
                continue;
            }

            $zip->addFile($realPath, $relativePath);
        }

        return $zip->close();
    }

    /**
     * Extract a zip archive to a directory.
     *
     * Refused (false, nothing written) when a member name escapes the destination or
     * when a member would be written through a link already in the destination, or into
     * an existing file that has other names (hard link) or is not a plain file (FIFO,
     * device). The check runs before extraction: do not extract into a directory that an
     * untrusted party can modify concurrently (a link or hard link made in between is
     * written through), and a mount point inside it is not detected. Extract into a fresh
     * private directory instead.
     *
     * Also refused when the members decompress to more than $maxBytes in total (null: no
     * limit), so a small archive cannot expand into a full disk.
     */
    public static function unzip(string $zipPath, string $destination, ?int $maxBytes = self::UNZIP_MAX_BYTES): bool
    {
        if (self::hasNul($zipPath, $destination) || !class_exists(ZipArchive::class)) {
            return false;
        }

        $zip = new ZipArchive();

        if ($zip->open($zipPath) !== true) {
            return false;
        }

        self::mkdir($destination);
        $realDest = realpath($destination);

        if ($realDest === false) {
            $zip->close();

            return false;
        }

        // Only the platform's separators are trimmed: on POSIX "out\" is its own directory.
        $windows = DIRECTORY_SEPARATOR === '\\';
        $realDest = rtrim($realDest, $windows ? '/\\' : '/') . DIRECTORY_SEPARATOR;

        $seen = [];

        // link() leaves stat()'s cached link count stale; the checks below need fresh ones.
        clearstatcache();

        // Validate each entry to prevent Zip Slip (path traversal)
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);

            if ($entryName === false) {
                continue;
            }

            // Reject entries with traversal sequences or absolute paths before any filesystem operation
            $normalized = str_replace('\\', '/', $entryName);
            // On Windows "a/b", "a\b" and "A/B" are one output file; the later member would replace the earlier.
            $seenKey = $windows ? self::comparablePath($normalized) : $entryName;

            if (
                // extractTo() opens members by name, so a repeated name extracts the first
                // member again and again, past what the byte budget counted.
                isset($seen[$seenKey])
                || str_starts_with($normalized, '/')
                || str_contains($normalized, '../')
                || preg_match('/^[A-Za-z]:/', $normalized)
                // On Windows extraction drops a "C:" inside the basename too ("sub/C:x" writes sub/x).
                || ($windows && str_contains($normalized, ':'))
                // Walked as written: on POSIX "a\b" is one filename, not "a" then "b".
                || !self::isContainedOutputPath($realDest, $windows ? $normalized : $entryName)
            ) {
                $zip->close();

                return false;
            }

            $seen[$seenKey] = true;
        }

        if ($maxBytes !== null && !self::expandsWithin($zip, $maxBytes)) {
            $zip->close();

            return false;
        }

        $result = $zip->extractTo($realDest);
        $zip->close();

        return $result;
    }

    /**
     * Decompresses every member, writing nothing, and stops once more than $maxBytes have
     * come out. The declared sizes are not used: libzip extracts a member whose header
     * understates its size without complaint. Costs a second decompression of the archive.
     */
    private static function expandsWithin(ZipArchive $zip, int $maxBytes): bool
    {
        $total = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stream = $zip->getStreamIndex($i);

            if ($stream === false) {
                return false;
            }

            while (!feof($stream)) {
                // A corrupt member warns as well as returning false; the false refuses it.
                $chunk = @fread($stream, 65536);

                if ($chunk === false || ($total += strlen($chunk)) > $maxBytes) {
                    fclose($stream);

                    return false;
                }
            }

            fclose($stream);
        }

        return true;
    }

    /**
     * A clean member name can still leave the destination through what already sits in
     * it: "sub" -> /etc carries "sub/passwd" outside, and a dangling "file.txt" link
     * creates its target. Each existing component of the output path must be a non-link
     * that resolves under $realDest (which ends in a separator), and an existing file must
     * be a plain file with no other name (hard link); the first missing one
     * ends the walk, as extraction creates the rest as plain directories and files.
     */
    private static function isContainedOutputPath(string $realDest, string $member): bool
    {
        $prefix = self::canonicalForm($realDest);
        $path = substr($realDest, 0, -1);
        $parts = explode('/', $member);

        if (self::hasDotEndingDirectory($parts)) {
            return false;
        }

        foreach ($parts as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }

            $path .= DIRECTORY_SEPARATOR . $part;

            if (is_link($path)) {
                return false;
            }

            // lstat(), unlike file_exists() and is_link(), also sees a junction whose target is gone.
            if (!file_exists($path)) {
                return @lstat($path) === false;
            }

            $real = realpath($path);

            if ($real === false || !str_starts_with(self::canonicalForm($real) . '/', $prefix)) {
                return false;
            }

            if (!is_dir($path) && !self::isSoleNameOfARegularFile($path)) {
                return false;
            }
        }

        return true;
    }

    /**
     * ext/zip drops everything up to a directory named "<x>." ("a./b/c" is written as
     * "b/c"), so the containment walk would check a path that is never written. Checked
     * for every directory up front: the walk stops at the first one that does not exist.
     *
     * @param list<string> $parts
     */
    private static function hasDotEndingDirectory(array $parts): bool
    {
        foreach (array_slice($parts, 0, -1) as $part) {
            if ($part !== '.' && str_ends_with($part, '.')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Extraction opens an existing entry read-write and writes into it: a file with other
     * names (a hard link, possibly from outside) changes under those names too, and a FIFO
     * or device passes the bytes elsewhere. Only a plain file with one name is overwritten.
     */
    private static function isSoleNameOfARegularFile(string $path): bool
    {
        $stat = @lstat($path);

        return $stat !== false && ($stat['mode'] & 0170000) === 0100000 && $stat['nlink'] === 1;
    }

    /**
     * The absolute path $path would have once created: the nearest existing ancestor is
     * resolved by realpath() and the missing rest appended, "." dropped. A ".." can climb
     * back into existing directories, where the next name may be a link
     * ("missing/../link/../x"), so the path after it is resolved afresh from the parent.
     * Each such step removes a "name/.." pair, so the recursion ends. Null when no
     * ancestor resolves.
     */
    private static function resolvePath(string $path): ?string
    {
        $separators = DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/';
        $missing = [];

        while (($real = self::safeRealpath($path)) === false) {
            $parent = dirname($path);

            if ($parent === $path) {
                return null;
            }

            $missing[] = basename($path);
            $path = $parent;
        }

        $missing = array_reverse($missing);

        foreach ($missing as $i => $part) {
            if ($part === '..') {
                $rest = array_slice($missing, $i + 1);

                return self::resolvePath(
                    $rest === [] ? dirname($real) : rtrim(dirname($real), $separators) . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $rest),
                );
            }

            if ($part !== '.' && $part !== '') {
                $real = rtrim($real, $separators) . DIRECTORY_SEPARATOR . $part;
            }
        }

        return $real;
    }

    /**
     * A path in the form containment checks compare. A backslash is a separator only on
     * Windows, where case is folded too; on POSIX it is an ordinary filename character and
     * must never be folded, or "src\secret" (a sibling of src/) would compare as
     * "src/secret" and pass a check for src/.
     */
    private static function comparablePath(string $path): string
    {
        return DIRECTORY_SEPARATOR === '\\' ? strtolower(str_replace('\\', '/', $path)) : $path;
    }

    /**
     * A path realpath() returned (or one with missing names after such a path), in the form
     * containment checks compare: on Windows with "/" separators, but with its case kept.
     * realpath() spells every name, the drive and a UNC server and share as they are on
     * disk, so one folder has one spelling, while a case-sensitive Windows folder can hold
     * two names that differ only by case: folding them would let one pass for the other.
     */
    private static function canonicalForm(string $realPath): string
    {
        return DIRECTORY_SEPARATOR === '\\' ? str_replace('\\', '/', $realPath) : $realPath;
    }

    /**
     * Get the size of a file in bytes.
     */
    public static function size(string $path): int|false
    {
        return self::hasNul($path) ? false : @filesize($path);
    }

    /**
     * Check if a relative path matches include/exclude glob patterns.
     *
     * @param string          $relativePath Path to check
     * @param array<string>|null $include      Include patterns (null = match all)
     * @param array<string>|null $exclude      Exclude patterns (null = exclude none)
     */
    private static function matchesGlobs(string $relativePath, ?array $include, ?array $exclude): bool
    {
        $relativePath = ltrim($relativePath, '/');

        if ($include !== null && $include !== []) {
            $matched = false;

            foreach ($include as $pattern) {
                if (fnmatch($pattern, $relativePath, FNM_PATHNAME | FNM_CASEFOLD)) {
                    $matched = true;
                    break;
                }
            }

            if (!$matched) {
                return false;
            }
        }

        if ($exclude !== null) {
            foreach ($exclude as $pattern) {
                if (fnmatch($pattern, $relativePath, FNM_PATHNAME | FNM_CASEFOLD)) {
                    return false;
                }
            }
        }

        return true;
    }

    public static function directorySize(string $directory): int|false
    {
        if ($directory === '' || self::hasNul($directory) || str_contains($directory, '://') || !is_dir($directory)) {
            return false;
        }
        $real = realpath($directory);
        // A trailing "." names the folder before it: "alias/." is checked as "alias".
        $named = $directory;
        while (basename($named) === '.' && dirname($named) !== $named) {
            $named = dirname($named);
        }
        $parent = self::safeRealpath(dirname($named));
        if ($real === false) {
            return false;
        }
        // A parent that cannot be resolved (the folder is an open_basedir root): the folder
        // is read when it is no link and named by its canonical path.
        if ($parent === false) {
            $separators = DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/';
            if (is_link($named) || self::comparablePath(rtrim($real, $separators)) !== self::comparablePath(rtrim($named, $separators))) {
                return false;
            }
            $parent = dirname($real);
        }
        // The folder named last is refused when it is a link, even one that leads to a
        // filesystem root; a root named as such has no entry in a parent to check. A ".."
        // is resolved from wherever the folders before it lead, so a path with a ".."
        // segment is refused when any folder it names is a link: "alias/x/.." is refused,
        // and so is "a/b/.." when "a" is a link. Without a "..", a link above the last
        // folder is followed: "alias/x" is read.
        if (self::hasParentSegment($named)
            ? self::hasLinkedComponent($named, false)
            : dirname($named) !== $named
                && self::isLinked(rtrim($parent, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . basename($named))) {
            return false;
        }
        $entries = self::quietly(static fn (): array|false => scandir($real));
        if ($entries === false) {
            return false;
        }
        $total = 0;
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = rtrim($real, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $entry;
            if (self::isLinked($path)) {
                continue;
            }
            // An entry whose metadata cannot be read makes the total unknown, not smaller.
            $stat = self::safeLstat($path);
            if ($stat === false) {
                return false;
            }
            $type = $stat['mode'] & 0170000;
            $size = $type === 0040000
                ? self::directorySize($path)
                : ($type === 0100000 ? self::quietly(static fn (): int|false => filesize($path)) : 0);
            if ($size === false || $size > PHP_INT_MAX - $total) {
                return false;
            }
            $total += $size;
        }
        return $total;
    }

    /**
     * Check whether $path (existing or not yet created) resolves to $root or a path below it.
     *
     * Rejects `..` segments, NUL bytes, stream wrappers, missing root directories, prefix siblings
     * (`/a/bc` vs `/a/b`), escaping symlinks, dangling links/junctions, and a path that goes on
     * below an existing file. Names compare as realpath() spells them, case included (see
     * canonicalForm()).
     */
    public static function isWithin(string $path, string $root): bool
    {
        if (
            self::hasNul($path, $root)
            || $path === ''
            || $root === ''
            || str_contains($path, '://')
            || str_contains($root, '://')
            || self::hasParentSegment($path)
        ) {
            return false;
        }

        $realRoot = self::safeRealpath($root);

        if ($realRoot === false || !is_dir($realRoot)) {
            return false;
        }

        $resolved = self::resolvePathRefusingDanglingLinks($path, true);

        return $resolved !== null && self::isResolvedWithin($resolved, $realRoot);
    }

    private static function isResolvedWithin(string $resolved, string $realRoot): bool
    {
        $separators = DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/';
        $normRoot = rtrim(self::canonicalForm($realRoot), '/');
        $normTarget = rtrim(self::canonicalForm(rtrim($resolved, $separators)), '/');

        if ($normRoot === '') {
            return str_starts_with(self::canonicalForm($resolved), '/');
        }

        return $normTarget === $normRoot || str_starts_with($normTarget, $normRoot . '/');
    }

    /**
     * Resolve an existing regular file under $root, optionally checking lowercase extension allowlist.
     *
     * @param array<int, string> $allowedExtensions
     */
    public static function resolveFileWithin(string $root, string $relative, array $allowedExtensions = []): ?string
    {
        if (
            self::hasNul($root, $relative)
            || $root === ''
            || $relative === ''
            || str_contains($root, '://')
            || str_contains($relative, '://')
        ) {
            return null;
        }

        $normRel = str_replace('\\', '/', $relative);

        if (
            str_starts_with($normRel, '/')
            || preg_match('/^[A-Za-z]:/', $normRel) === 1
            || self::hasParentSegment($normRel)
        ) {
            return null;
        }

        $realRoot = self::safeRealpath($root);

        if ($realRoot === false || !is_dir($realRoot)) {
            return null;
        }

        $separators = DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/';
        $candidate = rtrim($realRoot, $separators) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normRel);

        $real = self::safeRealpath($candidate);

        if ($real === false || !self::isResolvedWithin($real, $realRoot) || !is_file($real)) {
            return null;
        }

        if ($allowedExtensions !== []) {
            $ext = self::extension($real);
            $allowed = array_map(
                static fn(string $item): string => ltrim(strtolower($item), '.'),
                $allowedExtensions,
            );

            if (!in_array($ext, $allowed, true)) {
                return null;
            }
        }

        return $real;
    }

    /**
     * Resolve an existing directory under $root ('' and '.' resolve to $root itself).
     */
    public static function resolveDirWithin(string $root, string $relative): ?string
    {
        if (
            self::hasNul($root, $relative)
            || $root === ''
            || str_contains($root, '://')
            || str_contains($relative, '://')
        ) {
            return null;
        }

        $normRel = str_replace('\\', '/', $relative);

        if (
            str_starts_with($normRel, '/')
            || preg_match('/^[A-Za-z]:/', $normRel) === 1
            || self::hasParentSegment($normRel)
        ) {
            return null;
        }

        $realRoot = self::safeRealpath($root);

        if ($realRoot === false || !is_dir($realRoot)) {
            return null;
        }

        if ($normRel === '' || $normRel === '.') {
            return $realRoot;
        }

        $separators = DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/';
        $candidate = rtrim($realRoot, $separators) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normRel);

        $real = self::safeRealpath($candidate);

        return $real !== false && self::isResolvedWithin($real, $realRoot) && is_dir($real) ? $real : null;
    }

    /**
     * Atomically replace a destination file with a source file on the same filesystem.
     *
     * PHP's rename() copies and deletes across filesystems, so a source and destination
     * folder whose stat() reports different devices give false. Both paths must be local
     * (no stream URL, no NUL byte).
     *
     * Known limits: the device check cannot see every mount. Two bind mounts of one
     * filesystem report the same device, so rename() may still fall back to a copy there.
     * A source that is a symlink is checked through its target (is_file(), stat()) but
     * rename() moves the link itself, so a link to a file on another device passes the
     * check. Pass a regular file as the source.
     */
    public static function replace(string $from, string $to): bool
    {
        if (
            self::hasNul($from, $to)
            || $from === ''
            || $to === ''
            || str_contains($from, '://')
            || str_contains($to, '://')
            || !is_file($from)
            || is_dir($to)
            || !is_dir(\dirname($to))
        ) {
            return false;
        }

        $source = self::quietly(static fn (): array|false => stat($from));
        $target = self::quietly(static fn (): array|false => stat(\dirname($to)));

        if ($source === false || $target === false || $source['dev'] !== $target['dev']) {
            return false;
        }

        return self::quietly(static fn (): bool => rename($from, $to));
    }

    /**
     * Strict copy of one file: the opened handle must be the regular file lstat() saw (device
     * and inode), so an entry swapped for a link between the check and the open is refused.
     */
    private static function copyRegularFileStrict(string $from, string $to, ?int $mode): bool
    {
        $checked = self::safeLstat($from);

        if (
            $checked === false
            || ($checked['mode'] & 0170000) !== 0100000
            || ($in = self::quietly(static fn () => fopen($from, 'rb'))) === false
        ) {
            return false;
        }

        try {
            $opened = fstat($in);

            if ($opened === false || $opened['dev'] !== $checked['dev'] || $opened['ino'] !== $checked['ino']) {
                return false;
            }

            // The handle is the copy's own, so its read failure is the false result too.
            return self::publishContents($to, $in, $mode, true, true);
        } finally {
            fclose($in);
        }
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array{links: string, skip: callable|null, fileMode: int|null, dirMode: int, onFile: callable|null}
     *
     * @throws \InvalidArgumentException
     */
    private static function copyOptions(array $options): array
    {
        $unknown = array_diff(array_keys($options), ['links', 'skip', 'fileMode', 'dirMode', 'onFile']);

        if ($unknown !== []) {
            throw new \InvalidArgumentException('Unknown copy option: ' . implode(', ', $unknown));
        }

        // A null links or dirMode is refused like any other wrong value, not read as the default.
        $links = array_key_exists('links', $options) ? $options['links'] : 'copy';
        $skip = $options['skip'] ?? null;
        $fileMode = $options['fileMode'] ?? null;
        $dirMode = array_key_exists('dirMode', $options) ? $options['dirMode'] : 0775;
        $onFile = $options['onFile'] ?? null;

        if (!in_array($links, ['copy', 'fail'], true)) {
            throw new \InvalidArgumentException("The links option is 'copy' or 'fail'.");
        }

        if (($skip !== null && !is_callable($skip)) || ($onFile !== null && !is_callable($onFile))) {
            throw new \InvalidArgumentException('The skip and onFile options are callables.');
        }

        if (($fileMode !== null && !is_int($fileMode)) || !is_int($dirMode)) {
            throw new \InvalidArgumentException('fileMode and dirMode are integers.');
        }

        return ['links' => $links, 'skip' => $skip, 'fileMode' => $fileMode, 'dirMode' => $dirMode, 'onFile' => $onFile];
    }

    private static function hasParentSegment(string $path): bool
    {
        $normalized = DIRECTORY_SEPARATOR === '\\' ? str_replace('\\', '/', $path) : $path;

        return in_array('..', explode('/', $normalized), true);
    }

    /**
     * Run a file call whose failure is expected (a missing path, a folder outside
     * open_basedir) without passing its warning to the error handler: a handler that
     * ignores "@" would receive it, and might throw.
     *
     * @template T
     * @param \Closure(): T $call
     * @return T
     */
    private static function quietly(\Closure $call): mixed
    {
        set_error_handler(static fn (): bool => true);
        try {
            return $call();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * lstat() without a warning; see quietly().
     *
     * @return array<int|string, int>|false
     */
    private static function safeLstat(string $path): array|false
    {
        return self::quietly(static fn (): array|false => lstat($path));
    }

    /** realpath() without a warning; see quietly(). */
    private static function safeRealpath(string $path): string|false
    {
        return self::quietly(static fn (): string|false => realpath($path));
    }

    /**
     * chmod() a folder to $mode plus $setgid (0 or 02000), quietly; with $setgid, true only if
     * the bit is still set afterwards (Linux clears it for a user outside the folder's group).
     */
    private static function chmodKeeping(string $dir, int $mode, int $setgid): bool
    {
        return self::quietly(static function () use ($dir, $mode, $setgid): bool {
            if (!chmod($dir, $mode | $setgid)) {
                return false;
            }
            clearstatcache(true, $dir);

            return $setgid === 0 || (fileperms($dir) & 02000) !== 0;
        });
    }

    /**
     * "dev:ino" of a path, or null when it cannot be read or the filesystem reports inode 0
     * (no identity to compare, so the identity guards sit out there).
     */
    private static function identity(string $path): ?string
    {
        $stat = self::quietly(static fn (): array|false => stat($path));

        return $stat === false || $stat['ino'] === 0 ? null : $stat['dev'] . ':' . $stat['ino'];
    }

    /**
     * The absolute path $path would have once created: the nearest existing ancestor is
     * resolved by realpath() and the missing rest appended, "." dropped. A ".." can climb
     * back into existing directories, where the next name may be a link
     * ("missing/../link/../x"), so the path after it is resolved afresh from the parent.
     * Each such step removes a "name/.." pair, so the recursion ends. Null when no
     * ancestor resolves, when names are missing below an existing entry that is not a
     * directory, or when a dangling link/junction is encountered while
     * $refuseDanglingLinks is true.
     */
    private static function resolvePathRefusingDanglingLinks(string $path, bool $refuseDanglingLinks = false): ?string
    {
        $separators = DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/';
        $missing = [];
        $current = rtrim($path, $separators);
        if ($current === '') {
            $current = $path;
        }

        while (($real = self::safeRealpath($current)) === false) {
            if ($refuseDanglingLinks) {
                clearstatcache(true, $current);

                if (self::safeLstat($current) !== false) {
                    return null;
                }
            }

            $parent = dirname($current);

            if ($parent === $current) {
                return null;
            }

            $missing[] = basename($current);
            $current = rtrim($parent, $separators);
            if ($current === '') {
                $current = $parent;
            }
        }

        // Names missing below a file (or anything not a folder) can never be created.
        if ($missing !== [] && !self::quietly(static fn (): bool => is_dir($real))) {
            return null;
        }

        $missing = array_reverse($missing);

        foreach ($missing as $i => $part) {
            if ($part === '..') {
                $rest = array_slice($missing, $i + 1);

                return self::resolvePathRefusingDanglingLinks(
                    $rest === [] ? dirname($real) : rtrim(dirname($real), $separators) . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $rest),
                    $refuseDanglingLinks,
                );
            }

            if ($part !== '.' && $part !== '') {
                $real = rtrim($real, $separators) . DIRECTORY_SEPARATOR . $part;
            }
        }

        return $real;
    }
}
