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

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Service\Path;
use Xoops\Helpers\Utility\Data;
use Xoops\Helpers\Utility\Filesystem;
use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\Helpers\Utility\Str;

/**
 * Tests for Path::resolveLocalizedFile(), Filesystem::resolveDirWithin(), HtmlBuilder::escape(),
 * Data::toQueryString() and Str::limitHtmlWords().
 * Covers happy path, edge cases (null/empty/boundary), and failure/hostile inputs
 * for every new or changed public API.
 */
final class LocalizedPathEscapeAndLimitTest extends TestCase
{
    // -------------------------------------------------------------------------
    // Filesystem::resolvePath() / Path::resolveLocalizedFile()
    // -------------------------------------------------------------------------

    #[Test]
    public function resolveLocalizedFileHappyPathResolvesLocaleAndEnglishFallback(): void
    {
        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xoops_helpers_locale_' . bin2hex(random_bytes(4));
        mkdir($tmpDir . DIRECTORY_SEPARATOR . 'english', 0755, true);
        mkdir($tmpDir . DIRECTORY_SEPARATOR . 'french', 0755, true);
        file_put_contents($tmpDir . DIRECTORY_SEPARATOR . 'english' . DIRECTORY_SEPARATOR . 'admin.php', '<?php');
        file_put_contents($tmpDir . DIRECTORY_SEPARATOR . 'french' . DIRECTORY_SEPARATOR . 'main.php', '<?php');

        try {
            $direct = Path::resolveLocalizedFile($tmpDir, 'french', 'main.php');
            self::assertNotNull($direct);
            self::assertSame(realpath($tmpDir . DIRECTORY_SEPARATOR . 'french' . DIRECTORY_SEPARATOR . 'main.php'), $direct);

            $fallback = Path::resolveLocalizedFile($tmpDir, 'french', 'admin.php');
            self::assertNotNull($fallback);
            self::assertSame(realpath($tmpDir . DIRECTORY_SEPARATOR . 'english' . DIRECTORY_SEPARATOR . 'admin.php'), $fallback);
        } finally {
            Filesystem::deleteDirectory($tmpDir);
        }
    }

    #[Test]
    public function resolvePathAndLocalizedFileEdgeCasesSuppressLstatWarningsUnderStrictHandler(): void
    {
        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xoops_helpers_edge_' . bin2hex(random_bytes(4));
        mkdir($tmpDir . DIRECTORY_SEPARATOR . 'english', 0755, true);

        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            self::assertNull(Path::resolveLocalizedFile($tmpDir, 'english', 'missing.php'));
            self::assertNull(Filesystem::resolveFileWithin($tmpDir, 'french/missing.php'));
            self::assertNull(Path::resolveLocalizedFile('', 'english', 'admin.php'));
            self::assertNull(Path::resolveLocalizedFile($tmpDir, '', 'admin.php'));
            self::assertNull(Path::resolveLocalizedFile($tmpDir, 'english', ''));
        } finally {
            restore_error_handler();
            Filesystem::deleteDirectory($tmpDir);
        }
    }

    #[Test]
    public function resolveLocalizedFileRejectsHostileTraversalAndNulInputs(): void
    {
        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xoops_helpers_hostile_' . bin2hex(random_bytes(4));
        mkdir($tmpDir . DIRECTORY_SEPARATOR . 'english', 0755, true);
        file_put_contents($tmpDir . DIRECTORY_SEPARATOR . 'english' . DIRECTORY_SEPARATOR . 'admin.php', '<?php');
        $englishAdmin = realpath($tmpDir . DIRECTORY_SEPARATOR . 'english' . DIRECTORY_SEPARATOR . 'admin.php');

        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            // An invalid language segment is skipped and the fallback is still tried
            self::assertSame($englishAdmin, Path::resolveLocalizedFile($tmpDir, '../evil', 'admin.php'));
            self::assertSame($englishAdmin, Path::resolveLocalizedFile($tmpDir, "bad\0lang", 'admin.php'));
            self::assertSame($englishAdmin, Path::resolveLocalizedFile($tmpDir, '', 'admin.php'));
            self::assertNull(Path::resolveLocalizedFile($tmpDir, '../evil', 'admin.php', '../also-evil'));
            self::assertNull(Path::resolveLocalizedFile($tmpDir, '../evil', 'admin.php', ''));
            self::assertNull(Path::resolveLocalizedFile($tmpDir, 'english', '../../etc/passwd'));
            self::assertNull(Path::resolveLocalizedFile($tmpDir, 'english', "admin.php\0.txt"));
            self::assertNull(Filesystem::resolveFileWithin($tmpDir, '../outside.php'));
        } finally {
            restore_error_handler();
            Filesystem::deleteDirectory($tmpDir);
        }
    }

    #[Test]
    public function resolveDirWithinReturnsRootForEmptyAndDotPaths(): void
    {
        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xoops_helpers_dir_' . bin2hex(random_bytes(4));
        mkdir($tmpDir . DIRECTORY_SEPARATOR . 'sub', 0755, true);
        file_put_contents($tmpDir . DIRECTORY_SEPARATOR . 'file.txt', 'x');
        $realRoot = realpath($tmpDir);
        $realSub = realpath($tmpDir . DIRECTORY_SEPARATOR . 'sub');

        try {
            self::assertSame($realRoot, Filesystem::resolveDirWithin($tmpDir, ''));
            self::assertSame($realRoot, Filesystem::resolveDirWithin($tmpDir, '.'));
            self::assertSame($realSub, Filesystem::resolveDirWithin($tmpDir, 'sub'));
            self::assertNull(Filesystem::resolveDirWithin($tmpDir, '/sub'));
            self::assertNull(Filesystem::resolveDirWithin($tmpDir, '..'));
            self::assertNull(Filesystem::resolveDirWithin($tmpDir, 'file.txt'));
            self::assertNull(Filesystem::resolveDirWithin($tmpDir . DIRECTORY_SEPARATOR . 'missing', ''));
            self::assertNull(Filesystem::resolveDirWithin($tmpDir . DIRECTORY_SEPARATOR . 'file.txt', '.'));
        } finally {
            Filesystem::deleteDirectory($tmpDir);
        }
    }

    // -------------------------------------------------------------------------
    // HtmlBuilder::escape(string $value, bool $html5 = false)
    // -------------------------------------------------------------------------

    #[Test]
    public function htmlBuilderEscapeHappyPathSupportsHtml4DefaultAndHtml5Flag(): void
    {
        self::assertSame('O&#039;Reilly &amp; &quot;&lt;b&gt;&quot;', HtmlBuilder::escape("O'Reilly & \"<b>\""));
        self::assertSame('O&#039;Reilly', HtmlBuilder::escape("O'Reilly", false));
        self::assertSame('O&apos;Reilly &amp; &quot;&lt;b&gt;&quot;', HtmlBuilder::escape("O'Reilly & \"<b>\"", true));
    }

    #[Test]
    public function htmlBuilderEscapeEdgeCasesHandleEmptyUnicodeAndExistingEntities(): void
    {
        self::assertSame('', HtmlBuilder::escape(''));
        self::assertSame('', HtmlBuilder::escape('', true));
        self::assertSame('Café 日本語', HtmlBuilder::escape('Café 日本語', true));
        // Unlike escapeOnce(), escape() intentionally double-encodes existing entities
        self::assertSame('&amp;amp;', HtmlBuilder::escape('&amp;', true));
    }

    #[Test]
    public function htmlBuilderEscapeFailureAndHostileInputSubstitutesInvalidUtf8AndNeutralizesXss(): void
    {
        self::assertStringContainsString("\u{FFFD}", HtmlBuilder::escape("\x80\xC3\x28", true));
        self::assertSame(
            '&lt;img src=x onerror=&apos;alert(1)&apos;&gt;',
            HtmlBuilder::escape("<img src=x onerror='alert(1)'>", true),
        );
    }

    // -------------------------------------------------------------------------
    // Data::toQueryString(array $data, string $separator = '&')
    // -------------------------------------------------------------------------

    #[Test]
    public function dataToQueryStringHappyPathSupportsDefaultAndCustomSeparator(): void
    {
        $params = ['a' => '1', 'b' => 'hello world', 'c' => 'x&y'];

        self::assertSame('a=1&b=hello%20world&c=x%26y', Data::toQueryString($params));
        self::assertSame('a=1&amp;b=hello%20world&amp;c=x%26y', Data::toQueryString($params, '&amp;'));
    }

    #[Test]
    public function dataToQueryStringEdgeCasesHandleEmptyNestedAndNullValues(): void
    {
        self::assertSame('', Data::toQueryString([]));
        self::assertSame('', Data::toQueryString([], '&amp;'));
        self::assertSame('flag=1&amp;zero=0', Data::toQueryString(['flag' => true, 'zero' => 0, 'skip' => null], '&amp;'));
        self::assertSame('tags%5B0%5D=a&amp;tags%5B1%5D=b', Data::toQueryString(['tags' => ['a', 'b']], '&amp;'));
    }

    #[Test]
    public function dataToQueryStringHostileInputPercentEncodesQuotesAngleBracketsAndAmpersands(): void
    {
        $encoded = Data::toQueryString(['x' => "a&b'\"<>"], '&amp;');
        self::assertSame('x=a%26b%27%22%3C%3E', $encoded);
        self::assertStringNotContainsString('&amp;amp;', $encoded);
    }

    // -------------------------------------------------------------------------
    // Str::limitHtmlWords(string $html, int $words = 80, string $ending = '…')
    // -------------------------------------------------------------------------

    #[Test]
    public function strLimitHtmlWordsHappyPathTruncatesAndBalancesNestedTags(): void
    {
        $nested = '<div class="lead"><p>One <strong><em>two three</em> four</strong> five</p></div>';
        self::assertSame(
            '<div class="lead"><p>One <strong><em>two…</em></strong></p></div>',
            Str::limitHtmlWords($nested, 2),
        );
        self::assertSame(
            '<p>One two...</p>',
            Str::limitHtmlWords('<p>One two three four</p>', 2, '...'),
        );
    }

    #[Test]
    public function strLimitHtmlWordsEdgeCasesHandleBoundariesVoidsBlocksEntitiesAndMultibyte(): void
    {
        // Zero, negative, empty
        self::assertSame('', Str::limitHtmlWords('<p>Hello world</p>', 0));
        self::assertSame('', Str::limitHtmlWords('<p>Hello world</p>', -5));
        self::assertSame('', Str::limitHtmlWords('', 10));

        // Exact fit & shorter than limit return unchanged without suffix
        $short = '<p>One <strong>two</strong> three.</p>';
        self::assertSame($short, Str::limitHtmlWords($short, 3));
        self::assertSame($short, Str::limitHtmlWords($short, 10));

        // Adjacent block tags separate words without leaving an empty trailing <p>
        self::assertSame('<p>One</p><p>Two</p>…', Str::limitHtmlWords('<p>One</p><p>Two</p><p>Three</p>', 2));

        // Inline tags inside a single word do not split word count
        self::assertSame('<p>un<strong>be</strong>lievable…</p>', Str::limitHtmlWords('<p>un<strong>be</strong>lievable second third</p>', 1));

        // Void and self-closing tags are never emitted with closing tags
        self::assertSame('<p>Alpha <br> <img src="a.png" alt="x"/> Beta…</p>', Str::limitHtmlWords('<p>Alpha <br> <img src="a.png" alt="x"/> Beta Gamma</p>', 2));

        // HTML entities and multibyte UTF-8 stay intact
        $utf8 = '<p>Caf&eacute; naïve résumé &amp; cr&egrave;me</p>';
        self::assertSame('<p>Caf&eacute; naïve résumé...</p>', Str::limitHtmlWords($utf8, 3, '...'));
        self::assertTrue(mb_check_encoding(Str::limitHtmlWords('<p>日本語 テスト 文字列</p>', 2), 'UTF-8'));
    }

    #[Test]
    public function strLimitHtmlWordsFailureAndHostileCorpusHandlesUnclosedStrayCommentsQuotedGtAndExcessiveTags(): void
    {
        // Unclosed tags are closed in LIFO order when truncated
        self::assertSame(
            '<div><p>One <b>two…</b></p></div>',
            Str::limitHtmlWords('<div><p>One <b>two three four', 2),
        );

        // Stray closing tag with empty stack does not error
        self::assertSame('</span>One two…', Str::limitHtmlWords('</span>One two three', 2));

        // Quoted '>' inside attributes and HTML comments
        $tricky = '<p><!-- hidden comment --><a href="x" title="1 > 0">First</a> Second Third</p>';
        self::assertSame(
            '<p><!-- hidden comment --><a href="x" title="1 > 0">First</a> Second…</p>',
            Str::limitHtmlWords($tricky, 2),
        );

        // Excessive tag count (> MAX_HTML_TAGS = 2000) falls back safely to escaped plain text
        $hostile = str_repeat('<b>x</b> ', 1050);
        self::assertSame('x x x...', Str::limitHtmlWords($hostile, 3, '...'));
    }
}
