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

namespace Xoops\Helpers\Tests;

use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Service\HtmlSanitizer;

final class StandaloneDefaultsTest extends TestCase
{
    public function testMissingRootIsDeprecatedOnceAndKeepsLegacyPaths(): void
    {
        $result = $this->withoutBootstrap(<<<'PHP'
            use Xoops\Helpers\Provider\DefaultPathLocator;

            $notices = [];
            set_error_handler(static function (int $level, string $message) use (&$notices): bool {
                $notices[] = [$level, $message];
                return true;
            });
            $base = (new DefaultPathLocator())->basePath();
            $module = (new DefaultPathLocator())->modulePath('news');
            echo json_encode([$base, $module, $notices]);
            PHP);

        self::assertSame('', $result[0]);
        self::assertSame('/modules/news', $result[1]);
        self::assertCount(1, $result[2]);
        self::assertSame(E_USER_DEPRECATED, $result[2][0][0]);
        self::assertStringContainsString('Path::use()', $result[2][0][1]);
    }

    public function testSanitizerUsesMemoryWithoutARoot(): void
    {
        if (!HtmlSanitizer::isAvailable()) {
            self::markTestSkipped('Requires HTMLPurifier.');
        }

        $result = $this->withoutBootstrap(<<<'PHP'
            use Xoops\Helpers\Provider\DefaultPathLocator;
            use Xoops\Helpers\Service\HtmlSanitizer;
            use Xoops\Helpers\Service\Path;

            // Confine any attempted writes by the old implementation to the test root.
            define('XOOPS_VAR_PATH', $argv[2]);
            $html = HtmlSanitizer::purify('<p>safe</p><script>bad()</script>');
            $default = HtmlSanitizer::purifier()->config->get('Cache.DefinitionImpl');

            Path::use(new class extends DefaultPathLocator {});
            HtmlSanitizer::flush();
            $inherited = HtmlSanitizer::purifier()->config->get('Cache.DefinitionImpl');
            echo json_encode([$html, $default, $inherited]);
            PHP);

        self::assertSame(['<p>safe</p>', null, null], $result);
        self::assertDirectoryDoesNotExist(XOOPS_ROOT_PATH . '/standalone');
    }

    public function testSanitizerUsesCustomStorageWithoutARoot(): void
    {
        if (!HtmlSanitizer::isAvailable()) {
            self::markTestSkipped('Requires HTMLPurifier.');
        }

        $result = $this->withoutBootstrap(<<<'PHP'
            use Xoops\Helpers\Provider\DefaultPathLocator;
            use Xoops\Helpers\Service\HtmlSanitizer;
            use Xoops\Helpers\Service\Path;

            Path::use(new class($argv[2] . '-custom') extends DefaultPathLocator {
                public function __construct(private string $dir) {}

                public function storagePath(string $path = ''): string
                {
                    return $this->dir . '/' . $path;
                }
            });
            $html = HtmlSanitizer::purify('<p>safe</p>');
            echo json_encode([$html, HtmlSanitizer::purifier()->config->get('Cache.SerializerPath')]);
            PHP);

        $dir = XOOPS_ROOT_PATH . '/standalone-custom/caches/htmlpurifier';
        self::assertSame(['<p>safe</p>', $dir], $result);
        self::assertDirectoryExists($dir);
    }

    private function withoutBootstrap(string $script): mixed
    {
        if (!function_exists('proc_open')) {
            self::markTestSkipped('Starting an isolated PHP interpreter requires proc_open().');
        }

        $process = proc_open(
            [PHP_BINARY, '-r', 'require $argv[1];' . $script, dirname(__DIR__) . '/vendor/autoload.php', XOOPS_ROOT_PATH . '/standalone'],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
        );
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        self::assertSame(0, proc_close($process), $output);

        return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    }
}
