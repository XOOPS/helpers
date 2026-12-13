<?php

declare(strict_types=1);

namespace Xoops\Helpers\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Utility\Filesystem;

/**
 * secureDir() refuses a directory with a NUL byte and takes no guard name or content
 * parameter (release signature), so a NUL in a guard name cannot occur. readJson() returns
 * objects only; copyDirectory() options. putAtomic() refuses a stream-wrapper path
 * (scheme://), which cannot be renamed into place atomically.
 *
 * @category  Test
 * @package   Helpers
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversClass(Filesystem::class)]
final class FilesystemGuardsTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        // Canonical: a linked temporary folder (macOS /var) would fail the link checks.
        $temp = realpath(sys_get_temp_dir());
        self::assertIsString($temp);
        $this->dir = $temp . '/helpers_guard_' . bin2hex(random_bytes(4));
    }

    /**
     * A directory link (a junction on Windows) at $link to $target, both below the test
     * folder; the test is skipped without one. cmd.exe reads "!" and "%" in an argument, so
     * mklink is given the names relative to the test folder, its working directory.
     */
    private function linkDirectory(string $target, string $link): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $relative = function (string $path): string {
                self::assertStringStartsWith($this->dir . '/', $path);

                return str_replace('/', '\\', substr($path, strlen($this->dir) + 1));
            };
            $process = function_exists('proc_open')
                ? @proc_open('cmd.exe /d /c mklink /J ' . $relative($link) . ' ' . $relative($target),
                    [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes, $this->dir, null, ['bypass_shell' => true])
                : false;
            if ($process === false || proc_close($process) !== 0) {
                self::markTestSkipped('Cannot create a directory junction.');
            }
        } elseif (!function_exists('symlink') || !@symlink($target, $link)) {
            self::markTestSkipped('Cannot create a directory symlink.');
        }
    }

    #[Test]
    public function putAtomicAndPutJsonTakeAnOrdinaryDotDot(): void
    {
        mkdir($this->dir . '/sub', 0777, true);
        try {
            self::assertTrue(Filesystem::putJson($this->dir . '/sub/../data.json', ['a' => 1]));
            self::assertSame(['a' => 1], Filesystem::readJson($this->dir . '/data.json'));
            self::assertTrue(Filesystem::putAtomic($this->dir . '/sub/../a.txt', 'x'));
            self::assertSame('x', file_get_contents($this->dir . '/a.txt'));
            self::assertFalse(Filesystem::putAtomic($this->dir . '/sub/..', 'x'), 'a ".." names no file');
            self::assertFalse(Filesystem::putAtomic($this->dir . '/sub/', 'x'), 'a trailing separator names no file');
        } finally {
            Filesystem::deleteDirectory($this->dir);
        }
    }

    #[Test]
    public function aDotDotLeadsNeitherWriteNorStrictCopyThroughAnUncheckedLink(): void
    {
        mkdir($this->dir . '/source', 0777, true);
        mkdir($this->dir . '/target');
        file_put_contents($this->dir . '/source/a.txt', 'a');
        $link = $this->dir . '/alias';
        $strict = ['links' => 'fail'];
        try {
            $this->linkDirectory($this->dir . '/target', $link);
            // The folder before a ".." need not exist, and the link after it is still seen.
            self::assertFalse(Filesystem::putAtomic($this->dir . '/missing/../alias/x.txt', 'x'));
            self::assertFalse(Filesystem::copyDirectory($this->dir . '/source', $this->dir . '/missing/../alias/copy', $strict));
            self::assertFalse(Filesystem::copyDirectory($this->dir . '/missing/../alias', $this->dir . '/copy', $strict));
            self::assertSame(['.', '..'], scandir($this->dir . '/target'));
            // A ".." back to a checked folder is followed, for a move too, as in 1.1.4.
            self::assertTrue(Filesystem::copyDirectory($this->dir . '/source', $this->dir . '/missing/../copy', $strict));
            self::assertTrue(Filesystem::moveDirectory($this->dir . '/copy', $this->dir . '/source/../moved'));
            self::assertSame('a', file_get_contents($this->dir . '/moved/a.txt'));
        } finally {
            if (is_link($link) || is_dir($link)) {
                DIRECTORY_SEPARATOR === '\\' ? rmdir($link) : unlink($link);
            }
            Filesystem::deleteDirectory($this->dir);
        }
    }

    #[Test]
    public function aFileOnTheWayIsNoFolderEvenBeforeADotDot(): void
    {
        mkdir($this->dir . '/src', 0777, true);
        file_put_contents($this->dir . '/a.txt', 'a');
        try {
            self::assertFalse(Filesystem::putAtomic($this->dir . '/a.txt/../b.txt', 'x'));
            self::assertFalse(Filesystem::putJson($this->dir . '/a.txt/../c.json', []));
            self::assertFalse(Filesystem::copyDirectory($this->dir . '/src', $this->dir . '/a.txt/../copy', ['links' => 'fail']));
            self::assertSame(['.', '..', 'a.txt', 'src'], scandir($this->dir));
        } finally {
            Filesystem::deleteDirectory($this->dir);
        }
    }

    #[Test]
    public function aWindowsShareThatCannotBeFoundIsNoLocalFolder(): void
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            self::markTestSkipped('Shares are Windows paths.');
        }
        mkdir($this->dir . '/src', 0777, true);
        $cwd = getcwd();
        // Where a share root lost to dirname() would land: the working directory's drive.
        chdir($this->dir);
        $local = realpath('\\') . 'nosuchserver.invalid';
        $share = '\\\\nosuchserver.invalid\\share';
        $existed = file_exists($local);
        try {
            if ($existed) {
                self::markTestSkipped($local . ' exists already.');
            }
            self::assertFalse(Filesystem::putAtomic($share . '\\x.txt', 'x'));
            self::assertFalse(Filesystem::copyDirectory($this->dir . '/src', $share . '\\copy', ['links' => 'fail']));
            self::assertFalse(Filesystem::putAtomic(substr($this->dir, 0, 2), 'x'), 'a drive names no file');
            self::assertDirectoryDoesNotExist($local);
        } finally {
            if (!$existed) {
                Filesystem::deleteDirectory($local);
            }
            chdir($cwd);
            Filesystem::deleteDirectory($this->dir);
        }
    }

    #[Test]
    public function aDotDotStopsAtTheRootOfAWindowsShare(): void
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            self::markTestSkipped('Shares are Windows paths.');
        }
        mkdir($this->dir, 0777, true);
        // The drive's administrative share, \\localhost\C$, where the account may read it.
        $share = '\\\\localhost\\' . $this->dir[0] . '$';
        try {
            if (!is_dir($share . substr($this->dir, 2))) {
                self::markTestSkipped('The drive\'s administrative share cannot be read.');
            }
            // More ".." than folders: the walk stops at the share's root, as Windows does.
            $up = str_repeat('\\..', substr_count($this->dir, '\\') + 3);
            self::assertTrue(Filesystem::putAtomic($share . $up . substr($this->dir, 2) . '\\y.txt', 'y'));
            self::assertSame('y', file_get_contents($this->dir . '/y.txt'));
        } finally {
            Filesystem::deleteDirectory($this->dir);
        }
    }

    #[Test]
    public function aWarningFromTheCallersStreamReachesTheCallersHandler(): void
    {
        mkdir($this->dir, 0777, true);
        $wrapper = new class () {
            /** @var resource|null */
            public $context;
            private bool $read = false;

            public function stream_open(string $path, string $mode, int $options, ?string &$opened): bool
            {
                return true;
            }

            public function stream_read(int $count): string
            {
                $this->read = true;
                trigger_error('read failed', E_USER_WARNING);

                return '';
            }

            public function stream_eof(): bool
            {
                return $this->read;
            }

            /** @return array<string, int> */
            public function stream_stat(): array
            {
                return [];
            }
        };
        stream_wrapper_register('helpers-failing', $wrapper::class);
        $stream = fopen('helpers-failing://x', 'rb');
        self::assertIsResource($stream);
        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            Filesystem::putAtomic($this->dir . '/a.txt', $stream);
            self::fail('The warning was swallowed.');
        } catch (\ErrorException $e) {
            self::assertSame('read failed', $e->getMessage());
        } finally {
            restore_error_handler();
            stream_wrapper_unregister('helpers-failing');
        }
        try {
            self::assertSame(['.', '..'], scandir($this->dir), 'nothing published, no staging file left');
        } finally {
            Filesystem::deleteDirectory($this->dir);
        }
    }

    #[Test]
    public function putAtomicPublishesWhereThePathPointedWhenTheCallBegan(): void
    {
        mkdir($this->dir . '/a', 0777, true);
        mkdir($this->dir . '/b');
        // A stream whose read changes the working directory.
        $wrapper = new class () {
            /** @var resource|null */
            public $context;
            public static string $to = '';
            private bool $read = false;

            public function stream_open(string $path, string $mode, int $options, ?string &$opened): bool
            {
                return true;
            }

            public function stream_read(int $count): string
            {
                $this->read = true;
                chdir(self::$to);

                return 'payload';
            }

            public function stream_eof(): bool
            {
                return $this->read;
            }

            /** @return array<string, int> */
            public function stream_stat(): array
            {
                return [];
            }
        };
        $wrapper::$to = $this->dir . '/b';
        $cwd = (string) getcwd();
        stream_wrapper_register('helpers-chdir', $wrapper::class);
        chdir($this->dir . '/a');
        try {
            $in = fopen('helpers-chdir://payload', 'rb');
            self::assertIsResource($in);
            self::assertTrue(Filesystem::putAtomic('out.txt', $in));
            fclose($in);
            self::assertSame('payload', file_get_contents($this->dir . '/a/out.txt'));
            self::assertFileDoesNotExist($this->dir . '/b/out.txt');
        } finally {
            chdir($cwd);
            stream_wrapper_unregister('helpers-chdir');
            Filesystem::deleteDirectory($this->dir);
        }
    }

    #[Test]
    public function aDirModeWithoutOwnerWriteIsSetOnceTheDirectoryIsFilled(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Windows mkdir() ignores the mode.');
        }
        mkdir($this->dir . '/src/nested', 0777, true);
        file_put_contents($this->dir . '/src/a.txt', 'a');
        file_put_contents($this->dir . '/src/nested/b.txt', 'b');
        $whileFilled = [];
        $copied = Filesystem::copyDirectory($this->dir . '/src', $this->dir . '/out/copy', [
            'dirMode' => 0555,
            'onFile' => static function (string $file) use (&$whileFilled): void {
                clearstatcache();
                $whileFilled[] = fileperms(dirname($file)) & 0700;
            },
        ]);
        clearstatcache();
        $modes = array_map(
            fn (string $dir): int => fileperms($this->dir . $dir) & 0777,
            ['/out', '/out/copy', '/out/copy/nested'],
        );
        try {
            self::assertTrue($copied);
            self::assertSame([0700, 0700], $whileFilled, 'the owner can write while the copy runs');
            self::assertSame(array_fill(0, 3, 0555 & ~umask()), $modes, 'the mode mkdir() would have made');
            self::assertSame('b', file_get_contents($this->dir . '/out/copy/nested/b.txt'));
            self::assertTrue(Filesystem::copyDirectory($this->dir . '/src', $this->dir . '/plain'));
            clearstatcache();
            self::assertSame(0775 & ~umask(), fileperms($this->dir . '/plain/nested') & 0777, 'the default is unchanged');
        } finally {
            foreach (['/out', '/out/copy', '/out/copy/nested'] as $dir) {
                @chmod($this->dir . $dir, 0755);
            }
            Filesystem::deleteDirectory($this->dir);
        }
    }

    #[Test]
    public function aUmaskWithoutOwnerWriteStillCopiesIntoNewFolders(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Windows mkdir() ignores the mode.');
        }
        mkdir($this->dir . '/src/nested', 0777, true);
        file_put_contents($this->dir . '/src/nested/b.txt', 'b');
        $made = ['/new', '/new/deep', '/new/deep/copy', '/new/deep/copy/nested'];
        // Every folder mkdir() makes, missing ancestors too, would come without owner write.
        $umask = umask(0222);
        try {
            $copied = Filesystem::copyDirectory($this->dir . '/src', $this->dir . '/new/deep/copy');
            clearstatcache();
            $modes = array_map(fn (string $dir): int => @fileperms($this->dir . $dir) & 0777, $made);
        } finally {
            umask($umask);
        }
        try {
            self::assertTrue($copied);
            self::assertSame([0555, 0555, 0555, 0555], $modes, 'the modes mkdir() would have made');
            self::assertSame('b', file_get_contents($this->dir . '/new/deep/copy/nested/b.txt'));
        } finally {
            foreach ($made as $dir) {
                @chmod($this->dir . $dir, 0755);
            }
            Filesystem::deleteDirectory($this->dir);
        }
    }

    #[Test]
    public function aDirModeHoldsUnderTheUmaskTheCopyBeganWith(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Windows mkdir() ignores the mode.');
        }
        mkdir($this->dir . '/src/nested', 0777, true);
        // a.txt comes before "nested": the umask changes before that folder is made.
        file_put_contents($this->dir . '/src/a.txt', 'a');
        file_put_contents($this->dir . '/src/nested/b.txt', 'b');
        // No owner write in the umask: mkdir() alone would close each folder at once.
        $umask = umask(0277);
        try {
            $copied = Filesystem::copyDirectory($this->dir . '/src', $this->dir . '/copy', [
                'dirMode' => 0555,
                // Called before any folder is made, as onFile is before "nested".
                'skip' => static function (): bool {
                    umask(0);

                    return false;
                },
                'onFile' => static function (): void {
                    umask(0);
                },
            ]);
            clearstatcache();
            $modes = [fileperms($this->dir . '/copy') & 0777, fileperms($this->dir . '/copy/nested') & 0777];
        } finally {
            umask($umask);
        }
        try {
            self::assertTrue($copied);
            self::assertSame([0500, 0500], $modes, 'under the umask read before the first folder');
            self::assertSame('b', file_get_contents($this->dir . '/copy/nested/b.txt'));
        } finally {
            foreach (['/copy', '/copy/nested'] as $dir) {
                @chmod($this->dir . $dir, 0755);
            }
            Filesystem::deleteDirectory($this->dir);
        }
    }

    #[Test]
    public function aCallbackThatTightensTheUmaskStillHasItsFoldersOpened(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Windows mkdir() ignores the mode.');
        }
        mkdir($this->dir . '/src/nested', 0777, true);
        file_put_contents($this->dir . '/src/a.txt', 'a');
        file_put_contents($this->dir . '/src/nested/b.txt', 'b');
        $umask = umask(0022);
        try {
            $copied = Filesystem::copyDirectory($this->dir . '/src', $this->dir . '/copy', [
                // Called before any folder is made: mkdir() alone would make each one without
                // owner write.
                'skip' => static function (): bool {
                    umask(0200);

                    return false;
                },
            ]);
            clearstatcache();
            $modes = [@fileperms($this->dir . '/copy') & 0777, @fileperms($this->dir . '/copy/nested') & 0777];
        } finally {
            umask($umask);
        }
        try {
            self::assertTrue($copied);
            self::assertSame([0555, 0555], $modes, 'the default 0775 less both umasks');
            self::assertSame('b', file_get_contents($this->dir . '/copy/nested/b.txt'));
        } finally {
            foreach (['/copy', '/copy/nested'] as $dir) {
                @chmod($this->dir . $dir, 0755);
            }
            Filesystem::deleteDirectory($this->dir);
        }
    }

    #[Test]
    public function aCallbackThatLoosensTheUmaskWidensNoFolder(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Windows mkdir() ignores the mode.');
        }
        mkdir($this->dir . '/src/nested', 0777, true);
        file_put_contents($this->dir . '/src/nested/b.txt', 'b');
        $umask = umask(0077);
        try {
            // The default dirMode leaves the owner every right: no folder is opened.
            $copied = Filesystem::copyDirectory($this->dir . '/src', $this->dir . '/copy', [
                'skip' => static function (): bool {
                    umask(0);

                    return false;
                },
            ]);
            clearstatcache();
            $modes = [@fileperms($this->dir . '/copy') & 0777, @fileperms($this->dir . '/copy/nested') & 0777];
        } finally {
            umask($umask);
        }
        try {
            self::assertTrue($copied);
            self::assertSame([0700, 0700], $modes, 'the default 0775 less the umask the copy began with');
            self::assertSame('b', file_get_contents($this->dir . '/copy/nested/b.txt'));
        } finally {
            Filesystem::deleteDirectory($this->dir);
        }
    }

    #[Test]
    public function withUmaskDisabledNoFolderIsMadeWiderThanTheUmask(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Windows mkdir() ignores the mode.');
        }
        if (!function_exists('proc_open')) {
            self::markTestSkipped('Starting an isolated PHP interpreter requires proc_open().');
        }
        mkdir($this->dir . '/src', 0777, true);
        file_put_contents($this->dir . '/src/a.txt', 'a');
        $source = (string) (new \ReflectionClass(Filesystem::class))->getFileName();
        $program = <<<'PHP'
            require $argv[1];
            var_export(\Xoops\Helpers\Utility\Filesystem::copyDirectory($argv[2] . '/src', $argv[2] . '/copy', ['dirMode' => 0555]));
            PHP;
        // The interpreter inherits this umask but cannot read it.
        $umask = umask(0077);
        try {
            $process = @proc_open([PHP_BINARY, '-n', '-d', 'disable_functions=umask', '-r', $program, $source, $this->dir],
                [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
        } finally {
            umask($umask);
        }
        if ($process === false) {
            self::markTestSkipped('Cannot start an isolated PHP interpreter.');
        }
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        try {
            self::assertSame(0, proc_close($process), $output);
            // A copy into a folder without owner write fails, unless run as root: a result.
            self::assertContains($output, ['true', 'false'], $output);
            clearstatcache();
            self::assertSame(0500, fileperms($this->dir . '/copy') & 0777, 'not 0555: the umask still applies');
        } finally {
            @chmod($this->dir . '/copy', 0755);
            Filesystem::deleteDirectory($this->dir);
        }
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\TestWith([['links' => null]])]
    #[\PHPUnit\Framework\Attributes\TestWith([['dirMode' => null]])]
    public function copyDirectoryRefusesANullLinksOrDirMode(array $options): void
    {
        mkdir($this->dir);
        $this->expectException(\InvalidArgumentException::class);
        Filesystem::copyDirectory($this->dir, $this->dir . '_x', $options);
    }

    #[Test]
    public function aNullFileModeStillMeansAsCopied(): void
    {
        mkdir($this->dir . '/src', 0777, true);
        file_put_contents($this->dir . '/src/a.txt', 'a');
        try {
            self::assertTrue(Filesystem::copyDirectory($this->dir . '/src', $this->dir . '/out', ['fileMode' => null]));
            self::assertSame('a', file_get_contents($this->dir . '/out/a.txt'));
        } finally {
            Filesystem::deleteDirectory($this->dir);
        }
    }

    protected function tearDown(): void
    {
        if (is_dir($this->dir)) {
            foreach (scandir($this->dir) ?: [] as $entry) {
                if ('.' !== $entry && '..' !== $entry) {
                    @unlink($this->dir . '/' . $entry);
                }
            }
            @rmdir($this->dir);
        }
    }

    #[Test]
    public function secureDirWritesTheGuardAsBefore(): void
    {
        self::assertTrue(Filesystem::secureDir($this->dir));
        self::assertSame('<script>history.go(-1);</script>', file_get_contents($this->dir . '/index.html'));
        self::assertSame(['.', '..', 'index.html'], scandir($this->dir), 'no temporary file is left behind');
    }

    #[Test]
    public function secureDirKeepsAnExistingGuard(): void
    {
        mkdir($this->dir);
        file_put_contents($this->dir . '/index.html', 'site guard');
        self::assertTrue(Filesystem::secureDir($this->dir));
        self::assertSame('site guard', file_get_contents($this->dir . '/index.html'));
    }

    #[Test]
    public function secureDirFailsWhenSomethingElseHoldsTheGuardName(): void
    {
        mkdir($this->dir . '/index.html', 0777, true);
        self::assertFalse(Filesystem::secureDir($this->dir));
        rmdir($this->dir . '/index.html');
    }

    #[Test]
    public function secureDirRefusesADirectoryWithANul(): void
    {
        self::assertFalse(Filesystem::secureDir($this->dir . "\0x"));
    }

    #[Test]
    public function readJsonReturnsObjectsOnly(): void
    {
        mkdir($this->dir);
        $cases = ['{}' => [], '{"0":"a"}' => [0 => 'a'], '{"k":1}' => ['k' => 1], '[1,2]' => null, '"x"' => null, '{bad' => null];
        foreach ($cases as $json => $expected) {
            file_put_contents($this->dir . '/a.json', (string) $json);
            self::assertSame($expected, Filesystem::readJson($this->dir . '/a.json'), (string) $json);
        }
        self::assertNull(Filesystem::readJson($this->dir . '/missing.json'));
    }

    #[Test]
    public function copyDirectoryTakesSkipAndOnFile(): void
    {
        mkdir($this->dir . '/src', 0777, true);
        file_put_contents($this->dir . '/src/keep.txt', 'k');
        file_put_contents($this->dir . '/src/skip.txt', 's');
        $written = [];
        self::assertTrue(Filesystem::copyDirectory($this->dir . '/src', $this->dir . '/dst', [
            'skip' => static fn (string $relative, bool $isDir): bool => $relative === 'skip.txt',
            'onFile' => static function (string $file) use (&$written): void {
                $written[] = basename($file);
            },
        ]));
        self::assertSame(['keep.txt'], $written);
        self::assertFileDoesNotExist($this->dir . '/dst/skip.txt');
        foreach (['src', 'dst'] as $sub) {
            array_map('unlink', glob($this->dir . '/' . $sub . '/*') ?: []);
            rmdir($this->dir . '/' . $sub);
        }
    }

    #[Test]
    public function copyDirectoryRejectsUnknownKeysAndWrongTypes(): void
    {
        foreach ([['strict' => true], ['skip' => ['a.txt']], ['onFile' => 'no such function'], ['dirMode' => '0775']] as $options) {
            try {
                Filesystem::copyDirectory($this->dir, $this->dir . '_x', $options);
                self::fail('no exception for ' . json_encode($options));
            } catch (\InvalidArgumentException) {
                self::assertDirectoryDoesNotExist($this->dir . '_x');
            }
        }
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\TestWith(['copy', false])]
    #[\PHPUnit\Framework\Attributes\TestWith(['copy', true])]
    #[\PHPUnit\Framework\Attributes\TestWith(['move', false])]
    #[\PHPUnit\Framework\Attributes\TestWith(['ancestor', false])]
    #[\PHPUnit\Framework\Attributes\TestWith(['destination', false])]
    public function strictDirectoryOperationChecksSelectedEntries(string $operation, bool $skipNested): void
    {
        $source = $this->dir . '/source';
        $target = $this->dir . '/target';
        $destination = $this->dir . '/destination';
        mkdir($source . '/nested', 0777, true);
        mkdir($target . '/child', 0777, true);
        file_put_contents($source . '/a.txt', 'first');
        $link = $source . '/nested/alias';
        try {
            $this->linkDirectory($target, $link);
            self::assertSame(realpath($target . '/child'), realpath($link . '/child'));
            $options = ['links' => 'fail'];
            if ($skipNested) {
                $options['skip'] = static fn (string $path): bool => $path === 'nested';
            }
            mkdir($this->dir . '/plain');
            $result = match ($operation) {
                'destination' => Filesystem::copyDirectory($this->dir . '/plain', $link . '/child/copied', $options),
                'move' => Filesystem::moveDirectory($source, $destination, $options),
                'ancestor' => Filesystem::copyDirectory($link . '/child', $destination, $options),
                default => Filesystem::copyDirectory($source, $destination, $options),
            };
            self::assertSame($skipNested, $result);
            if ($skipNested) {
                self::assertSame('first', file_get_contents($destination . '/a.txt'));
                self::assertDirectoryDoesNotExist($destination . '/nested');
            } else {
                self::assertDirectoryDoesNotExist($destination);
                self::assertDirectoryDoesNotExist($target . '/child/copied');
            }
            self::assertSame('first', file_get_contents($source . '/a.txt'));
        } finally {
            if (is_dir($link) || is_link($link)) {
                DIRECTORY_SEPARATOR === '\\' ? rmdir($link) : unlink($link);
            }
            Filesystem::deleteDirectory($this->dir);
        }
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\TestWith([['unknown' => true]])]
    #[\PHPUnit\Framework\Attributes\TestWith([['fileMode' => '0644']])]
    public function moveValidatesOptionsBeforeCheckingTheSource(array $options): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Filesystem::moveDirectory($this->dir, $this->dir . '/out', $options);
    }

    #[Test]
    public function putAtomicWritesALocalFileAsBefore(): void
    {
        mkdir($this->dir);
        self::assertTrue(Filesystem::putAtomic($this->dir . '/a.txt', 'abc'));
        self::assertSame('abc', file_get_contents($this->dir . '/a.txt'));
        self::assertTrue(Filesystem::putAtomic($this->dir . '/a.txt', 'xyz'));
        self::assertSame('xyz', file_get_contents($this->dir . '/a.txt'));
    }

    #[Test]
    public function newPathsAreWrittenUnderAHandlerThatIgnoresTheSilenceOperator(): void
    {
        mkdir($this->dir);
        mkdir($this->dir . '/src');
        file_put_contents($this->dir . '/src/a.txt', 'a');
        // Like a framework's strict handler: it does not check error_reporting(), so "@" does not silence it.
        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            self::assertTrue(Filesystem::putAtomic($this->dir . '/new.txt', 'x'));
            self::assertTrue(Filesystem::putJson($this->dir . '/new.json', ['a' => 1]));
            self::assertTrue(Filesystem::secureDir($this->dir . '/guarded'));
            self::assertTrue(Filesystem::copyDirectory($this->dir . '/src', $this->dir . '/out', ['links' => 'fail']));
        } finally {
            restore_error_handler();
            Filesystem::deleteDirectory($this->dir);
        }
        self::assertDirectoryDoesNotExist($this->dir);
    }

    #[Test]
    public function parentFolderChecksPassNoWarningToTheHandlerUnderOpenBasedir(): void
    {
        if (!function_exists('proc_open')) {
            self::markTestSkipped('Starting an isolated PHP interpreter requires proc_open().');
        }
        mkdir($this->dir);
        $base = (string) realpath($this->dir);
        $source = (string) (new \ReflectionClass(Filesystem::class))->getFileName();
        // The handler records instead of throwing, so every warning of every call is seen.
        $program = <<<'PHP'
            require $argv[1];
            $fs = \Xoops\Helpers\Utility\Filesystem::class;
            $dir = $argv[2];
            $warnings = [];
            set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
                $warnings[] = $message;
                return true;
            });
            mkdir($dir . '/src');
            file_put_contents($dir . '/src/a.txt', 'a');
            $results = [
                $fs::putAtomic($dir . '/new.txt', 'x'),
                $fs::putJson($dir . '/new.json', ['a' => 1]),
                $fs::secureDir($dir . '/guarded'),
                $fs::copyDirectory($dir . '/src', $dir . '/copy'),
                $fs::copyDirectory($dir . '/src', $dir . '/strict', ['links' => 'fail']),
                $fs::moveDirectory($dir . '/copy', $dir . '/moved'),
                $fs::directorySize($dir . '/src'),
                $fs::delete($dir . '/new.txt'),
                // From a working directory outside the limit, back into it.
                $fs::putAtomic('../' . basename(getcwd()) . '/' . basename($dir) . '/rel.txt', 'r'),
                // A destination in that working directory, outside the limit: a refusal.
                $fs::copyDirectory($dir . '/src', 'outside', ['links' => 'fail']),
                $fs::copyDirectory($dir . '/src', 'outside'),
                // A root outside the limit cannot be resolved: a refusal, not a warning.
                $fs::isWithin($dir . '/src', dirname($dir)),
                $fs::resolveFileWithin(dirname($dir), 'x'),
                $fs::resolveDirWithin(dirname($dir), 'x'),
            ];
            // The base itself, whose parent lies outside the limit: directorySize() measures it
            // by its canonical path, delete() refuses a directory, and deleteDirectory()
            // refuses a folder whose link check cannot run.
            $results[] = $fs::directorySize($dir);
            $results[] = $fs::delete($dir);
            $results[] = $fs::deleteDirectory($dir);
            echo json_encode([$results, $warnings]);
            PHP;
        // Quoted: the -d parser reads ";" (the Windows list separator) as a comment.
        $limit = 'open_basedir="' . $base . PATH_SEPARATOR . dirname($source) . '"';
        $process = @proc_open([PHP_BINARY, '-n', '-d', $limit, '-r', $program, $source, $base],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, dirname($base));
        if ($process === false) {
            self::markTestSkipped('Cannot start an isolated PHP interpreter.');
        }
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        try {
            self::assertSame(0, proc_close($process), $output);
            $size = Filesystem::directorySize($this->dir);
            self::assertIsInt($size);
            self::assertSame([[true, true, true, true, true, true, 1, true, true, false, false, false, null, null, $size, false, false], []], json_decode($output, true), $output);
            self::assertSame('r', file_get_contents($this->dir . '/rel.txt'));
            self::assertDirectoryExists($this->dir);
        } finally {
            Filesystem::deleteDirectory($this->dir);
        }
    }

    #[Test]
    public function isWithinRefusesAPathBelowAnExistingFile(): void
    {
        mkdir($this->dir);
        file_put_contents($this->dir . '/item', 'x');
        try {
            self::assertTrue(Filesystem::isWithin($this->dir . '/item', $this->dir));
            self::assertTrue(Filesystem::isWithin($this->dir . '/missing/child', $this->dir));
            self::assertFalse(Filesystem::isWithin($this->dir . '/item/child', $this->dir));
            self::assertFalse(Filesystem::isWithin($this->dir . '/item/child/deeper', $this->dir));
        } finally {
            Filesystem::deleteDirectory($this->dir);
        }
    }

    /**
     * In a case-sensitive Windows folder "box" and "BOX" are two folders: a junction in the
     * root that leads to the other one leads outside, and so does a path through it.
     */
    #[Test]
    public function isWithinTellsCaseVariantFoldersApartInACaseSensitiveWindowsFolder(): void
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            self::markTestSkipped('Case-sensitive folders are a Windows setting here.');
        }
        if (!function_exists('proc_open')) {
            self::markTestSkipped('Setting a folder case-sensitive requires proc_open().');
        }
        $app = $this->dir . '/app';
        mkdir($app, 0777, true);
        try {
            $process = @proc_open(['fsutil', 'file', 'setCaseSensitiveInfo', str_replace('/', '\\', $app), 'enable'],
                [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes);
            if ($process === false || proc_close($process) !== 0 || !@mkdir($app . '/box') || !@mkdir($app . '/BOX')) {
                self::markTestSkipped('Cannot make a case-sensitive folder.');
            }
            file_put_contents($app . '/BOX/secret.txt', 'secret');
            $this->linkDirectory($app . '/BOX', $app . '/box/link');
            self::assertSame('secret', file_get_contents($app . '/box/link/secret.txt'));
            self::assertFalse(Filesystem::isWithin($app . '/box/link/secret.txt', $app . '/box'));
            self::assertNull(Filesystem::resolveFileWithin($app . '/box', 'link/secret.txt'));
            self::assertFalse(Filesystem::isWithin($app . '/BOX/new.txt', $app . '/box'));
            self::assertTrue(Filesystem::isWithin($app . '/box/new.txt', $app . '/box'));
        } finally {
            Filesystem::deleteDirectory($this->dir);
        }
    }

    #[Test]
    public function putAtomicRefusesAStreamWrapper(): void
    {
        foreach (['php://memory', 'php://temp/x', 'file://' . sys_get_temp_dir() . '/x.txt', 'ftp://example.org/x', 'phar://x.phar/y'] as $path) {
            self::assertFalse(Filesystem::putAtomic($path, 'data'), $path);
        }
    }

    #[Test]
    public function putAtomicStillRefusesEmptyNulAndMissingFolders(): void
    {
        self::assertFalse(Filesystem::putAtomic('', 'x'));
        self::assertFalse(Filesystem::putAtomic(sys_get_temp_dir() . "/a\0b", 'x'));
        self::assertFalse(Filesystem::putAtomic($this->dir . '/missing/a.txt', 'x'));
    }
}
