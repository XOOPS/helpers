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

namespace Xoops\Helpers\Tests\Unit\Utility;

use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Utility\Str;

final class StrTest extends TestCase
{
    public function testCamel(): void
    {
        self::assertSame('fooBar', Str::camel('foo_bar'));
        self::assertSame('fooBarBaz', Str::camel('foo-bar-baz'));
    }

    public function testSnake(): void
    {
        self::assertSame('foo_bar', Str::snake('fooBar'));
        self::assertSame('foo_bar_baz', Str::snake('FooBarBaz'));
    }

    public function testStudly(): void
    {
        self::assertSame('FooBar', Str::studly('foo_bar'));
        self::assertSame('FooBarBaz', Str::studly('foo-bar-baz'));
    }

    public function testKebab(): void
    {
        self::assertSame('foo-bar', Str::kebab('fooBar'));
    }

    public function testSlug(): void
    {
        self::assertSame('hello-world', Str::slug('Hello World'));
        self::assertSame('hello_world', Str::slug('Hello World', '_'));
    }

    public function testLimit(): void
    {
        self::assertSame('Hello...', Str::limit('Hello World', 5));
        self::assertSame('Hello World', Str::limit('Hello World', 100));
    }

    public function testRandom(): void
    {
        $random = Str::random(32);
        self::assertSame(32, strlen($random));
        self::assertNotSame($random, Str::random(32));
    }

    public function testContains(): void
    {
        self::assertTrue(Str::contains('Hello World', 'World'));
        self::assertFalse(Str::contains('Hello World', 'world'));
        self::assertTrue(Str::contains('Hello World', 'world', ignoreCase: true));
    }

    public function testStartsWith(): void
    {
        self::assertTrue(Str::startsWith('Hello World', 'Hello'));
        self::assertFalse(Str::startsWith('Hello World', 'World'));
    }

    public function testEndsWith(): void
    {
        self::assertTrue(Str::endsWith('Hello World', 'World'));
        self::assertFalse(Str::endsWith('Hello World', 'Hello'));
    }

    public function testBetween(): void
    {
        self::assertSame('bar', Str::between('foo[bar]baz', '[', ']'));
    }

    public function testReplaceFirst(): void
    {
        self::assertSame('foo baz bar', Str::replaceFirst('bar', 'baz', 'foo bar bar'));
    }

    public function testReplaceLast(): void
    {
        self::assertSame('foo bar baz', Str::replaceLast('bar', 'baz', 'foo bar bar'));
    }

    public function testLength(): void
    {
        self::assertSame(5, Str::length('Hello'));
    }

    public function testIsEmail(): void
    {
        self::assertTrue(Str::isEmail('test@example.com'));
        self::assertFalse(Str::isEmail('not-an-email'));
    }

    public function testIsUrl(): void
    {
        self::assertTrue(Str::isUrl('https://xoops.org'));
        self::assertFalse(Str::isUrl('not a url'));
    }

    public function testIsIp(): void
    {
        self::assertTrue(Str::isIp('127.0.0.1'));
        self::assertTrue(Str::isIp('::1'));
        self::assertFalse(Str::isIp('999.999.999.999'));
    }

    public function testIsJson(): void
    {
        self::assertTrue(Str::isJson('{"key":"value"}'));
        self::assertFalse(Str::isJson('{invalid}'));
    }

    public function testIsHexColor(): void
    {
        self::assertTrue(Str::isHexColor('#FF0000'));
        self::assertTrue(Str::isHexColor('#fff'));
        self::assertFalse(Str::isHexColor('red'));
    }

    public function testMask(): void
    {
        self::assertSame('He***orld', Str::mask('Helloorld', '*', 2, 3));
    }

    public function testWordCount(): void
    {
        self::assertSame(3, Str::wordCount('Hello beautiful world'));
    }

    public function testHtmlLimitsCloseATagWhoseUnquotedValueEndsInASlash(): void
    {
        self::assertSame('<a href=/docs/>Read...</a>', Str::limitHtml('<a href=/docs/>Read the docs</a>', 4));
        self::assertSame('<a href=/docs/>Read the…</a>', Str::limitHtmlWords('<a href=/docs/>Read the docs</a>', 2));
        self::assertSame('<p>One<br/>Two...</p>', Str::limitHtml('<p>One<br/>Two three</p>', 6));
        self::assertSame('<p><img src="a.png"/>One…</p>', Str::limitHtmlWords('<p><img src="a.png"/>One two</p>', 1));
        self::assertSame('<b>One <i x=y />two…</i></b>', Str::limitHtmlWords('<b>One <i x=y />two three</b>', 2));
        self::assertSame('<b/>One...</b>', Str::limitHtml('<b/>One two', 3));
        self::assertSame('<svg><script/></svg>One…', Str::limitHtmlWords('<svg><script/></svg>One two', 1));
        self::assertSame('<svg><g id=x/>One…</g></svg>', Str::limitHtmlWords('<svg><g id=x/>One two', 1));
        self::assertSame('<svg><g id=x />One…</svg>', Str::limitHtmlWords('<svg><g id=x />One two', 1));
        self::assertSame(
            '<svg><foreignObject><i/>One…</i></foreignobject></svg>',
            Str::limitHtmlWords('<svg><foreignObject><i/>One two', 1),
        );
        foreach (['<svg><path d="x"/>', '<math><mspace />'] as $start) {
            $close = str_starts_with($start, '<svg>') ? '</svg>' : '</math>';
            self::assertSame($start . 'One...' . $close, Str::limitHtml($start . 'One two', 3));
            self::assertSame($start . 'One…' . $close, Str::limitHtmlWords($start . 'One two', 1));
        }
    }

    public function testCsvCellEscapingFindsTheFormulaMarkerAfterLeadingWhitespace(): void
    {
        foreach ([' =x', '  @x', ' +1', ' -5', " \t=1", '   -1+1', '=x', '-x', "\t5", "\r=1", "\n-5"] as $formula) {
            self::assertSame("'" . $formula, Str::escapeCsvCell($formula), json_encode($formula));
        }
        foreach (['-5', '-1.5', '-1.5e3', ' 5', 'plain', 'a =x', '', '   '] as $data) {
            self::assertSame($data, Str::escapeCsvCell($data), json_encode($data));
        }
    }

    public function testLimitHtmlKeepsADeclarationWithoutCountingIt(): void
    {
        self::assertSame('<!DOCTYPE html><p>Hi</p>', Str::limitHtml('<!DOCTYPE html><p>Hi</p>', 2, '!'));
        self::assertSame('<!DOCTYPE html><p>Hi!</p>', Str::limitHtml('<!DOCTYPE html><p>Hi there</p>', 2, '!'));
    }

    public function testLimitHtmlCountsACharacterReferenceAsTheTextItStandsFor(): void
    {
        self::assertSame('a&amp;!', Str::limitHtml('a&amp;bc', 2, '!'));
        self::assertSame('a&fjlig;!', Str::limitHtml('a&fjlig;b', 3, '!'), '"fj" is two characters');
        self::assertSame('f!', Str::limitHtml('&fjlig;x', 1, '!'), 'a cut inside keeps what fits');
        self::assertSame('&amp;bo!', Str::limitHtml('&bogus;x', 3, '!'), 'an unknown name is its own text');
        self::assertSame('&amp;ers!', Str::limitHtml('&ampersand;', 4, '!'));
        self::assertSame('&#128;!', Str::limitHtml('&#128;x', 1, '!'), 'one euro sign, as an HTML parser reads it');
        self::assertSame('&#0;!', Str::limitHtml('&#0;x', 1, '!'), 'one replacement character');
        self::assertSame('&!', Str::limitHtml("&#\u{0661};x", 1, '!'), 'only ASCII digits make a reference');
    }

    public function testHtmlLimitersReadReferencesInTextMode(): void
    {
        self::assertSame('one…', Str::limitHtmlWords('one&#32two', 1));
        self::assertSame('one…', Str::limitHtmlWords('one&#X20two', 1));
        self::assertSame('one…', Str::limitHtmlWords('one&nbsptwo', 1));
        self::assertSame('&#65;2', Str::limitHtml('&#65xyz', 1, '2'));
        self::assertSame('&notin;!', Str::limitHtml('&notin;more', 1, '!'));
        self::assertSame('&not;i!', Str::limitHtml('&notit;', 2, '!'));
        self::assertSame('&amp;eu!', Str::limitHtml('&euro more', 3, '!'));
        self::assertSame('one&#32two', Str::limitHtmlWords('one&#32two', 2));
    }

    public function testHtmlLimitersKeepScriptsOutsideTheVisibleBudget(): void
    {
        $script = '<ScRiPt data-test=">">if (a < b) x = "<i>one two";</script>';
        self::assertSame($script . 'One!', Str::limitHtml($script . 'One two', 3, '!'));
        self::assertSame('O' . $script . 'ne…', Str::limitHtmlWords('O' . $script . 'ne two', 1));
        self::assertSame('One<script>a b', Str::limitHtmlWords('One<script>a b', 1));
        self::assertSame('One<script>a b', Str::limitHtml('One<script>a b', 3));
        self::assertSame('<!--<script>-->one…', Str::limitHtmlWords('<!--<script>-->one two', 1));
    }

    public function testHtmlLimitersSkipStylesAndRecognizeRawTextEndTags(): void
    {
        foreach ([
            '<style>p { color: red; }</style>',
            '<script>"</scripture>"</ScRiPt data-note=">" >',
            '<STYLE>p { content: "<p>"; }</style data-test>',
        ] as $raw) {
            $html = $raw . '<p>One two</p>';
            self::assertSame($raw . '<p>One!</p>', Str::limitHtml($html, 3, '!'));
            self::assertSame($raw . '<p>One…</p>', Str::limitHtmlWords($html, 1));
            self::assertSame('One…', Str::limitHtmlWords(str_repeat('<i></i>', 1001) . $html, 1));
        }
    }

    public function testTextareaRecognizesOnlyItsOwnEndTagAndReferences(): void
    {
        $html = '<textarea><b>one two</b></textarea>';
        self::assertSame('<textarea><b>one!</textarea>', Str::limitHtml($html, 6, '!'));
        self::assertSame('<textarea><b>one…</textarea>', Str::limitHtmlWords($html, 1));
        self::assertSame('<textarea>a&amp;!</textarea>', Str::limitHtml('<textarea>a&amp;b</textarea>', 2, '!'));
        self::assertSame('<textarea>a…</textarea>', Str::limitHtmlWords('<textarea>a&#32;b</textarea>', 1));
        self::assertSame('<textarea>a</TEXTAREA><b>b!</b>', Str::limitHtml('<textarea>a</TEXTAREA><b>bc</b>', 2, '!'));
    }

    public function testForeignCdataIsLiteralTextAndEscapedWhenCut(): void
    {
        $svg = '<svg><text><![CDATA[One two]]></text></svg>';
        self::assertSame('<svg><text>One!</text></svg>', Str::limitHtml($svg, 3, '!'));
        self::assertSame('<svg><text>One…</text></svg>', Str::limitHtmlWords($svg, 1));
        self::assertSame($svg, Str::limitHtml($svg, 7));
        self::assertSame('<math>&lt;a&amp;!</math>', Str::limitHtml('<math><![CDATA[<a&b]]></math>', 3, '!'));
        self::assertSame('<svg>a&amp;nbsp;b…</svg>', Str::limitHtmlWords('<svg><![CDATA[a&nbsp;b c]]></svg>', 1));
        self::assertSame('<![CDATA[hidden]]>One!', Str::limitHtml('<![CDATA[hidden]]>One two', 3, '!'));
        self::assertSame('One…', Str::limitHtmlWords(str_repeat('<i></i>', 1001) . $svg, 1));
    }

    public function testClosingAParentAlsoClosesImplicitChildren(): void
    {
        $html = '<ul><li><p>One</ul> two three';
        self::assertSame('<ul><li><p>One</ul> two!', Str::limitHtml($html, 7, '!'));
        self::assertSame('<ul><li><p>One</ul> two…', Str::limitHtmlWords($html, 2));
        self::assertSame('<div><ul><li>One</ul> two…</div>', Str::limitHtmlWords('<div><ul><li>One</ul> two three', 2));
    }

    public function testParentCloseWorksBeyondTwoThousandOpenTags(): void
    {
        $prefix = '<b>' . str_repeat('<i>', 2000) . '</b>';
        self::assertSame($prefix . 'One!', Str::limitHtml($prefix . 'One two', 3, '!'));
    }

    public function testImplicitClosesPreserveOuterNamesAndIgnoreUnmatchedCloses(): void
    {
        $prefix = '<div><b><b><i></b></i><em></b></b>';
        self::assertSame($prefix . 'One!</div>', Str::limitHtml($prefix . 'One two', 3, '!'));
        self::assertSame($prefix . 'One…</div>', Str::limitHtmlWords($prefix . 'One two', 1));
    }

    public function testLargeHtmlUsesTheSameVisibleTextAndReferenceRules(): void
    {
        $tags = str_repeat('<i></i>', 1001);
        self::assertSame('one…', Str::limitHtmlWords($tags . 'one&#13;two', 1));
        self::assertSame('one…', Str::limitHtmlWords($tags . '<script>var a</script>one&nbsptwo', 1));
        self::assertSame('a…b &lt;x&gt;…', Str::limitHtmlWords($tags . 'a&#133;b<p>&lt;x&gt;</p>tail', 2));
        self::assertSame('&amp;#32;', Str::limitHtmlWords($tags . '&amp;#32;', 1));
    }

    public function testLimitHtmlWordsSeparatesWordsAtEveryBlockElement(): void
    {
        self::assertSame('<pre>One</pre>…', Str::limitHtmlWords('<pre>One</pre><pre>Two</pre>', 1));
        self::assertSame('<dl><dt>One</dt><dd>Two</dd>…</dl>', Str::limitHtmlWords('<dl><dt>One</dt><dd>Two</dd><dd>Three</dd></dl>', 2));
        self::assertSame('<figure>One</figure>…', Str::limitHtmlWords('<figure>One</figure><figure>Two</figure>', 1));
        self::assertSame('<b>One</b><i>Two</i>', Str::limitHtmlWords('<b>One</b><i>Two</i>', 1), 'an inline element continues the word');
    }

    public function testLimitHtmlWordsKeepsMarkupInsideTheLastWord(): void
    {
        self::assertSame('<b>o<!--c--></b>ne…', Str::limitHtmlWords('<b>o<!--c--></b>ne two', 1));
        self::assertSame('o<wbr>ne…', Str::limitHtmlWords('o<wbr>ne two', 1));
    }

    public function testLimitHtmlWordsTreatsAReferenceToWhitespaceAsASeparator(): void
    {
        self::assertSame('<p>one…</p>', Str::limitHtmlWords('<p>one&#32;two three</p>', 1));
        self::assertSame('<p>one…</p>', Str::limitHtmlWords('<p>one&emsp;two</p>', 1));
        self::assertSame('<p>one…</p>', Str::limitHtmlWords('<p>one&#0160;two</p>', 1));
        self::assertSame('one&nbsp;two…', Str::limitHtmlWords('one&nbsp;two three', 2), 'kept as written');
        self::assertSame('<p>a&amp;b…</p>', Str::limitHtmlWords('<p>a&amp;b two</p>', 1), 'other references stay in the word');
        self::assertSame('<p>one…</p>', Str::limitHtmlWords('<p>one&#13;two</p>', 1), 'a carriage return');
        self::assertSame('one&#133;two…', Str::limitHtmlWords('one&#133;two three', 1), 'an ellipsis in HTML, not a next line');
    }

    public function testHtmlLimitersReplaceInvalidUtf8(): void
    {
        self::assertSame('ab!', Str::limitHtml("ab\xffcd", 2, '!'));
        self::assertSame('one…', Str::limitHtmlWords("one \xff two three", 1));
    }

    public function testHtmlLimitersGiveUpATagThatNeverClosesQuickly(): void
    {
        self::assertSame('<a !', Str::limitHtml(str_repeat('<a x=', 2000) . 'tail', 3, '!'));
        $unclosed = '<a ' . str_repeat('x y ', 5000);
        self::assertNotSame($unclosed, Str::limitHtmlWords($unclosed, 1));
    }

    public function testHtmlLimitersRunAnUnclosedCommentOrDeclarationToTheEnd(): void
    {
        self::assertSame('ab<!-- never closed', Str::limitHtml('ab<!-- never closed', 2, '!'));
        self::assertSame('one <!a never closed two', Str::limitHtmlWords('one <!a never closed two', 1));
        // Closed as in HTML: "<!-->" and "<!--->" are empty comments, "--!>" ends one.
        foreach (['<!-->', '<!--->', '<!--x--!>'] as $comment) {
            self::assertSame('one' . $comment . ' t!', Str::limitHtml('one' . $comment . ' two three', 5, '!'));
            self::assertSame('one' . $comment . '…', Str::limitHtmlWords('one' . $comment . ' two three', 1));
        }
        // Long unclosed markup, below the word limiter's 2000-tag fallback so its tokenizer
        // runs: the exact cut, which a pattern that gave up (a backtracking limit) would miss.
        foreach (['<!--x', '<!a '] as $unit) {
            $markup = str_repeat($unit, 2000);
            self::assertSame('a!', Str::limitHtml('ab ' . $markup, 1, '!'));
            self::assertSame('one…', Str::limitHtmlWords('one two ' . $markup, 1));
            self::assertSame('one two ' . $markup, Str::limitHtmlWords('one two ' . $markup, 2));
        }
    }

    public function testHtmlScanFailureCannotLookLikeCompleteText(): void
    {
        $input = str_repeat('<i></i>', 1001) . 'One two';
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionCode(PREG_BACKTRACK_LIMIT_ERROR);
        $this->expectExceptionMessage('HTML tokenization failed');
        $previous = ini_set('pcre.backtrack_limit', '0');
        try {
            Str::limitHtmlWords($input, 1);
        } finally {
            ini_set('pcre.backtrack_limit', $previous);
        }
    }

    public function testHtmlLimitersHandleLongUnclosedMarkup(): void
    {
        $large = str_repeat('<i></i>', 1001) . 'One<!--' . str_repeat('x', 2000000) . '--> two';
        self::assertSame('One…', Str::limitHtmlWords($large, 1));
        self::assertSame('One two', Str::limitHtmlWords($large, 2));
        $nested = str_repeat('<i/>', 40000);
        self::assertSame($nested . 'a!' . str_repeat('</i>', 40000), Str::limitHtml($nested . 'ab', 1, '!'));
        $unmatched = str_repeat('<i>', 2000) . str_repeat('</b>', 40000);
        self::assertSame($unmatched . 'a!' . str_repeat('</i>', 2000), Str::limitHtml($unmatched . 'ab', 1, '!'));
        foreach (['<!--x', '<!a '] as $unit) {
            $markup = str_repeat($unit, 40000);
            $cut = Str::limitHtml('ab' . $markup, 1, '!');
            $words = Str::limitHtmlWords('one two ' . $markup, 1);
            self::assertSame(['a!', 'one…'], [$cut, $words]);
            $closed = 'One' . $markup . ($unit === '<!--x' ? '-->' : '>') . ' two';
            self::assertSame('One!', Str::limitHtml($closed, 3, '!'));
            self::assertSame('One…', Str::limitHtmlWords($closed, 1));
        }
    }
}
