<?php

declare(strict_types=1);

namespace Xoops\Helpers\Tests;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Integration\XoopsCollection;
use Xoops\Helpers\Utility\Str;

/**
 * XoopsCollection::fromHandler() throws for a handler without getObjects(); limitHtml()
 * keeps $limit visible characters and appends $end outside the count; limitBytes() cuts
 * without $end when $end alone does not fit.
 *
 * @category  Test
 * @package   Helpers
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class TruncationAndHandlerTest extends TestCase
{
    #[Test]
    public function fromHandlerRejectsAHandlerWithoutGetObjects(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        XoopsCollection::fromHandler(new \stdClass());
    }

    #[Test]
    public function limitHtmlDoesNotCountTheEndMarker(): void
    {
        self::assertSame('<b>a&amp;<i>é&hellip;</i></b>', Str::limitHtml('<b>a&amp;<i>été</i></b>', 3, '&hellip;'));
        self::assertSame('ab...', Str::limitHtml('abcdef', 2));
        self::assertSame('<b>cat</b>', Str::limitHtml('<b>cat</b>', 3));
        self::assertSame('', Str::limitHtml('abc', 0));
    }

    #[Test]
    public function limitBytesDropsAnEndMarkerThatDoesNotFit(): void
    {
        self::assertSame('é', Str::limitBytes('éété', 2));
        self::assertSame('é...', Str::limitBytes('éété', 5));
        self::assertSame('...', Str::limitBytes('abcdef', 3));
        self::assertSame('', Str::limitBytes('abc', 0));
    }

    /** A negative byte count throws, even for a value that would fit. */
    #[Test]
    public function limitBytesRejectsANegativeByteCountForAnEmptyValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Str::limitBytes('', -1);
    }
}
