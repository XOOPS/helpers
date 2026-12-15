<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Tests\Standalone;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Xoops\Helpers\Provider\DefaultPathLocator;
use Xoops\Helpers\Service\HtmlSanitizer;
use Xoops\Helpers\Service\Url;
use Xoops\Helpers\Support\HostDefaults;
use Xoops\Helpers\Tests\Architecture\HostLayer;
use Xoops\Helpers\Utility\Environment;
use Xoops\Helpers\Utility\LocalizedFile;
use Xoops\Helpers\Utility\Redirect;

final class ToolkitTest extends TestCase
{
    protected function tearDown(): void
    {
        self::assertSame([], preg_grep('/^XOOPS_/', array_keys(get_defined_constants())));
    }

    public function testToolkitAutoloadsWithoutHostOrOutput(): void
    {
        self::assertFalse(class_exists('XoopsObject', false));
        $root = dirname(__DIR__, 2);
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src'));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if (in_array($path, ['src/functions.php', 'src/functions-namespaced.php'], true) || HostLayer::contains($path)) {
                continue;
            }
            $class = 'Xoops\\Helpers\\' . str_replace('/', '\\', substr($path, 4, -4));
            self::assertTrue(class_exists($class) || interface_exists($class) || trait_exists($class), $class);
        }
    }

    public function testHostDefaultsAreOptional(): void
    {
        self::assertNull(HostDefaults::rootPath());
        self::assertNull(HostDefaults::varPath());
        self::assertNull(HostDefaults::siteUrl());
        self::assertNull(HostDefaults::environment());
    }

    public function testDefaultPathsRequireAConfiguredRoot(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('XOOPS_ROOT_PATH');
        (new DefaultPathLocator())->basePath();
    }

    public function testEnvironmentFallsBackToAppEnvThenProduction(): void
    {
        $original = getenv('APP_ENV');
        $env = $_ENV;
        $server = $_SERVER;
        try {
            unset($_ENV['APP_ENV'], $_SERVER['APP_ENV']);
            putenv('APP_ENV');
            self::assertSame('production', Environment::current());
            putenv('APP_ENV=staging');
            self::assertSame('staging', Environment::current());
        } finally {
            putenv($original === false ? 'APP_ENV' : 'APP_ENV=' . $original);
            $_ENV = $env;
            $_SERVER = $server;
        }
    }

    public function testRedirectUsesAnExplicitSiteAndTheFacadeDoesNotTrustRequestDefaults(): void
    {
        $target = 'https://example.com/a';
        self::assertSame($target, Redirect::onSiteTarget($target, siteUrl: 'https://example.com'));
        self::assertSame('index.php', Url::onSiteTarget(Url::to('a')));
        self::assertSame('news', Url::onSiteTarget('news'));
    }

    public function testLocalizedFileUsesAnExplicitFallbackDirectory(): void
    {
        self::assertSame(__FILE__, LocalizedFile::resolve(dirname(__DIR__), 'missing', basename(__FILE__), 'Standalone'));
    }

    public function testSanitizerUsesMemoryWithoutHostStorage(): void
    {
        self::assertSame('<p>safe</p>', HtmlSanitizer::purify('<p>safe</p><script>bad()</script>'));
        self::assertNull(HtmlSanitizer::purifier()->config->get('Cache.DefinitionImpl'));
    }
}
