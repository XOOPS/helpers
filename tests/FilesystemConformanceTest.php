<?php
/**
 * Filesystem boundaries, stream ownership and publication guarantees.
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

namespace Xoops\Helpers\Tests;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Utility\Filesystem;
use Xoops\Helpers\Utility\FilesystemProbe;

final class FilesystemConformanceTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $temp = realpath(sys_get_temp_dir());
        if ($temp === false) {
            self::markTestSkipped('The system temporary directory is unavailable.');
        }
        $dir = $temp . DIRECTORY_SEPARATOR . 'helpers-fs-' . bin2hex(random_bytes(8));
        if (!@mkdir($dir, 0700)) {
            self::markTestSkipped('Cannot create a fixture directory under the system temporary directory.');
        }
        $this->dir = $dir;
    }

    protected function tearDown(): void
    {
        if (isset($this->dir)) {
            self::assertTrue(Filesystem::deleteDirectory($this->dir), 'Could not remove the temporary fixture directory.');
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testResolversUseTheSameResolutionForTheCheckAndResult(): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        mkdir($this->dir . '/folder');
        file_put_contents($this->dir . '/note.txt', 'ok');
        $reads = [];
        FilesystemProbe::$realpath = static function (string $path) use (&$reads): string|false {
            $reads[] = basename($path);
            return \realpath($path);
        };

        self::assertSame(realpath($this->dir . '/note.txt'), Filesystem::resolveFileWithin($this->dir, 'note.txt'));
        self::assertSame(realpath($this->dir . '/folder'), Filesystem::resolveDirWithin($this->dir, 'folder'));
        $counts = array_count_values($reads);
        self::assertSame(1, $counts['note.txt']);
        self::assertSame(1, $counts['folder']);
    }

    #[TestWith(['src'])]
    #[TestWith(['src/child/new'])]
    #[TestWith(['.'])]
    public function testRefusedOverlapLeavesTheTreeIntact(string $destination): void
    {
        mkdir($this->dir . '/src/child', 0777, true);
        file_put_contents($this->dir . '/src/child/note', 'nested');
        file_put_contents($this->dir . '/src/note', 'source');
        file_put_contents($this->dir . '/note', 'parent');
        $inventory = function (): array {
            $entries = new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS);
            $tree = [];
            foreach (new \RecursiveIteratorIterator($entries, \RecursiveIteratorIterator::SELF_FIRST) as $entry) {
                $tree[$entry->getPathname()] = $entry->isDir() ? null : file_get_contents($entry->getPathname());
            }
            ksort($tree);
            return $tree;
        };
        $before = $inventory();
        self::assertFalse(Filesystem::copyDirectory($this->dir . '/src', $this->dir . '/' . $destination));
        self::assertSame($before, $inventory());
    }

    public function testDirectorySizeRefusesALinkAsItsRoot(): void
    {
        $target = $this->dir . DIRECTORY_SEPARATOR . 'target';
        $alias = $this->dir . DIRECTORY_SEPARATOR . 'alias';
        mkdir($target . '/x', 0777, true);
        file_put_contents($target . '/note', '123');
        if (DIRECTORY_SEPARATOR === '\\') {
            $process = function_exists('proc_open')
                ? @proc_open('cmd.exe /d /c mklink /J alias target', [1 => ['file', 'NUL', 'w']],
                    $pipes, $this->dir, null, ['bypass_shell' => true])
                : false;
            if ($process === false || proc_close($process) !== 0) {
                self::markTestSkipped('Cannot create a directory junction in the temporary directory.');
            }
        } elseif (!function_exists('symlink') || !@symlink($target, $alias)) {
            self::markTestSkipped('Cannot create a directory symlink in the temporary directory.');
        }
        $s = DIRECTORY_SEPARATOR;
        try {
            self::assertSame(3, Filesystem::directorySize($target));
            self::assertSame(3, Filesystem::directorySize($target . $s . '.'));
            self::assertSame(3, Filesystem::directorySize($target . $s . 'x' . $s . '..'));
            self::assertFalse(Filesystem::directorySize($alias));
            self::assertFalse(Filesystem::directorySize($alias . $s . '.'), 'a trailing "." names the link');
            self::assertFalse(Filesystem::directorySize($alias . $s . 'x' . $s . '..'), 'a ".." after the link');
            self::assertSame(0, Filesystem::directorySize($alias . $s . 'x'), 'without "..", a link above the last folder is followed');
            self::assertSame(0, Filesystem::directorySize($alias . $s . 'x' . $s . '.'));
        } finally {
            DIRECTORY_SEPARATOR === '\\' ? rmdir($alias) : unlink($alias);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testFailedFileSizeInvalidatesTheWholeDirectorySum(): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        mkdir($this->dir . '/nested');
        file_put_contents($this->dir . '/first', '123');
        $unmeasurable = $this->dir . '/nested/second';
        file_put_contents($unmeasurable, '45');
        self::assertSame(5, Filesystem::directorySize($this->dir));
        FilesystemProbe::$unmeasurable = realpath($unmeasurable);
        self::assertFalse(Filesystem::directorySize($this->dir));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAnEntryWhoseMetadataCannotBeReadInvalidatesTheDirectorySum(): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        file_put_contents($this->dir . '/first', '123');
        file_put_contents($this->dir . '/hidden', '45');
        self::assertSame(5, Filesystem::directorySize($this->dir));
        $hidden = realpath($this->dir . '/hidden');
        FilesystemProbe::$lstat = static fn (string $path): array|false => realpath($path) === $hidden ? false : \lstat($path);
        try {
            self::assertFalse(Filesystem::directorySize($this->dir));
        } finally {
            FilesystemProbe::$lstat = null;
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAFailedStagingFileOrRenameIsAResultNotAWarningUnderAStrictHandler(): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        // Real warnings, as from a full or read-only filesystem.
        $missing = DIRECTORY_SEPARATOR . 'missing' . DIRECTORY_SEPARATOR . 'x';
        FilesystemProbe::$open = static fn (string $path, string $mode) => str_contains($path, '.helpers-')
            ? \fopen($path . $missing, $mode)
            : \fopen($path, $mode);
        // Like a framework's strict handler: it does not check error_reporting().
        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            self::assertFalse(Filesystem::putAtomic($this->dir . '/a.txt', 'x'));
            FilesystemProbe::$open = null;
            FilesystemProbe::$rename = static fn (string $from, string $to): bool => \rename($from, $to . $missing);
            self::assertFalse(Filesystem::putAtomic($this->dir . '/a.txt', 'x'));
        } finally {
            restore_error_handler();
            FilesystemProbe::$open = FilesystemProbe::$rename = null;
        }
        self::assertSame(['.', '..'], scandir($this->dir), 'no staging file is left');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAStrictCopyThatCannotReadAFileIsAResultNotAWarning(): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        mkdir($this->dir . '/src');
        file_put_contents($this->dir . '/src/a.txt', 'a');
        FilesystemProbe::$read = static function ($stream, int $length): string|false {
            trigger_error('read failed', E_USER_WARNING);

            return false;
        };
        set_error_handler(static function (int $severity, string $message): bool {
            if ((error_reporting() & $severity) === 0) {
                return false;
            }
            throw new \ErrorException($message, 0, $severity);
        });
        // A test process may report less than E_ALL; this handler must see the warning.
        $reporting = error_reporting(E_ALL);
        try {
            // The file handle is the copy's own: its failure is the result.
            self::assertFalse(Filesystem::copyDirectory($this->dir . '/src', $this->dir . '/copy', ['links' => 'fail']));
        } finally {
            error_reporting($reporting);
            restore_error_handler();
            FilesystemProbe::$read = null;
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAFolderWhoseDirModeCannotBeSetFailsTheCopy(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Windows mkdir() ignores the mode.');
        }
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        mkdir($this->dir . '/src');
        file_put_contents($this->dir . '/src/a.txt', 'a');
        // The final mode, without owner write, cannot be set (a read-only mount, an ACL).
        FilesystemProbe::$chmod = static fn (string $path, int $mode): bool => ($mode & 0200) !== 0 && \chmod($path, $mode);
        try {
            self::assertFalse(Filesystem::copyDirectory($this->dir . '/src', $this->dir . '/copy', ['dirMode' => 0555]));
        } finally {
            FilesystemProbe::$chmod = null;
        }
    }

    /**
     * Another process makes the destination (0700) between the copy's check and its mkdir():
     * that folder keeps its mode and is used, while a folder the copy makes gets dirMode. The
     * failed mkdir()'s warning reaches no error handler, not even one that throws.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAFolderAnotherProcessMakesKeepsItsMode(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Windows mkdir() ignores the mode.');
        }
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        mkdir($this->dir . '/src/sub', 0777, true);
        file_put_contents($this->dir . '/src/sub/a.txt', 'a');
        $copy = $this->dir . '/copy';
        FilesystemProbe::$mkdir = static function (string $path, int $mode, bool $recursive): bool {
            if (basename($path) === 'copy' && !is_dir($path)) {
                \mkdir($path, 0700);

                return \mkdir($path, $mode); // fails with a "File exists" warning
            }

            return \mkdir($path, $mode, $recursive);
        };
        $umask = umask(0022);
        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            self::assertTrue(Filesystem::copyDirectory($this->dir . '/src', $copy, ['dirMode' => 0555]));
            self::assertSame(0700, fileperms($copy) & 0777);
            self::assertSame(0555, fileperms($copy . '/sub') & 0777);
            self::assertSame('a', file_get_contents($copy . '/sub/a.txt'));
        } finally {
            restore_error_handler();
            umask($umask);
            FilesystemProbe::$mkdir = null;
            @chmod($copy . '/sub', 0755);
        }
    }

    /**
     * A folder the copy made is replaced while the copy runs: the replacement keeps its mode
     * (the made folder's mode is set only while it is still the folder made), and the copy fails.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAMadeFolderReplacedDuringTheCopyKeepsTheReplacementsMode(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Windows mkdir() ignores the mode.');
        }
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        mkdir($this->dir . '/src/sub', 0777, true);
        file_put_contents($this->dir . '/src/sub/a.txt', 'a');
        $copy = $this->dir . '/out/copy';
        FilesystemProbe::$mkdir = static function (string $path, int $mode, bool $recursive) use ($copy): bool {
            if (basename($path) === 'sub') {
                \rename($copy, $copy . '-moved');
                \mkdir($copy, 0700);

                return false;
            }

            return \mkdir($path, $mode, $recursive);
        };
        $umask = umask(0022);
        try {
            self::assertFalse(Filesystem::copyDirectory($this->dir . '/src', $copy, ['dirMode' => 0555]));
            clearstatcache();
            self::assertSame(0700, fileperms($copy) & 0777);
            self::assertSame(0555, fileperms($this->dir . '/out') & 0777);
        } finally {
            umask($umask);
            FilesystemProbe::$mkdir = null;
            @chmod($this->dir . '/out', 0755);
        }
    }

    /**
     * In a setgid folder, with a umask that takes owner write, the stage is opened to its owner
     * without losing the inherited setgid bit, so the published file keeps the folder's group.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheStageKeepsAnInheritedSetgidBit(): void
    {
        if (DIRECTORY_SEPARATOR === '\\' || PHP_OS_FAMILY !== 'Linux') {
            self::markTestSkipped('Linux setgid folder inheritance.');
        }
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        $folder = $this->dir . '/shared';
        mkdir($folder);
        if (!chmod($folder, 02775) || (fileperms($folder) & 02000) === 0) {
            self::markTestSkipped('The setgid bit cannot be set here.');
        }
        $stageModes = [];
        FilesystemProbe::$open = static function (string $path, string $mode) use (&$stageModes) {
            clearstatcache();
            $stageModes[] = fileperms(dirname($path)) & 07777;

            return \fopen($path, $mode);
        };
        $umask = umask(0222);
        try {
            self::assertTrue(Filesystem::putAtomic($folder . '/a.txt', 'a', 0644));
        } finally {
            umask($umask);
            FilesystemProbe::$open = null;
        }
        self::assertSame([02700], $stageModes);
        self::assertSame('a', file_get_contents($folder . '/a.txt'));
    }

    /**
     * A chmod() that drops the inherited setgid bit (a user outside the folder's group) stages
     * nothing: the write fails, and neither a file nor a stage is left behind.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAStageThatLosesSetgidPublishesNothing(): void
    {
        if (DIRECTORY_SEPARATOR === '\\' || PHP_OS_FAMILY !== 'Linux') {
            self::markTestSkipped('Linux setgid folder inheritance.');
        }
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        $folder = $this->dir . '/shared';
        mkdir($folder);
        if (!chmod($folder, 02775) || (fileperms($folder) & 02000) === 0) {
            self::markTestSkipped('The setgid bit cannot be set here.');
        }
        FilesystemProbe::$chmod = static fn (string $path, int $mode): bool => \chmod($path, $mode & ~02000);
        $umask = umask(0222);
        try {
            self::assertFalse(Filesystem::putAtomic($folder . '/a.txt', 'a', 0644));
        } finally {
            umask($umask);
            FilesystemProbe::$chmod = null;
        }
        self::assertSame(['.', '..'], scandir($folder));
    }

    /**
     * Folders a copy makes inside a setgid folder keep the inherited setgid bit through both
     * mode changes, so the whole copy keeps the folder's group.
     */
    public function testCopiedFoldersKeepAnInheritedSetgidBit(): void
    {
        if (DIRECTORY_SEPARATOR === '\\' || PHP_OS_FAMILY !== 'Linux') {
            self::markTestSkipped('Linux setgid folder inheritance.');
        }
        $folder = $this->dir . '/shared';
        mkdir($folder);
        if (!chmod($folder, 02775) || (fileperms($folder) & 02000) === 0) {
            self::markTestSkipped('The setgid bit cannot be set here.');
        }
        mkdir($this->dir . '/src/sub/deep', 0777, true);
        file_put_contents($this->dir . '/src/sub/deep/a.txt', 'a');
        $copy = $folder . '/copy';
        $umask = umask(0022);
        try {
            // 0555 keeps the owner out, so each folder is opened and then set.
            self::assertTrue(Filesystem::copyDirectory($this->dir . '/src', $copy, ['dirMode' => 0555]));
            clearstatcache();
            foreach (['', '/sub', '/sub/deep'] as $dir) {
                self::assertSame(02555, fileperms($copy . $dir) & 07777, 'copy' . $dir);
            }
            self::assertSame('a', file_get_contents($copy . '/sub/deep/a.txt'));
        } finally {
            umask($umask);
            foreach (['/sub/deep', '/sub', ''] as $dir) {
                @chmod($copy . $dir, 0755);
            }
        }
    }

    /**
     * A chmod() that drops the inherited setgid bit (a user outside the folder's group) fails
     * the copy before anything goes into the folder.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testACopiedFolderThatLosesSetgidFailsTheCopy(): void
    {
        if (DIRECTORY_SEPARATOR === '\\' || PHP_OS_FAMILY !== 'Linux') {
            self::markTestSkipped('Linux setgid folder inheritance.');
        }
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        $folder = $this->dir . '/shared';
        mkdir($folder);
        if (!chmod($folder, 02775) || (fileperms($folder) & 02000) === 0) {
            self::markTestSkipped('The setgid bit cannot be set here.');
        }
        mkdir($this->dir . '/src/sub', 0777, true);
        file_put_contents($this->dir . '/src/sub/a.txt', 'a');
        $copy = $folder . '/copy';
        FilesystemProbe::$chmod = static fn (string $path, int $mode): bool => \chmod($path, $mode & ~02000);
        $umask = umask(0022);
        try {
            self::assertFalse(Filesystem::copyDirectory($this->dir . '/src', $copy, ['dirMode' => 0555]));
            self::assertFileDoesNotExist($copy . '/sub/a.txt');
        } finally {
            umask($umask);
            FilesystemProbe::$chmod = null;
            @chmod($copy, 0755);
        }
    }

    /** A "\" ends a POSIX folder name: the guard goes into that folder, not its namesake without it. */
    public function testSecureDirKeepsATrailingBackslashOfAPosixName(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('A "\" is a separator on Windows.');
        }
        mkdir($this->dir . '/box');
        self::assertTrue(Filesystem::secureDir($this->dir . '/box\\'));
        self::assertFileExists($this->dir . '/box\\/index.html');
        self::assertFileDoesNotExist($this->dir . '/box/index.html');
    }

    /**
     * mkdir() of a folder another process makes at the same moment succeeds, and the failed
     * call's warning reaches no error handler, not even one that throws.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMkdirRacingAnotherProcessIsQuiet(): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        $dir = $this->dir . '/made';
        FilesystemProbe::$mkdir = static function (string $path, int $mode, bool $recursive): bool {
            \mkdir($path);

            return \mkdir($path, $mode, $recursive); // fails with a "File exists" warning
        };
        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            self::assertTrue(Filesystem::mkdir($dir));
        } finally {
            restore_error_handler();
            FilesystemProbe::$mkdir = null;
        }
        self::assertDirectoryExists($dir);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testDirectorySizeRefusesALinkToAFilesystemRootBeforeReadingIt(): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        $root = $this->dir;
        while (dirname($root) !== $root) {
            $root = dirname($root);
        }
        $alias = $this->dir . DIRECTORY_SEPARATOR . 'alias';
        if (DIRECTORY_SEPARATOR === '\\') {
            $process = function_exists('proc_open')
                ? @proc_open('cmd.exe /d /c mklink /J alias ' . $root, [1 => ['file', 'NUL', 'w']],
                    $pipes, $this->dir, null, ['bypass_shell' => true])
                : false;
            if ($process === false || proc_close($process) !== 0) {
                self::markTestSkipped('Cannot create a directory junction in the temporary directory.');
            }
        } elseif (!function_exists('symlink') || !@symlink($root, $alias)) {
            self::markTestSkipped('Cannot create a directory symlink in the temporary directory.');
        }
        $read = [];
        // Never let the test scan a whole filesystem, whatever the helper decides.
        FilesystemProbe::$scandir = static function (string $directory) use (&$read, $root): array|false {
            $read[] = $directory;

            return realpath($directory) === realpath($root) ? false : \scandir($directory);
        };
        try {
            self::assertFalse(Filesystem::directorySize($alias));
            self::assertFalse(Filesystem::directorySize($alias . DIRECTORY_SEPARATOR . '.'));
            self::assertSame([], $read, 'the link is refused before its target is read');
            self::assertFalse(Filesystem::directorySize($root));
            self::assertCount(1, $read, 'a root named directly is still read');
            self::assertSame(realpath($root), realpath($read[0]));
        } finally {
            FilesystemProbe::$scandir = null;
            DIRECTORY_SEPARATOR === '\\' ? rmdir($alias) : unlink($alias);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testACopiedFileIsReportedEvenWhenItsModeCannotBeSet(): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        mkdir($this->dir . '/src');
        file_put_contents($this->dir . '/src/note', 'copied');
        FilesystemProbe::$chmod = static fn (string $path, int $mode): bool => is_dir($path) && \chmod($path, $mode);
        $written = [];
        $copied = Filesystem::copyDirectory($this->dir . '/src', $this->dir . '/out', [
            'fileMode' => 0640,
            'onFile' => static function (string $file) use (&$written): void {
                $written[] = $file;
            },
        ]);
        FilesystemProbe::$chmod = null;
        self::assertFalse($copied, 'the mode failure is reported');
        self::assertSame('copied', file_get_contents($this->dir . '/out/note'));
        self::assertCount(1, $written, 'the written file is reported once');
        self::assertSame(realpath($this->dir . '/out/note'), realpath($written[0]));
    }

    /**
     * The file's chmod() fails with a warning, and the caller's error handler throws even
     * under "@": the copy still returns false and reports the written file.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testACopiedFileIsReportedWhenItsModeWarnsUnderAThrowingHandler(): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        mkdir($this->dir . '/src');
        file_put_contents($this->dir . '/src/note', 'copied');
        FilesystemProbe::$chmod = static function (string $path, int $mode): bool {
            if (is_dir($path)) {
                return \chmod($path, $mode);
            }
            trigger_error('chmod(): Operation not permitted', E_USER_WARNING);

            return false;
        };
        $written = [];
        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            $copied = Filesystem::copyDirectory($this->dir . '/src', $this->dir . '/out', [
                'fileMode' => 0640,
                'onFile' => static function (string $file) use (&$written): void {
                    $written[] = $file;
                },
            ]);
        } finally {
            restore_error_handler();
            FilesystemProbe::$chmod = null;
        }
        self::assertFalse($copied, 'the mode failure is reported');
        self::assertCount(1, $written, 'the written file is reported');
        self::assertSame(realpath($this->dir . '/out/note'), realpath($written[0]));
    }

    /**
     * An onFile callback moves the destination folder away and puts a new folder, or a
     * link to the moved one, in its place: the copy fails before the next file, which goes
     * into neither, also when the moved folder already held the last file.
     *
     * @param list<string> $files
     */
    #[TestWith([['a.txt', 'b.txt'], false])]
    #[TestWith([['a.txt'], false])]
    #[TestWith([['a.txt', 'b.txt'], true])]
    public function testAnOnFileCallbackThatReplacesTheDestinationFailsTheCopy(array $files, bool $link): void
    {
        if (!$link) {
            $this->requireFolderIdentities();
        }
        mkdir($this->dir . '/src');
        foreach ($files as $file) {
            file_put_contents($this->dir . '/src/' . $file, $file);
        }
        $out = $this->dir . DIRECTORY_SEPARATOR . 'out';
        $calls = 0;
        $replaced = false;
        $copied = Filesystem::copyDirectory($this->dir . '/src', $out, [
            'onFile' => function () use ($out, $link, &$calls, &$replaced): void {
                if ($calls++ > 0) {
                    return;
                }
                rename($out, $out . '-old');
                if (!$link) {
                    $replaced = mkdir($out);
                } elseif (DIRECTORY_SEPARATOR === '\\') {
                    $process = function_exists('proc_open')
                        ? @proc_open('cmd.exe /d /c mklink /J out out-old', [1 => ['file', 'NUL', 'w']],
                            $pipes, $this->dir, null, ['bypass_shell' => true])
                        : false;
                    $replaced = $process !== false && proc_close($process) === 0;
                } else {
                    $replaced = function_exists('symlink') && @symlink($out . '-old', $out);
                }
            },
        ]);
        if (!$replaced) {
            self::markTestSkipped('Cannot put a folder or a directory link in place of the destination.');
        }
        self::assertFalse($copied);
        self::assertSame(1, $calls, 'no file is written after the replacement');
        self::assertSame(['a.txt'], array_values(array_diff(scandir($out . '-old'), ['.', '..'])));
        if (!$link) {
            self::assertSame([], array_values(array_diff(scandir($out), ['.', '..'])));
        }
    }

    /**
     * An onFile callback moves the destination folder away, makes a new one, and moves the
     * subfolder the copy is in back into it: the subfolder is the one the copy made, but
     * the folder around it is not, so the copy fails before the next file.
     */
    #[TestWith([false, 0775])]
    #[TestWith([true, 0775])]
    #[TestWith([true, 0555])]
    public function testAnOnFileCallbackThatReplacesAnEnclosingFolderFailsTheCopy(bool $aboveRoot, int $mode): void
    {
        $this->requireFolderIdentities();
        mkdir($this->dir . '/src/sub', 0777, true);
        file_put_contents($this->dir . '/src/sub/a.txt', 'a');
        file_put_contents($this->dir . '/src/sub/b.txt', 'b');
        $out = $this->dir . DIRECTORY_SEPARATOR . 'out';
        $calls = 0;
        $copied = Filesystem::copyDirectory($this->dir . ($aboveRoot ? '/src/sub' : '/src'), $out . ($aboveRoot ? '/sub' : ''), [
            'dirMode' => $mode,
            'onFile' => static function () use ($out, &$calls): void {
                if ($calls++ === 0) {
                    rename($out, $out . '-old');
                    mkdir($out);
                    rename($out . '-old' . DIRECTORY_SEPARATOR . 'sub', $out . DIRECTORY_SEPARATOR . 'sub');
                }
            },
        ]);
        if (DIRECTORY_SEPARATOR === '/' && $mode === 0555) {
            chmod($out . '/sub', 0700);
        }
        self::assertFalse($copied);
        self::assertSame(1, $calls, 'no file is written after the replacement');
        self::assertSame(['a.txt'], array_values(array_diff(scandir($out . '/sub'), ['.', '..'])));
    }

    /**
     * The onFile callback reads the destination folder with lstat() (PHP 8.2 then answers a
     * later stat() of it from its cache) and has another process move it away and make a new
     * one: the copy still sees the replacement.
     */
    public function testAnOnFileCallbackSeesAFolderReplacedByAnotherProcess(): void
    {
        $this->requireFolderIdentities();
        if (!function_exists('proc_open')) {
            self::markTestSkipped('proc_open() is disabled.');
        }
        mkdir($this->dir . '/src');
        file_put_contents($this->dir . '/src/a.txt', 'a');
        $out = $this->dir . DIRECTORY_SEPARATOR . 'out';
        $called = $replaced = false;
        $copied = Filesystem::copyDirectory($this->dir . '/src', $out, [
            'onFile' => function () use ($out, &$called, &$replaced): void {
                $called = true;
                self::assertIsArray(lstat($out));
                $command = DIRECTORY_SEPARATOR === '\\'
                    ? 'cmd.exe /d /c move out out-old >NUL && mkdir out'
                    : ['sh', '-c', 'mv out out-old && mkdir out'];
                $process = @proc_open($command, [1 => ['pipe', 'w']], $pipes, $this->dir, null, ['bypass_shell' => true]);
                if ($process !== false) {
                    stream_get_contents($pipes[1]);
                    fclose($pipes[1]);
                    $replaced = proc_close($process) === 0;
                }
            },
        ]);
        self::assertTrue($called, 'the callback ran');
        if (!$replaced) {
            self::markTestSkipped('Another process could not replace the destination.');
        }
        self::assertFalse($copied);
        self::assertSame(['a.txt'], array_values(array_diff(scandir($out . '-old'), ['.', '..'])));
    }

    /**
     * POSIX: a dirMode without owner write has each folder the copy makes opened, and set
     * once its entries are in. An onFile callback that reads the destination with lstat(),
     * has another process put a new folder in its place, and throws: the new folder keeps
     * its own mode.
     */
    public function testAThrowingCallbackLeavesAFolderPutInPlaceByAnotherProcessAlone(): void
    {
        if (DIRECTORY_SEPARATOR !== '/' || !function_exists('proc_open') || !function_exists('umask')) {
            self::markTestSkipped('POSIX with proc_open() and umask() only.');
        }
        $this->requireFolderIdentities();
        mkdir($this->dir . '/src');
        file_put_contents($this->dir . '/src/a.txt', 'a');
        $out = $this->dir . '/out';
        $replaced = false;
        try {
            Filesystem::copyDirectory($this->dir . '/src', $out, [
                'dirMode' => 0555,
                'onFile' => function () use ($out, &$replaced): void {
                    self::assertIsArray(lstat($out));
                    $process = @proc_open(['sh', '-c', 'mv out out-old && mkdir -m 0700 out'], [1 => ['pipe', 'w']], $pipes, $this->dir);
                    if ($process !== false) {
                        stream_get_contents($pipes[1]);
                        fclose($pipes[1]);
                        $replaced = proc_close($process) === 0;
                    }
                    throw new \RuntimeException('stop');
                },
            ]);
            self::fail('the callback threw');
        } catch (\RuntimeException $e) {
            self::assertSame('stop', $e->getMessage());
        }
        try {
            if (!$replaced) {
                self::markTestSkipped('Another process could not replace the destination.');
            }
            clearstatcache();
            self::assertSame(0700, fileperms($out) & 0777, 'the folder put in place keeps its mode');
        } finally {
            // Unreplaced, the copy set out to 0555 with a.txt inside; tearDown needs owner write.
            @chmod($out, 0755);
            @chmod($out . '-old', 0755);
        }
    }

    /** Skips a test that tells folders apart by identity where the filesystem gives none. */
    private function requireFolderIdentities(): void
    {
        $stat = stat($this->dir);
        if ($stat === false || $stat['ino'] === 0) {
            self::markTestSkipped('The filesystem gives folders no identity (inode 0).');
        }
    }

    /**
     * On a filesystem that gives no identity (inode 0), an onFile callback that moves the
     * destination away after the last file still fails the copy: the folder is gone.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAnOnFileCallbackThatRemovesTheDestinationFailsTheCopyWithoutInodes(): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        mkdir($this->dir . '/src');
        file_put_contents($this->dir . '/src/a.txt', 'a');
        $out = $this->dir . DIRECTORY_SEPARATOR . 'out';
        FilesystemProbe::$stat = static function (string $path): array|false {
            $stat = \stat($path);
            if ($stat !== false) {
                $stat['ino'] = $stat[1] = 0;
            }

            return $stat;
        };
        try {
            $copied = Filesystem::copyDirectory($this->dir . '/src', $out, [
                'onFile' => static function () use ($out): void {
                    rename($out, $out . '-old');
                },
            ]);
        } finally {
            FilesystemProbe::$stat = null;
        }
        self::assertFalse($copied);
        self::assertSame(['a.txt'], array_values(array_diff(scandir($out . '-old'), ['.', '..'])));
    }

    /**
     * Windows: a directory link to a folder that skip leaves out (so only its own identity
     * is collected), or to one inside it, also by way of a junction to it, is refused, as its
     * copy would point into the source; a link to a folder outside the source is still
     * recreated. Creating a symlink needs a privilege, so a plain folder is reported as the
     * link and readlink() and symlink() are simulated; readlink() gives the target unresolved.
     * A folder on the way that gives no identity (stat() fails) does not end the check.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestWith(['src/secret', false])]
    #[TestWith(['src/secret/deep', false])]
    #[TestWith(['src/secret/hidden/deep', false])]
    #[TestWith(['alias/deep', false])]
    #[TestWith(['outside', true])]
    public function testAWindowsLinkIntoASkippedFolderIsRefused(string $target, bool $copied): void
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            self::markTestSkipped('Only Windows readlink() resolves a link target; POSIX keeps its text.');
        }
        if (!function_exists('symlink')) {
            self::markTestSkipped('symlink() is disabled, so no directory link is copied.');
        }
        // A link whose target gives no identity is refused, the outside one too.
        $this->requireFolderIdentities();
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        mkdir($this->dir . '/src/secret/deep', 0777, true);
        mkdir($this->dir . '/src/secret/hidden/deep', 0777, true);
        mkdir($this->dir . '/src/link');
        mkdir($this->dir . '/outside');
        file_put_contents($this->dir . '/src/secret/key', 'secret');
        if (str_starts_with($target, 'alias/')) {
            $process = function_exists('proc_open')
                ? @proc_open('cmd.exe /d /c mklink /J alias src\secret', [1 => ['file', 'NUL', 'w']],
                    $pipes, $this->dir, null, ['bypass_shell' => true])
                : false;
            if ($process === false || proc_close($process) !== 0) {
                self::markTestSkipped('Cannot create a directory junction in the temporary directory.');
            }
        }
        $link = (string) realpath($this->dir . '/src/link');
        $hidden = (string) realpath($this->dir . '/src/secret/hidden');
        $resolved = $this->dir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $target);
        $made = [];
        FilesystemProbe::$stat = static fn (string $path): array|false => realpath($path) === $hidden ? false : \stat($path);
        FilesystemProbe::$isLink = static fn (string $path): bool => realpath($path) === $link || \is_link($path);
        FilesystemProbe::$readlink = static fn (string $path): string|false => realpath($path) === $link ? $resolved : \readlink($path);
        FilesystemProbe::$symlink = static function (string $to, string $from) use (&$made): bool {
            $made[] = [$to, basename($from)];

            return true;
        };
        try {
            $result = Filesystem::copyDirectory($this->dir . '/src', $this->dir . '/out', [
                'skip' => static fn (string $path): bool => $path === 'secret',
            ]);
        } finally {
            FilesystemProbe::$isLink = FilesystemProbe::$readlink = FilesystemProbe::$symlink = FilesystemProbe::$stat = null;
        }
        self::assertSame($copied, $result);
        self::assertSame($copied ? [[$resolved, 'link']] : [], $made);
        self::assertFileDoesNotExist($this->dir . '/out/secret');
    }

    /**
     * scandir() fails with a warning (a folder that can be searched but not read), and the
     * caller's error handler throws even under "@": directorySize() returns false.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAnUnreadableFolderSizeIsFalseUnderAThrowingHandler(): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        mkdir($this->dir . '/d');
        file_put_contents($this->dir . '/d/a.txt', 'a');
        $scans = 0;
        FilesystemProbe::$scandir = static function (string $directory) use (&$scans): array|false {
            $scans++;
            trigger_error('scandir(' . $directory . '): Failed to open directory', E_USER_WARNING);

            return false;
        };
        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            $size = Filesystem::directorySize($this->dir . '/d');
        } finally {
            restore_error_handler();
            FilesystemProbe::$scandir = null;
        }
        self::assertFalse($size);
        self::assertSame(1, $scans, 'the folder was scanned');
    }

    /**
     * A read-only mode is set on the staged file before the caller's stream is read. When
     * the read fails, the staged file is still removed (Windows does not delete a read-only
     * file), and the destination is unchanged.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAFailedReadLeavesNoReadOnlyStagedFile(): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        $destination = $this->dir . DIRECTORY_SEPARATOR . 'out';
        file_put_contents($destination, 'original');
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, 'new contents');
        rewind($stream);
        $reads = 0;
        $readOnly = null;
        $staged = $this->dir . '/.helpers-*' . (DIRECTORY_SEPARATOR === '\\' ? '.tmp' : '/staged.tmp');
        FilesystemProbe::$read = static function () use (&$reads, &$readOnly, $staged): bool {
            $reads++;
            clearstatcache();
            $files = glob($staged) ?: [];
            $readOnly = count($files) === 1 && (fileperms($files[0]) & 0222) === 0;

            return false;
        };
        try {
            self::assertFalse(Filesystem::putAtomic($destination, $stream, 0444));
        } finally {
            FilesystemProbe::$read = null;
            fclose($stream);
        }
        self::assertSame(1, $reads, 'the stream was read after the mode was set');
        self::assertTrue($readOnly, 'the one staged file was read-only when the read failed');
        self::assertSame('original', file_get_contents($destination));
        self::assertSame(['out'], array_values(array_diff(scandir($this->dir), ['.', '..'])));
    }

    /**
     * No mode is requested, but a umask without owner write makes the staged file read-only
     * (on Windows): a failed read still removes it.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAFailedReadUnderAReadOnlyUmaskLeavesNoStagedFile(): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, 'new contents');
        rewind($stream);
        $reads = 0;
        FilesystemProbe::$read = static function () use (&$reads): bool {
            $reads++;

            return false;
        };
        $umask = umask(0222);
        try {
            self::assertFalse(Filesystem::putAtomic($this->dir . DIRECTORY_SEPARATOR . 'new', $stream));
        } finally {
            umask($umask);
            FilesystemProbe::$read = null;
            fclose($stream);
        }
        self::assertSame(1, $reads);
        self::assertSame([], array_values(array_diff(scandir($this->dir), ['.', '..'])));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAGuardIsRenamedIntoPlaceWhenAHardLinkFailsUnderAStrictHandler(): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        $guarded = $this->dir . DIRECTORY_SEPARATOR . 'guarded';
        // A real warning from a failed hard link, as on a filesystem without them.
        FilesystemProbe::$link = static fn (string $from, string $to): bool
            => \link($from, $to . DIRECTORY_SEPARATOR . 'missing' . DIRECTORY_SEPARATOR . 'link');
        // Like a framework's strict handler: it does not check error_reporting().
        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            $secured = Filesystem::secureDir($guarded);
        } finally {
            restore_error_handler();
            FilesystemProbe::$link = null;
        }
        self::assertTrue($secured);
        self::assertSame('<script>history.go(-1);</script>', file_get_contents($guarded . '/index.html'));
        self::assertSame(['.', '..', 'index.html'], scandir($guarded), 'no staged file is left');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAGuardThatCannotBePublishedLeavesNoStagedFile(): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        $guarded = $this->dir . DIRECTORY_SEPARATOR . 'guarded';
        FilesystemProbe::$link = static fn (string $from, string $to): bool
            => \link($from, $to . DIRECTORY_SEPARATOR . 'missing' . DIRECTORY_SEPARATOR . 'link');
        FilesystemProbe::$rename = static fn (string $from, string $to): bool
            => \rename($from, $to . DIRECTORY_SEPARATOR . 'missing' . DIRECTORY_SEPARATOR . 'name');
        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            $secured = Filesystem::secureDir($guarded);
        } finally {
            restore_error_handler();
            FilesystemProbe::$link = null;
            FilesystemProbe::$rename = null;
        }
        self::assertFalse($secured);
        self::assertSame(['.', '..'], scandir($guarded), 'no staged file is left');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAGuardWriteThatThrowsLeavesNoStagedFile(): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        $guarded = $this->dir . DIRECTORY_SEPARATOR . 'guarded';
        // Like a strict handler throwing on a write warning (a full disk).
        FilesystemProbe::$write = static function (): never {
            throw new \ErrorException('fwrite(): write failed');
        };
        try {
            Filesystem::secureDir($guarded);
            self::fail('the exception passes through');
        } catch (\ErrorException $e) {
            self::assertSame('fwrite(): write failed', $e->getMessage());
        } finally {
            FilesystemProbe::$write = null;
        }
        self::assertSame(['.', '..'], scandir($guarded), 'the staged file is closed and removed');
    }

    public function testImageExtensionWorksEvenWhenTheFileIsMissing(): void
    {
        self::assertTrue(Filesystem::isImage($this->dir . '/missing.png'));
        self::assertFalse(Filesystem::isImage($this->dir . '/missing.dat'));
    }

    public function testImageContentWithAnUnrelatedSuffixIsRecognizedByMime(): void
    {
        if (!extension_loaded('fileinfo')) {
            self::markTestSkipped('MIME detection requires fileinfo.');
        }
        $file = $this->dir . '/picture.dat';
        file_put_contents($file, base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw=='));
        self::assertTrue(Filesystem::isImage($file));
    }

    public function testContainmentRequiresARealDirectoryAndASegmentBoundary(): void
    {
        $box = $this->dir . '/box';
        mkdir($box);
        mkdir($box . '2');
        $file = $box . '2/note';
        file_put_contents($file, 'sibling');
        self::assertFalse(Filesystem::isWithin($this->dir . '/missing/child', $this->dir . '/missing'));
        self::assertFalse(Filesystem::isWithin($file, $file));
        self::assertFalse(Filesystem::isWithin($file, $box));
        self::assertTrue(Filesystem::isWithin($box . '/new/child', $box));
    }

    public function testCaseOfTheRootWithAMissingSuffix(): void
    {
        mkdir($this->dir . '/box');
        mkdir($this->dir . '/BOX2');
        $root = $this->dir . '/box';
        $candidate = $this->dir . '/BOX/future/item';
        // The fixture's own filesystem decides: a Windows folder can be case-sensitive.
        if (!is_dir($this->dir . '/BOX')) {
            mkdir($this->dir . '/BOX');
            self::assertFalse(Filesystem::isWithin($candidate, $root));
        } elseif (DIRECTORY_SEPARATOR === '\\') {
            self::assertTrue(Filesystem::isWithin($candidate, $root));
        } else {
            self::markTestSkipped('Case-sensitive filesystem or Windows required.');
        }
        self::assertFalse(Filesystem::isWithin($this->dir . '/BOX2/future/item', $root));
    }

    public function testAtomicWriteReadsFromCurrentPositionAndLeavesStreamOpen(): void
    {
        $stream = fopen('php://temp', 'w+b');
        try {
            fwrite($stream, 'omit:keep');
            fseek($stream, 5);
            self::assertTrue(Filesystem::putAtomic($this->dir . '/out', $stream));
            self::assertSame('keep', file_get_contents($this->dir . '/out'));
            self::assertTrue(is_resource($stream));
            self::assertTrue(rewind($stream));
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testInvalidAtomicContentIsRejected(bool $useStream): void
    {
        $content = $useStream ? fopen($this->dir . '/input', 'wb') : [];
        try {
            $this->expectException(\InvalidArgumentException::class);
            Filesystem::putAtomic($this->dir . '/out', $content);
        } finally {
            if (is_resource($content)) {
                fclose($content);
            }
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestWith(['success'])]
    #[TestWith(['read failure'])]
    #[TestWith(['short write'])]
    #[TestWith(['rename failure'])]
    public function testOnlyACompleteSiblingCanReplaceTheDestination(string $scenario): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        $destination = $this->dir . DIRECTORY_SEPARATOR . 'out';
        file_put_contents($destination, 'original');
        $this->requireFileMode($destination, 0640);
        if (DIRECTORY_SEPARATOR !== '\\') {
            $this->requireFileMode($destination, 0600); // Distinguish the requested mode from the old one.
        }
        $contents = str_repeat('abcdefg', 25000);
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $contents);
        rewind($stream);
        $opens = [];
        $writes = 0;
        $renames = 0;
        // Staged in a new folder beside the destination (on Windows, beside it).
        FilesystemProbe::$open = static function ($path, $mode) use (&$opens, $destination) {
            self::assertSame(dirname($destination), dirname($path, DIRECTORY_SEPARATOR === '\\' ? 1 : 2));
            self::assertNotSame($destination, $path);
            self::assertStringStartsWith('x', $mode);
            $opens[] = $path;
            return fopen($path, $mode);
        };
        // Whatever the staged file's own mode, no other user can reach it while it is written.
        FilesystemProbe::$write = static function ($out, $chunk) use ($destination, $scenario, &$writes, &$opens) {
            self::assertSame('original', file_get_contents($destination));
            if (DIRECTORY_SEPARATOR !== '\\') {
                self::assertSame(0700, fileperms(dirname($opens[0])) & 0777);
            }
            ++$writes;
            return fwrite($out, $scenario === 'short write' && $writes === 2 ? substr($chunk, 1) : $chunk);
        };
        FilesystemProbe::$read = static fn ($input, $length) => $scenario === 'read failure' && ftell($input) > 0
            ? false : fread($input, $length);
        // The requested mode is in place when the file is published.
        FilesystemProbe::$rename = static function ($from, $to) use ($contents, $destination, $scenario, &$renames) {
            ++$renames;
            self::assertSame($destination, $to);
            self::assertSame('original', file_get_contents($to));
            self::assertSame($contents, file_get_contents($from));
            if (DIRECTORY_SEPARATOR !== '\\') {
                self::assertSame(0640, fileperms($from) & 0777);
            }
            return $scenario !== 'rename failure' && rename($from, $to);
        };
        try {
            self::assertSame($scenario === 'success', Filesystem::putAtomic($destination, $stream, 0640));
            self::assertSame($scenario === 'success' ? $contents : 'original', file_get_contents($destination));
            self::assertSame(['.', '..', 'out'], scandir($this->dir));
            self::assertCount(1, $opens);
            self::assertGreaterThanOrEqual($scenario === 'read failure' ? 1 : 2, $writes);
            self::assertSame(in_array($scenario, ['success', 'rename failure'], true) ? 1 : 0, $renames);
        } finally {
            fclose($stream);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSuccessiveAtomicWritesUseDifferentSiblings(): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        $siblings = [];
        FilesystemProbe::$open = static function ($path, $mode) use (&$siblings) {
            $siblings[] = $path;
            return fopen($path, $mode);
        };
        $destination = $this->dir . '/out';
        self::assertTrue(Filesystem::putAtomic($destination, 'first'));
        unlink($destination);
        self::assertTrue(Filesystem::putAtomic($destination, 'second'));
        self::assertCount(2, array_unique($siblings));
        self::assertSame(['.', '..', 'out'], scandir($this->dir));
    }

    public function testReplacementKeepsExecuteBitsWhenModeIsOmitted(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Windows does not expose the POSIX execute bits that this replacement must preserve.');
        }
        $path = $this->dir . '/executable';
        file_put_contents($path, 'original');
        $this->requireFileMode($path, 0751);
        self::assertTrue(Filesystem::putAtomic($path, 'new'));
        clearstatcache(true, $path);
        self::assertSame(0751, fileperms($path) & 0777);
    }

    private function requireFileMode(string $path, int $mode): void
    {
        if (!function_exists('chmod') || !@chmod($path, $mode)) {
            self::markTestSkipped('Cannot change file permissions in the temporary directory.');
        }
        clearstatcache(true, $path);
        if (DIRECTORY_SEPARATOR !== '\\' && (fileperms($path) & 0777) !== $mode) {
            self::markTestSkipped('The temporary filesystem does not support the requested POSIX mode.');
        }
    }

    /** An unregistered wrapper's warning does not reach the caller's throwing handler. */
    public function testReadJsonGivesNullForUnknownSchemeUnderStrictHandler(): void
    {
        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            self::assertNull(Filesystem::readJson('unregistered-scheme://example'));
        } finally {
            restore_error_handler();
        }
    }

    /** Observe the guard just before publication, including a competing writer. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestWith(['publish'])]
    #[TestWith(['competing guard'])]
    #[TestWith(['rename fallback'])]
    #[TestWith(['neither available'])]
    public function testGuardAppearsCompleteAndKeepsACompetingGuard(string $scenario): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        $guard = $this->dir . DIRECTORY_SEPARATOR . 'index.html';
        $contents = '<script>history.go(-1);</script>';
        $observe = static function ($from, $to) use ($guard, $contents): void {
            self::assertSame($guard, $to);
            self::assertSame(dirname($guard), dirname($from));
            self::assertFileDoesNotExist($guard);
            self::assertSame($contents, file_get_contents($from));
        };
        $events = [];
        FilesystemProbe::$link = static function ($from, $to) use ($scenario, $observe, &$events) {
            $events[] = 'link';
            $observe($from, $to);
            if ($scenario === 'competing guard') {
                file_put_contents($to, 'site guard');
                return false;
            }
            if ($scenario !== 'publish') {
                return false;
            }
            if (!@link($from, $to)) {
                self::markTestSkipped('Cannot create a hard link in the temporary directory.');
            }
            return true;
        };
        FilesystemProbe::$rename = static function ($from, $to) use ($scenario, $observe, &$events) {
            $events[] = 'rename';
            $observe($from, $to);
            return $scenario !== 'neither available' && rename($from, $to);
        };
        if (!function_exists('link')) {
            self::markTestSkipped('The controlled hard-link attempt needs PHP link().');
        }
        self::assertSame($scenario !== 'neither available', Filesystem::secureDir($this->dir));
        if ($scenario === 'neither available') {
            self::assertSame(['.', '..'], scandir($this->dir));
        } else {
            self::assertSame($scenario === 'competing guard' ? 'site guard' : $contents, file_get_contents($guard));
            self::assertSame(['.', '..', 'index.html'], scandir($this->dir));
        }
        self::assertSame(in_array($scenario, ['rename fallback', 'neither available'], true) ? ['link', 'rename'] : ['link'], $events);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testReplaceRefusesACrossDeviceMove(): void
    {
        require_once __DIR__ . '/fixtures/filesystem-probe.php';
        $device = stat($this->dir)['dev'];
        $other = null;
        foreach ($this->volumeDirectories() as $candidate) {
            $stat = @stat($candidate);
            if ($stat !== false && ($stat['mode'] & 0170000) === 0040000 && $stat['dev'] !== $device
                && is_writable($candidate)) {
                $other = $candidate;
                break;
            }
        }
        if ($other === null) {
            self::markTestSkipped('No writable directory found on a second filesystem with a different device ID.');
        }
        $source = $this->dir . '/original';
        $local = $this->dir . '/renamed';
        $remote = rtrim($other, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . basename($this->dir);
        self::assertFileDoesNotExist($remote);
        // Observe a forbidden native rename before PHP can copy onto the other volume.
        FilesystemProbe::$rename = static function ($from, $to) use ($remote): bool {
            self::assertNotSame($remote, $to, 'replace() attempted a cross-device rename.');
            return rename($from, $to);
        };
        file_put_contents($source, 'keep');
        self::assertTrue(Filesystem::replace($source, $local));
        self::assertFileDoesNotExist($source);
        try {
            self::assertFalse(Filesystem::replace($local, $remote));
            self::assertSame('keep', file_get_contents($local));
            self::assertFileDoesNotExist($remote);
        } finally {
            // Remove an unexpected copy if a future implementation adds a separate copy fallback.
            if (is_file($remote)) {
                unlink($remote);
            }
        }
    }

    private function volumeDirectories(): iterable
    {
        yield __DIR__;
        if (DIRECTORY_SEPARATOR === '\\') {
            foreach (range('A', 'Z') as $letter) {
                yield $letter . ':' . DIRECTORY_SEPARATOR;
            }
        } elseif (function_exists('exec')) {
            exec('LC_ALL=C df -P 2>/dev/null', $mounts);
            foreach (array_slice($mounts, 1) as $mount) {
                if (preg_match('/\s+\d+%\s+(\/.*)$/', $mount, $matches)) {
                    yield $matches[1];
                }
            }
        }
    }
}
