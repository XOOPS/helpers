<?php

declare(strict_types=1);

namespace Xoops\Helpers\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Service\Path;
use Xoops\Helpers\Utility\Filesystem;

/**
 * resolveLocalizedFile() answers the real path, and refuses a language folder that
 * is a link leading outside the base folder.
 *
 * @category  Test
 * @package   Helpers
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversClass(Path::class)]
final class PathResolveLocalizedFileTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xoops_helpers_localized_' . bin2hex(random_bytes(4));
        mkdir($this->root . '/base/english/help', 0755, true);
        mkdir($this->root . '/outside', 0755, true);
        file_put_contents($this->root . '/base/english/help/main.html', 'en');
        file_put_contents($this->root . '/outside/main.php', 'secret');
        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
    }

    protected function tearDown(): void
    {
        restore_error_handler();
        $link = $this->root . DIRECTORY_SEPARATOR . 'base' . DIRECTORY_SEPARATOR . 'french';
        if (is_link($link) || is_dir($link)) {
            // A Windows junction goes with rmdir(), a symlink with unlink(); never recurse into it.
            DIRECTORY_SEPARATOR === '\\' ? rmdir($link) : unlink($link);
        }
        Filesystem::deleteDirectory($this->root);
    }

    #[Test]
    public function answersTheRealPathOfTheLanguageOrFallbackFile(): void
    {
        $expected = realpath($this->root . '/base/english/help/main.html');
        $base = $this->root . '/base/./';

        self::assertSame($expected, Path::resolveLocalizedFile($base, 'english', 'help/main.html'));
        self::assertSame($expected, Path::resolveLocalizedFile($base, 'nosuchlang', 'help\\main.html'));
        self::assertSame($expected, Path::resolveLocalizedFile($base, '../outside', 'help/main.html'), 'a bad language name is skipped');
        self::assertNull(Path::resolveLocalizedFile($base, 'english', 'help/missing.html'));
        self::assertNull(Path::resolveLocalizedFile($base, 'english', '../english/help/main.html'));
    }

    #[Test]
    public function refusesALanguageFolderThatLinksOutsideTheBaseFolder(): void
    {
        $target = $this->root . DIRECTORY_SEPARATOR . 'outside';
        $link = $this->root . DIRECTORY_SEPARATOR . 'base' . DIRECTORY_SEPARATOR . 'french';
        restore_error_handler();
        if (!@symlink($target, $link) && DIRECTORY_SEPARATOR === '\\') {
            // Windows symlinks need a privilege; a directory junction does not.
            exec('mklink /J ' . escapeshellarg($link) . ' ' . escapeshellarg($target) . ' 2>NUL', $out, $code);
        }
        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        if (realpath($link . DIRECTORY_SEPARATOR . 'main.php') === false) {
            self::markTestSkipped('This system cannot create a directory link.');
        }

        self::assertNull(Path::resolveLocalizedFile($this->root . '/base', 'french', 'main.php', 'french'));
        self::assertNull(Path::resolveLocalizedFile($this->root . '/base', 'french', 'main.php'), 'no english/main.php to fall back to');
    }
}
