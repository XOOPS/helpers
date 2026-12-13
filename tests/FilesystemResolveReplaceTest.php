<?php

declare(strict_types=1);

namespace Xoops\Helpers\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Utility\Filesystem;

/**
 * resolveFileWithin() / resolveDirWithin() answer the real path of an
 * existing entry below a root, else null, without a warning under a strict error handler;
 * replace() renames on one filesystem and refuses stream URLs and NUL bytes.
 *
 * @category  Test
 * @package   Helpers
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversClass(Filesystem::class)]
final class FilesystemResolveReplaceTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xoops_helpers_resolve_' . bin2hex(random_bytes(4));
        mkdir($this->root . '/lang/english', 0755, true);
        file_put_contents($this->root . '/lang/english/main.php', '<?php');
        file_put_contents($this->root . '/a.txt', 'a');
        file_put_contents($this->root . '/b.txt', 'b');
        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
    }

    protected function tearDown(): void
    {
        restore_error_handler();
        Filesystem::deleteDirectory($this->root);
    }

    #[Test]
    public function resolveFileWithinAnswersTheRealPathOfAFileBelowTheRoot(): void
    {
        $expected = realpath($this->root . '/lang/english/main.php');

        self::assertSame($expected, Filesystem::resolveFileWithin($this->root, 'lang/english/main.php'));
        self::assertSame($expected, Filesystem::resolveFileWithin($this->root, 'lang\\english\\main.php', ['PHP']));
        self::assertNull(Filesystem::resolveFileWithin($this->root, 'lang/english/main.php', ['txt']));
        self::assertNull(Filesystem::resolveFileWithin($this->root, 'lang/english'));
    }

    #[Test]
    public function resolveFileWithinRefusesWhatIsNotARelativePathBelowTheRoot(): void
    {
        foreach (['/a.txt', '\\a.txt', 'C:/a.txt', 'lang/../a.txt', '../a.txt', "a.txt\0", 'file://a.txt', 'missing/x.php', ''] as $relative) {
            self::assertNull(Filesystem::resolveFileWithin($this->root, $relative), $relative);
        }

        self::assertNull(Filesystem::resolveFileWithin($this->root . '/missing', 'a.txt'));
    }

    #[Test]
    public function resolveDirWithinAnswersTheRealPathOfADirectoryBelowTheRoot(): void
    {
        self::assertSame(realpath($this->root . '/lang/english'), Filesystem::resolveDirWithin($this->root, 'lang/english'));
        self::assertSame(realpath($this->root), Filesystem::resolveDirWithin($this->root, ''));
        self::assertNull(Filesystem::resolveDirWithin($this->root, 'a.txt'));
        self::assertNull(Filesystem::resolveDirWithin($this->root, '/lang'));
        self::assertNull(Filesystem::resolveDirWithin($this->root, 'lang/../lang'));
        self::assertNull(Filesystem::resolveDirWithin($this->root, 'missing'));
    }

    #[Test]
    public function replaceRenamesOnOneFilesystem(): void
    {
        self::assertTrue(Filesystem::replace($this->root . '/a.txt', $this->root . '/b.txt'));
        self::assertFileDoesNotExist($this->root . '/a.txt');
        self::assertSame('a', file_get_contents($this->root . '/b.txt'));
    }

    #[Test]
    public function replaceRefusesStreamUrlsNulBytesAndMissingEntries(): void
    {
        $a = $this->root . '/a.txt';
        $b = $this->root . '/b.txt';
        $url = 'file://' . str_replace('\\', '/', $a);

        self::assertFalse(Filesystem::replace($url, $b));
        self::assertFalse(Filesystem::replace($a, 'file://' . str_replace('\\', '/', $b)));
        self::assertFalse(Filesystem::replace($a . "\0", $b));
        self::assertFalse(Filesystem::replace($a, $this->root . '/lang'));
        self::assertFalse(Filesystem::replace($a, $this->root . '/missing/b.txt'));
        self::assertFalse(Filesystem::replace($this->root . '/missing.txt', $b));
        self::assertSame('a', file_get_contents($a));
        self::assertSame('b', file_get_contents($b));
    }
}
