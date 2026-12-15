<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Tests;

use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Service\HtmlSanitizer;

final class IsolatedDefaultsTest extends TestCase
{
    public function testEnvironmentOverrideAndLateHostConfiguration(): void
    {
        $result = $this->withoutBootstrap(<<<'PHP'
            use Xoops\Helpers\Utility\Environment;

            putenv('APP_ENV=staging');
            $app = Environment::current();
            define('XOOPS_ENVIRONMENT', 'development');
            Environment::set('testing');
            $override = Environment::current();
            Environment::reset();
            echo json_encode([$app, $override, Environment::current()]);
            PHP);

        self::assertSame(['staging', 'testing', 'development'], $result);
    }

    public function testSiteUrlRespectsTheConfiguredSubdirectory(): void
    {
        $result = $this->withoutBootstrap(<<<'PHP'
            use Xoops\Helpers\Service\Url;

            define('XOOPS_URL', 'https://example.test/Site/');
            echo json_encode([
                Url::onSiteTarget('https://example.test/Site/news'),
                Url::onSiteTarget('https://example.test/news'),
            ]);
            PHP);

        self::assertSame(['https://example.test/Site/news', 'index.php'], $result);
    }

    public function testStorageAndUploadsRemainIndependentOfTheRoot(): void
    {
        $result = $this->withoutBootstrap(<<<'PHP'
            use Xoops\Helpers\Service\Path;

            define('XOOPS_VAR_PATH', '/data');
            define('XOOPS_UPLOAD_PATH', '/media');
            $paths = [Path::storage('cache'), Path::moduleUpload('news', 'images')];
            try {
                Path::module('news');
            } catch (\LogicException $e) {
                $paths[] = $e->getMessage();
            }
            echo json_encode($paths);
            PHP);

        self::assertSame('/data/cache', $result[0]);
        self::assertSame('/media/news/images', $result[1]);
        self::assertCount(3, $result);
        self::assertStringContainsString('Path::use()', $result[2]);
    }

    public function testEmptyRootCannotSupplyADefaultStoragePath(): void
    {
        $result = $this->withoutBootstrap(<<<'PHP'
            use Xoops\Helpers\Service\Path;

            define('XOOPS_ROOT_PATH', '');
            try {
                Path::storage('cache');
                echo json_encode(null);
            } catch (\LogicException $e) {
                echo json_encode([$e::class, $e->getMessage()]);
            }
            PHP);

        self::assertIsArray($result);
        self::assertSame(\LogicException::class, $result[0]);
        self::assertStringContainsString('XOOPS_ROOT_PATH', $result[1]);
    }

    public function testSanitizerPicksUpHostStorageAfterLateBootstrap(): void
    {
        if (!HtmlSanitizer::isAvailable()) {
            self::markTestSkipped('Requires HTMLPurifier.');
        }

        $result = $this->withoutBootstrap(<<<'PHP'
            use Xoops\Helpers\Service\HtmlSanitizer;
            use Xoops\Helpers\Service\Path;

            $before = HtmlSanitizer::purifier();
            define('XOOPS_ROOT_PATH', $argv[2] . '-root');
            $after = HtmlSanitizer::purifier();
            echo json_encode([
                $before->config->get('Cache.DefinitionImpl'),
                $before !== $after,
                Path::storage('caches/htmlpurifier'),
                $after->config->get('Cache.SerializerPath'),
                $after === HtmlSanitizer::purifier(),
            ]);
            PHP);

        $dir = str_replace('\\', '/', XOOPS_ROOT_PATH) . '/standalone-root/xoops_data/caches/htmlpurifier';
        self::assertSame([null, true, $dir, $dir, true], $result);
        self::assertFileExists($dir . '/index.html');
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

            // Storage alone must not opt the sanitizer into disk caching.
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

    public function testSanitizerUsesExplicitCustomStorageWithoutARoot(): void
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
            $implicit = HtmlSanitizer::purifier()->config->get('Cache.DefinitionImpl');
            $directory = Path::storage('caches/htmlpurifier');
            $createdImplicitly = is_dir($directory);
            HtmlSanitizer::useCacheDirectory($directory);
            $html = HtmlSanitizer::purify('<p>safe</p>');
            $path = HtmlSanitizer::purifier()->config->get('Cache.SerializerPath');
            HtmlSanitizer::useCacheDirectory(null);
            echo json_encode([$implicit, $createdImplicitly, $html, $path, HtmlSanitizer::purifier()->config->get('Cache.DefinitionImpl')]);
            PHP);

        $dir = XOOPS_ROOT_PATH . '/standalone-custom/caches/htmlpurifier';
        self::assertSame([null, false, '<p>safe</p>', $dir, null], $result);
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
