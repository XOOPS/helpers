<?php

declare(strict_types=1);

namespace Xoops\Helpers\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Utility\HtmlBuilder;

/**
 * HtmlBuilder::escape() takes the same $html5 switch as escapeOnce().
 *
 * @category  Test
 * @package   Helpers
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversClass(HtmlBuilder::class)]
final class HtmlBuilderEscapeHtml5Test extends TestCase
{
    #[Test]
    public function theDefaultIsUnchanged(): void
    {
        self::assertSame('&lt;a href=&quot;x&quot;&gt;Tom&#039;s &amp;amp;&lt;/a&gt;', HtmlBuilder::escape('<a href="x">Tom\'s &amp;</a>'));
        self::assertSame(htmlspecialchars("it's", ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), HtmlBuilder::escape("it's"));
        self::assertSame('', HtmlBuilder::escape(''));
    }

    #[Test]
    public function html5UsesTheHtml5Apostrophe(): void
    {
        self::assertSame('Tom&apos;s &lt;b&gt; &amp;amp;', HtmlBuilder::escape('Tom\'s <b> &amp;', true));
        self::assertSame(htmlspecialchars("a'b\"c", ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'), HtmlBuilder::escape("a'b\"c", true));
    }

    #[Test]
    public function html5FalseIsTheDefault(): void
    {
        self::assertSame(HtmlBuilder::escape("it's"), HtmlBuilder::escape("it's", false));
    }

    #[Test]
    public function invalidUtf8IsSubstitutedInBothModes(): void
    {
        self::assertSame("a\u{FFFD}b", HtmlBuilder::escape("a\xffb"));
        self::assertSame("a\u{FFFD}b", HtmlBuilder::escape("a\xffb", true));
    }

    #[Test]
    public function escapeStillEscapesEntitiesWhereEscapeOnceKeepsThem(): void
    {
        self::assertSame('&amp;apos;', HtmlBuilder::escape('&apos;', true));
        self::assertSame('&apos;', HtmlBuilder::escapeOnce('&apos;', true));
    }
}
