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

namespace Xoops\Helpers\Utility;

/**
 * String utility helpers.
 *
 * Provides case conversion, slug generation, validation,
 * and manipulation methods. Most operations use mbstring
 * for UTF-8 safety where applicable.
 */
final class Str
{
    private const MAX_HTML_TAGS = 2000;

    private const BLOCK_TAGS = [
        'br', 'hr', 'p', 'div', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'tr', 'td', 'th', 'blockquote', 'ul', 'ol', 'table', 'section', 'article', 'header', 'footer',
        'address', 'aside', 'caption', 'dd', 'details', 'dialog', 'dl', 'dt', 'fieldset', 'figcaption',
        'figure', 'form', 'hgroup', 'legend', 'main', 'menu', 'nav', 'pre', 'search', 'summary',
        'tbody', 'tfoot', 'thead',
    ];

    private const VOID_TAGS = [
        'img', 'br', 'input', 'hr', 'area', 'base', 'basefont', 'col', 'frame',
        'isindex', 'link', 'meta', 'param', 'embed', 'source', 'track', 'wbr',
    ];

    /** HTML5 reads these numeric references as windows-1252 characters. */
    private const C1_REFERENCES = [
        0x80 => 0x20AC, 0x82 => 0x201A, 0x83 => 0x0192, 0x84 => 0x201E, 0x85 => 0x2026,
        0x86 => 0x2020, 0x87 => 0x2021, 0x88 => 0x02C6, 0x89 => 0x2030, 0x8A => 0x0160,
        0x8B => 0x2039, 0x8C => 0x0152, 0x8E => 0x017D, 0x91 => 0x2018, 0x92 => 0x2019,
        0x93 => 0x201C, 0x94 => 0x201D, 0x95 => 0x2022, 0x96 => 0x2013, 0x97 => 0x2014,
        0x98 => 0x02DC, 0x99 => 0x2122, 0x9A => 0x0161, 0x9B => 0x203A, 0x9C => 0x0153,
        0x9E => 0x017E, 0x9F => 0x0178,
    ];

    /**
     * Convert a string to camelCase.
     */
    public static function camel(string $value): string
    {
        return lcfirst(self::studly($value));
    }

    /**
     * Convert a string to snake_case.
     */
    public static function snake(string $value, string $delimiter = '_'): string
    {
        if (!ctype_lower($value)) {
            $value = (string) preg_replace('/\s+/u', '', ucwords($value));
            $value = mb_strtolower((string) preg_replace('/(.)(?=[A-Z])/u', '$1' . $delimiter, $value));
        }

        return $value;
    }

    /**
     * Convert a string to StudlyCase (PascalCase).
     */
    public static function studly(string $value): string
    {
        $words = explode(' ', str_replace(['-', '_'], ' ', $value));

        return implode('', array_map('ucfirst', $words));
    }

    /**
     * Convert a string to kebab-case.
     */
    public static function kebab(string $value): string
    {
        return self::snake($value, '-');
    }

    /**
     * Generate a URL-friendly slug.
     *
     * Uses intl transliterator when available for proper
     * Unicode-to-ASCII conversion.
     */
    public static function slug(string $title, string $separator = '-'): string
    {
        if (extension_loaded('intl')) {
            $title = (string) transliterator_transliterate('Any-Latin; Latin-ASCII', $title);
        } elseif (function_exists('iconv')) {
            $title = (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title);
        }

        $quotedSep = preg_quote($separator, '/');
        $title = (string) preg_replace('/[^\x20-\x7E]/u', '', $title);
        $title = (string) preg_replace('/[^a-zA-Z0-9\s' . $quotedSep . '-]/u', '', $title);
        $title = (string) preg_replace('/[\s' . $quotedSep . '-]+/', $separator, $title);

        return mb_strtolower(trim($title, $separator));
    }

    /**
     * Truncate a string to a given length with a suffix.
     */
    public static function limit(string $value, int $limit = 100, string $end = '...'): string
    {
        if (mb_strlen($value, 'UTF-8') <= $limit) {
            return $value;
        }

        return rtrim(mb_substr($value, 0, $limit, 'UTF-8')) . $end;
    }

    /**
     * Generate a cryptographically secure random string.
     */
    public static function random(int $length = 16): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
        $result = '';
        for ($i = 0; $i < $length; ++$i) {
            $result .= $alphabet[random_int(0, 61)];
        }

        return $result;
    }

    /**
     * Determine if a string contains one or more substrings.
     *
     * @param string                   $haystack   String to search in
     * @param string|array<int, string> $needles    Substring(s) to find
     * @param bool                     $ignoreCase Case-insensitive comparison
     */
    public static function contains(string $haystack, string|array $needles, bool $ignoreCase = false): bool
    {
        foreach ((array) $needles as $needle) {
            if ($needle === '') {
                continue;
            }

            $found = $ignoreCase
                ? mb_stripos($haystack, $needle, 0, 'UTF-8')
                : mb_strpos($haystack, $needle, 0, 'UTF-8');

            if ($found !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine if a string starts with one of the given substrings.
     *
     * @param string                   $haystack String to check
     * @param string|array<int, string> $needles  Prefix(es) to match
     */
    public static function startsWith(string $haystack, string|array $needles): bool
    {
        foreach ((array) $needles as $needle) {
            if ($needle !== '' && str_starts_with($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine if a string ends with one of the given substrings.
     *
     * @param string                   $haystack String to check
     * @param string|array<int, string> $needles  Suffix(es) to match
     */
    public static function endsWith(string $haystack, string|array $needles): bool
    {
        foreach ((array) $needles as $needle) {
            if ($needle !== '' && str_ends_with($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Extract text between two delimiters.
     */
    public static function between(string $subject, string $from, string $to): string
    {
        if ($from === '' || $to === '') {
            return $subject;
        }

        $startPos = mb_strpos($subject, $from, 0, 'UTF-8');
        if ($startPos === false) {
            return $subject;
        }

        $startPos += mb_strlen($from, 'UTF-8');
        $endPos = mb_strpos($subject, $to, $startPos, 'UTF-8');
        if ($endPos === false) {
            return $subject;
        }

        return mb_substr($subject, $startPos, $endPos - $startPos, 'UTF-8');
    }

    /**
     * Replace the first occurrence of a substring.
     */
    public static function replaceFirst(string $search, string $replace, string $subject): string
    {
        $pos = strpos($subject, $search);
        if ($pos === false) {
            return $subject;
        }

        return substr_replace($subject, $replace, $pos, strlen($search));
    }

    /**
     * Replace the last occurrence of a substring.
     */
    public static function replaceLast(string $search, string $replace, string $subject): string
    {
        $pos = strrpos($subject, $search);
        if ($pos === false) {
            return $subject;
        }

        return substr_replace($subject, $replace, $pos, strlen($search));
    }

    /**
     * Count the number of words in a string.
     */
    public static function wordCount(string $string): int
    {
        // Unicode-safe: matches word characters including non-Latin scripts
        preg_match_all('/[\p{L}\p{N}]+/u', $string, $matches);

        return count($matches[0]);
    }

    /**
     * Get the string length in characters (UTF-8).
     */
    public static function length(string $value): int
    {
        return mb_strlen($value, 'UTF-8');
    }

    /**
     * Check if a string is a valid email address.
     */
    public static function isEmail(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Check if a string is a valid URL.
     *
     * @param list<string> $schemes
     */
    public static function isUrl(string $value, array $schemes = []): bool
    {
        return filter_var($value, FILTER_VALIDATE_URL) !== false
            && ($schemes === [] || in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), array_map('strtolower', $schemes), true));
    }

    /**
     * Validate an IP address using PHP's IP validation flags.
     *
     * @param string $value Address to validate.
     * @param int $flags FILTER_FLAG_* options for FILTER_VALIDATE_IP (FILTER_NULL_ON_FAILURE
     *                   changes nothing: a failure is false either way).
     * @return bool Whether the address passes all requested checks.
     */
    public static function isIp(string $value, int $flags = 0): bool
    {
        return is_string(filter_var($value, FILTER_VALIDATE_IP, $flags));
    }

    /**
     * Check if a string is valid JSON.
     */
    public static function isJson(string $value): bool
    {
        if (function_exists('json_validate')) {
            return json_validate($value);
        }

        json_decode($value);

        return json_last_error() === JSON_ERROR_NONE;
    }

    /**
     * Check if a string is a valid hex color code.
     */
    public static function isHexColor(string $value): bool
    {
        return (bool) preg_match('/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})\z/', $value);
    }

    /**
     * Convert the string to ASCII, removing non-ASCII characters.
     */
    public static function ascii(string $value): string
    {
        if (extension_loaded('intl')) {
            return (string) transliterator_transliterate('Any-Latin; Latin-ASCII', $value);
        }

        return (string) preg_replace('/[^\x20-\x7E]/', '', $value);
    }

    /**
     * Mask a portion of a string with a repeated character.
     */
    public static function mask(string $string, string $character, int $index, ?int $length = null, ?int $maskLength = null): string
    {
        $strLen = mb_strlen($string, 'UTF-8');

        if ($index < 0) {
            $index = max(0, $strLen + $index);
        }

        $length ??= $strLen - $index;
        $segment = mb_substr($string, $index, $length, 'UTF-8');

        return mb_substr($string, 0, $index, 'UTF-8')
            . str_repeat($character, $maskLength === null ? mb_strlen($segment, 'UTF-8') : max(0, $maskLength))
            . mb_substr($string, $index + $length, null, 'UTF-8');
    }

    /**
     * Truncate to at most $bytes bytes including $end, never inside a UTF-8 sequence.
     * For byte-limited columns (VARCHAR in a single-byte charset, TINYTEXT = 255 bytes).
     * When $end alone does not fit, the value is cut without it.
     *
     * @throws \InvalidArgumentException when $bytes is negative
     */
    public static function limitBytes(string $value, int $bytes, string $end = '...'): string
    {
        if ($bytes < 0) {
            throw new \InvalidArgumentException('limitBytes(): $bytes must not be negative, got ' . $bytes);
        }

        if (strlen($value) <= $bytes) {
            return $value;
        }

        if ($bytes < strlen($end)) {
            return mb_strcut($value, 0, $bytes, 'UTF-8'); // $end alone does not fit: cut without it
        }

        return mb_strcut($value, 0, $bytes - strlen($end), 'UTF-8') . $end;
    }

    /**
     * Prefix a spreadsheet formula cell with "'": a cell that starts with a tab, CR or LF, or
     * whose first character after any leading ASCII whitespace is "=", "+", "-" or "@" (a
     * spreadsheet may trim the cell before reading it). A genuine negative number, one that
     * starts with "-" and is numeric, is left alone.
     */
    public static function escapeCsvCell(string $value): string
    {
        return preg_match('/\A(?:[\t\r\n]|\s*[=+@-])/', $value) === 1 && !($value[0] === '-' && is_numeric($value))
            ? "'" . $value
            : $value;
    }

    public static function isHttpUrl(string $value): bool
    {
        return self::isUrl($value, ['http', 'https']);
    }

    /**
     * Truncate HTML to at most $limit visible characters while keeping open tags balanced.
     *
     * Scripts, styles, comments and declarations count for nothing. A comment that never
     * closes runs to the end, as in HTML. A character reference counts as the characters
     * an HTML parser reads it as ("&fjlig;" is two, "&#128;" one euro sign, an unknown
     * "&bogus;" its seven); a cut inside one keeps the escaped characters that fit. Invalid
     * UTF-8 is replaced first (mb_scrub()), so it cannot stop the truncation.
     *
     * @throws \UnexpectedValueException If PCRE cannot scan the fragment, with its error code
     */
    public static function limitHtml(string $value, int $limit = 100, string $end = '...'): string
    {
        if ($limit <= 0) {
            return '';
        }
        /** @var string $value mb_scrub() returns a string on all supported PHP versions. */
        $value = mb_scrub($value, 'UTF-8');
        $output = '';
        $open = [];
        $counts = [];
        $cut = null;
        foreach (self::htmlTokens($value) as [$source, $visible, $tag]) {
            if ($visible === null) {
                if ($cut === null) {
                    self::trackHtmlTag($open, $counts, $tag);
                    $output .= $source;
                }
                continue;
            }
            if ($cut !== null) {
                return $cut;
            }
            $length = mb_strlen($visible, 'UTF-8');
            if ($length > $limit) {
                $kept = mb_substr($visible, 0, $limit, 'UTF-8');
                // Escape partial references and literal CDATA before adding the suffix.
                $output .= ($source !== $visible || $source[0] === '&') ? HtmlBuilder::escape($kept) : $kept;
            } else {
                $output .= $source;
            }
            $limit -= $length;
            if ($limit <= 0) {
                $cut = self::closeHtmlTags($output . $end, $open);
                if ($limit < 0) {
                    return $cut;
                }
            }
        }

        return $value;
    }

    /**
     * Truncate HTML to a maximum number of visible words while keeping open tags balanced.
     *
     * Block tags and whitespace references separate words. Comments, scripts and styles do
     * not contribute visible text. Above MAX_HTML_TAGS, return escaped plain text
     * with the same word boundaries. Neither limiter sanitizes HTML.
     *
     * @throws \UnexpectedValueException If PCRE cannot scan the fragment, with its error code
     */
    public static function limitHtmlWords(string $value, int $words = 80, string $end = '…'): string
    {
        if ($words <= 0 || $value === '') {
            return '';
        }
        /** @var string $value mb_scrub() returns a string on all supported PHP versions. */
        $value = mb_scrub($value, 'UTF-8');
        $plain = substr_count($value, '<') > self::MAX_HTML_TAGS;
        $open = [];
        $counts = [];
        $output = '';
        $inWord = false;
        $pending = false;

        foreach (self::htmlTokens($value) as [$source, $visible, $tag]) {
            if ($visible === null) {
                if (in_array(ltrim($tag, '/'), self::BLOCK_TAGS, true)) {
                    $inWord = false;
                }
                if ($plain) {
                    continue;
                }
                // Keep closing tags at the end of the last word, but leave the next
                // opening tag out of the cut. If no word follows, return the original.
                if ($words === 0 && !$inWord && !str_starts_with($tag, '/')) {
                    $pending = true;
                }
                if (!$pending) {
                    self::trackHtmlTag($open, $counts, $tag);
                    $output .= $source;
                }
                continue;
            }
            if (preg_match('/^\s++$/uD', $visible)) {
                $inWord = false;
                if ($words === 0) {
                    $pending = true;
                } elseif (!$plain) {
                    $output .= $source;
                }
                continue;
            }
            if (!$inWord) {
                if ($words === 0) {
                    return $plain
                        ? HtmlBuilder::escape($output) . $end
                        : self::closeHtmlTags($output . $end, $open);
                }
                if ($plain && $output !== '') {
                    $output .= ' ';
                }
                --$words;
                $inWord = true;
            }
            $output .= $plain ? $visible : $source;
        }

        return $plain ? HtmlBuilder::escape($output) : $value;
    }

    /**
     * Yield source, visible text (null for markup), and lowercase tag name with
     * a leading slash for end tags. Read references only in text, never in tags.
     *
     * @return \Generator<int, array{0: string, 1: ?string, 2: string}>
     */
    private static function htmlTokens(string $value): \Generator
    {
        // Possessive runs stop at the next "<" if a tag never closes.
        $attributes = <<<'REGEX'
            (?:[^<>"']++|"[^"]*+"|'[^']*+')*+>
            REGEX;
        $markup = '~<!---?>|<!--|<!\[CDATA\[|<![A-Za-z][^>]*+(?:>|\z)|<(/?[A-Za-z][A-Za-z0-9:-]*+)'
            . $attributes . '~A';
        $textareaEnd = '~<(/textarea)(?=[\t\n\f\r />])' . $attributes . '~Ai';
        $offset = 0;
        $contexts = [];
        $textarea = false;
        while ($offset < strlen($value)) {
            $match = self::htmlScan($textarea ? $textareaEnd : $markup, $value, $offset);
            if ($match === []) {
                yield self::htmlTextToken($value, $offset);
                continue;
            }

            $source = $match[0][0];
            $offset += strlen($source);
            $foreign = in_array(end($contexts), ['svg', 'math'], true);
            if ($source === '<![CDATA[' && $foreign) {
                yield from self::htmlCdata($value, $offset);
                continue;
            }

            $tag = self::htmlTagName(strtolower($match[1][0] ?? ''), $source, $contexts);
            $textarea = $tag === 'textarea' && !$foreign;
            // Scan to the terminator separately so long comments need no backtracking.
            $terminator = match (true) {
                $source === '<!--' => '~--!?>~',
                $source === '<![CDATA[' => '~>~',
                $tag === 'style', $tag === 'script' => '~</' . $tag . '(?=[\t\n\f\r />])' . $attributes . '~i',
                default => null,
            };
            if ($terminator !== null) {
                $source .= self::htmlThrough($terminator, $value, $offset);
                $tag = '';
            }
            yield [$source, null, $tag];
        }
    }

    /** @return array{0: string, 1: string, 2: string} */
    private static function htmlTextToken(string $value, int &$offset): array
    {
        $pattern = '~&(?:#[0-9]++|#[xX][0-9a-fA-F]++|[A-Za-z][A-Za-z0-9]*+);?|\s++|[^<&\s]++|[<&]~u';
        $token = self::htmlScan($pattern, $value, $offset)[0][0];
        $offset += strlen($token);
        if ($token[0] === '&' && $token !== '&') {
            [$source, $visible] = self::htmlReference($token, $offset);
            return [$source, $visible, ''];
        }

        return [$token, $token, ''];
    }

    private static function htmlThrough(string $terminator, string $value, int &$offset): string
    {
        $close = self::htmlScan($terminator, $value, $offset);
        $start = $offset;
        $offset = $close === [] ? strlen($value) : $close[0][1] + strlen($close[0][0]);

        return substr($value, $start, $offset - $start);
    }

    /** @return array<int, array{0: string, 1: int}> */
    private static function htmlScan(string $pattern, string $value, int $offset): array
    {
        if (preg_match($pattern, $value, $matches, PREG_OFFSET_CAPTURE, $offset) === false) {
            throw new \UnexpectedValueException('HTML tokenization failed: ' . preg_last_error_msg(), preg_last_error());
        }

        return $matches;
    }

    /**
     * CDATA contains literal text. Escape it when emitting a truncated fragment
     * without its delimiters. Uncut fragments retain the original section.
     *
     * @return \Generator<int, array{0: string, 1: string, 2: string}>
     */
    private static function htmlCdata(string $value, int &$offset): \Generator
    {
        $end = strpos($value, ']]>', $offset);
        $body = substr($value, $offset, ($end === false ? strlen($value) : $end) - $offset);
        $offset = $end === false ? strlen($value) : $end + 3;
        $position = 0;
        while ($position < strlen($body)) {
            $text = self::htmlScan('~\s++|\S++~u', $body, $position)[0][0];
            $position += strlen($text);
            yield [HtmlBuilder::escape($text), $text, ''];
        }
    }

    /**
     * A complete name wins over a legacy prefix. Only these HTML5 names may
     * omit the semicolon in text (https://html.spec.whatwg.org/entities.json).
     *
     * @return array{0: string, 1: string}
     */
    private static function htmlReference(string $source, int &$offset): array
    {
        if ($source[1] === '#') {
            $reference = rtrim($source, ';') . ';';

            return [$reference, self::numericReference($reference)];
        }
        $text = html_entity_decode($source, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($text !== $source) {
            return [$source, $text];
        }
        $legacy = <<<'REGEX'
            ~^&(
                AElig|AMP|Aacute|Acirc|Agrave|Aring|Atilde|Auml|COPY|Ccedil|ETH|Eacute|Ecirc|Egrave|Euml|
                GT|Iacute|Icirc|Igrave|Iuml|LT|Ntilde|Oacute|Ocirc|Ograve|Oslash|Otilde|Ouml|QUOT|REG|
                THORN|Uacute|Ucirc|Ugrave|Uuml|Yacute|aacute|acirc|acute|aelig|agrave|amp|aring|atilde|
                auml|brvbar|ccedil|cedil|cent|copy|curren|deg|divide|eacute|ecirc|egrave|eth|euml|
                frac12|frac14|frac34|gt|iacute|icirc|iexcl|igrave|iquest|iuml|laquo|lt|macr|micro|
                middot|nbsp|not|ntilde|oacute|ocirc|ograve|ordf|ordm|oslash|otilde|ouml|para|plusmn|
                pound|quot|raquo|reg|sect|shy|sup1|sup2|sup3|szlig|thorn|times|uacute|ucirc|ugrave|
                uml|uuml|yacute|yen|yuml
            )~x
            REGEX;
        if (preg_match($legacy, $source, $prefix)) {
            // Leave the unmatched tail for the next token (e.g. "ersand;" in "&ampersand;").
            $offset -= strlen($source) - strlen($prefix[0]);
            $source = $prefix[0] . ';';
            $text = html_entity_decode($source, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return [$source, $text];
    }

    // PHP leaves some numeric references literal, including CR and C1 controls.
    private static function numericReference(string $reference): string
    {
        $hex = strtolower($reference[2]) === 'x';
        $digits = ltrim(substr($reference, $hex ? 3 : 2, -1), '0');
        $code = strlen($digits) > 8 ? 0x110000 : (int) ($hex ? hexdec($digits) : $digits);
        $code = self::C1_REFERENCES[$code] ?? $code;
        if ($code === 0 || $code > 0x10FFFF || ($code >= 0xD800 && $code <= 0xDFFF)) {
            $code = 0xFFFD;
        }

        return mb_chr($code, 'UTF-8');
    }

    /** @param list<string> $open */
    private static function closeHtmlTags(string $output, array $open): string
    {
        foreach (array_reverse($open) as $name) {
            $output .= '</' . $name . '>';
        }

        return $output;
    }

    /**
     * Only foreign elements honor a closing slash. Track namespace changes
     * separately so nested HTML tags never require a scan of the open tags.
     *
     * @param list<string> $contexts
     */
    private static function htmlTagName(string $tag, string $source, array &$contexts): string
    {
        if (str_starts_with($tag, '/')) {
            if (end($contexts) === substr($tag, 1)) {
                array_pop($contexts);
            }
            return $tag;
        }
        $root = $tag === 'svg' || $tag === 'math';
        $foreign = $root || in_array(end($contexts), ['svg', 'math'], true);
        if ($foreign && str_ends_with($source, '/>') && self::hasClosingSlash($source)) {
            return '';
        }
        if ($root || ($foreign && in_array($tag, ['foreignobject', 'desc', 'title', 'mi', 'mo', 'mn', 'ms', 'mtext'], true))) {
            $contexts[] = $tag;
        }

        return $tag;
    }

    /**
     * @param list<string> $open
     * @param array<string, int> $counts Number of open elements of each name
     */
    private static function trackHtmlTag(array &$open, array &$counts, string $tag): void
    {
        if (!str_starts_with($tag, '/')) {
            if ($tag !== '' && !in_array($tag, self::VOID_TAGS, true)) {
                $open[] = $tag;
                $counts[$tag] = ($counts[$tag] ?? 0) + 1;
            }
            return;
        }

        $name = substr($tag, 1);
        if (!isset($counts[$name])) {
            return;
        }

        // A parent close also ends implicit children, e.g. </ul> closes its last <li>.
        while (($top = array_pop($open)) !== null) {
            if (--$counts[$top] === 0) {
                unset($counts[$top]);
            }
            if ($top === $name) {
                break;
            }
        }
    }

    // The tag ends in "/>". Only an unquoted attribute value can consume that slash.
    private static function hasClosingSlash(string $tag): bool
    {
        $whitespace = " \t\n\r\v\f";
        $inner = substr($tag, 1, -1);
        $length = strlen($inner);
        $i = strcspn($inner, $whitespace . '/');
        while ($i < $length) {
            $i += strspn($inner, $whitespace . '/', $i);
            if ($i === $length) {
                return true;
            }
            // Skip the attribute name, then any value.
            $i += max(1, strcspn($inner, $whitespace . '/=', $i));
            $i += strspn($inner, $whitespace, $i);
            if ($i === $length || $inner[$i] !== '=') {
                continue;
            }
            ++$i;
            $i += strspn($inner, $whitespace, $i);
            if ($inner[$i] === '"' || $inner[$i] === "'") {
                $close = strpos($inner, $inner[$i], $i + 1);
                $i = $close === false ? $length : $close + 1;
            } else {
                $i += strcspn($inner, $whitespace, $i);
            }
        }

        return false;
    }
}
