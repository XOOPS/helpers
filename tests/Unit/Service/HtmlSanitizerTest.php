<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Service\HtmlSanitizer;

final class HtmlSanitizerTest extends TestCase
{
    protected function tearDown(): void
    {
        HtmlSanitizer::useCacheDirectory(null);
        HtmlSanitizer::flush();
    }

    public function testCacheDirectoryChangesDiscardMemoizedPurifiersAndResetToHostStorage(): void
    {
        if (!HtmlSanitizer::isAvailable()) {
            self::markTestSkipped('HTMLPurifier is not installed.');
        }

        $a = XOOPS_ROOT_PATH . '/cache-a';
        $b = XOOPS_ROOT_PATH . '/cache-b';
        HtmlSanitizer::useCacheDirectory($a);
        $first = HtmlSanitizer::purifier();
        self::assertSame($a, $first->config->get('Cache.SerializerPath'));
        self::assertFileExists($a . '/index.html');

        HtmlSanitizer::useCacheDirectory($b);
        $second = HtmlSanitizer::purifier();
        self::assertNotSame($first, $second);
        self::assertSame($b, $second->config->get('Cache.SerializerPath'));

        HtmlSanitizer::useCacheDirectory('');
        self::assertNull(HtmlSanitizer::purifier()->config->get('Cache.DefinitionImpl'));

        HtmlSanitizer::useCacheDirectory(__FILE__);
        self::assertNull(HtmlSanitizer::purifier()->config->get('Cache.DefinitionImpl'));

        HtmlSanitizer::useCacheDirectory(null);
        $default = str_replace('\\', '/', XOOPS_VAR_PATH) . '/caches/htmlpurifier';
        self::assertSame($default, HtmlSanitizer::purifier()->config->get('Cache.SerializerPath'));
    }

    public function testIsAvailableReflectsHtmlPurifierPresence(): void
    {
        self::assertSame(
            class_exists(\HTMLPurifier::class) && class_exists(\HTMLPurifier_Config::class),
            HtmlSanitizer::isAvailable()
        );
    }

    public function testPurifyReturnsEmptyStringForEmptyInput(): void
    {
        // Short-circuits before HTMLPurifier is consulted, so this holds either way.
        self::assertSame('', HtmlSanitizer::purify(''));
    }

    public function testPurifyReturnsEmptyStringForWhitespaceOnlyInput(): void
    {
        self::assertSame('', HtmlSanitizer::purify("  \n\t "));
    }

    public function testPurifyReturnsNullWhenHtmlPurifierIsMissing(): void
    {
        if (HtmlSanitizer::isAvailable()) {
            self::markTestSkipped('HTMLPurifier is installed; the degradation path cannot be exercised.');
        }

        self::assertNull(HtmlSanitizer::purify('<p>hello</p>'));
    }

    public function testPurifierReturnsNullWhenHtmlPurifierIsMissing(): void
    {
        if (HtmlSanitizer::isAvailable()) {
            self::markTestSkipped('HTMLPurifier is installed; the degradation path cannot be exercised.');
        }

        self::assertNull(HtmlSanitizer::purifier());
    }

    public function testPurifyStripsDisallowedMarkup(): void
    {
        if (!HtmlSanitizer::isAvailable()) {
            self::markTestSkipped('HTMLPurifier is not installed.');
        }

        $result = HtmlSanitizer::purify('<p>safe</p><script>alert(1)</script>');

        self::assertIsString($result);
        self::assertStringContainsString('safe', $result);
        self::assertStringNotContainsString('<script', $result);
    }

    public function testPurifierIsMemoizedPerConfiguration(): void
    {
        if (!HtmlSanitizer::isAvailable()) {
            self::markTestSkipped('HTMLPurifier is not installed.');
        }

        self::assertSame(HtmlSanitizer::purifier(), HtmlSanitizer::purifier());
        self::assertNotSame(
            HtmlSanitizer::purifier(),
            HtmlSanitizer::purifier(['HTML.Allowed' => 'p'])
        );
    }

    public function testFlushDiscardsMemoizedInstances(): void
    {
        if (!HtmlSanitizer::isAvailable()) {
            self::markTestSkipped('HTMLPurifier is not installed.');
        }

        $first = HtmlSanitizer::purifier();
        HtmlSanitizer::flush();

        self::assertNotSame($first, HtmlSanitizer::purifier());
    }

    public function testDefaultAllowlistCoversCommonRichTextTagsAndExcludesScript(): void
    {
        self::assertStringContainsString('p,br,strong', HtmlSanitizer::DEFAULT_ALLOWED);
        self::assertStringContainsString('a[href|title|target|rel]', HtmlSanitizer::DEFAULT_ALLOWED);
        self::assertStringNotContainsString('script', HtmlSanitizer::DEFAULT_ALLOWED);
        self::assertStringNotContainsString('iframe', HtmlSanitizer::DEFAULT_ALLOWED);
    }
}
