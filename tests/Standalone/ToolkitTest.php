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
use Xoops\Helpers\Service\HtmlSanitizer;
use Xoops\Helpers\Tests\Architecture\HostLayer;
use Xoops\Helpers\Utility\Environment;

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
            if ($path === 'src/functions.php' || HostLayer::contains($path)) {
                continue;
            }
            $class = 'Xoops\\Helpers\\' . str_replace('/', '\\', substr($path, 4, -4));
            self::assertTrue(class_exists($class) || interface_exists($class) || trait_exists($class), $class);
        }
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

    public function testSanitizerUsesMemoryWithoutHostStorage(): void
    {
        self::assertSame('<p>safe</p>', HtmlSanitizer::purify('<p>safe</p><script>bad()</script>'));
        self::assertNull(HtmlSanitizer::purifier()->config->get('Cache.DefinitionImpl'));
    }
}
