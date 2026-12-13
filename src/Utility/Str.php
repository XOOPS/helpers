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
     * Comments and declarations (a doctype) are kept and count for nothing; one that never
     * closes runs to the end, as in HTML. A character reference counts as the characters
     * an HTML parser reads it as ("&fjlig;" is two, "&#128;" one euro sign, an unknown
     * "&bogus;" its seven); a cut inside one keeps the escaped characters that fit. Invalid
     * UTF-8 is replaced first (mb_scrub()), so it cannot stop the truncation.
     */
    public static function limitHtml(string $value, int $limit = 100, string $end = '...'): string
    {
        if ($limit <= 0) {
            return '';
        }
        $value = mb_scrub($value, 'UTF-8');
        // An unquoted run stops at "<", so a tag that never closes is given up at the next one.
        // A comment ends at "-->" or "--!>" ("<!-->" and "<!--->" are empty ones), as in HTML.
        $pattern = '~<!--(?:-?>|.*?(?:--!?>|\z))|<![A-Za-z][^>]*+(?:>|\z)|</?[A-Za-z](?:"[^"]*+"|\'[^\']*+\'|[^\'"<>])*+>|&(?:\#[0-9]+|\#x[0-9a-f]+|[a-z][a-z0-9]*);|[^<&]+|[<&]~isu';
        if (!preg_match_all($pattern, $value, $matches)) {
            return $value;
        }
        $output = '';
        $open = [];
        $cut = null;
        foreach ($matches[0] as $token) {
            if (str_starts_with($token, '<!')) {
                // A comment or a declaration: no visible text.
                $output .= $token;
                continue;
            }
            if (preg_match('~^<(/?)([a-z][a-z0-9:-]*)\b~i', $token, $tag)) {
                $name = strtolower($tag[2]);
                if ($tag[1] === '/') {
                    if (end($open) === $name) {
                        array_pop($open);
                    }
                } elseif (!self::isEmptyHtmlElement($token)) {
                    $open[] = $name;
                }
                $output .= $token;
                continue;
            }
            if ($cut !== null) {
                return $cut;
            }
            $reference = $token[0] === '&' && $token !== '&';
            $visible = $reference ? (self::referenceText($token) ?? $token) : $token;
            $length = mb_strlen($visible, 'UTF-8');
            if ($length > $limit) {
                // Escaped, so the part of a reference kept cannot form another one.
                $kept = mb_substr($visible, 0, $limit, 'UTF-8');
                $output .= $reference ? htmlspecialchars($kept, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8') : $kept;
            } else {
                $output .= $token;
            }
            $limit -= $length;
            if ($limit <= 0) {
                $cut = $output . $end;
                foreach (array_reverse($open) as $name) {
                    $cut .= '</' . $name . '>';
                }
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
     * Preserves HTML entities, void/self-closing elements, comments, and quoted attribute
     * values containing `>`. Block-level tags act as word boundaries so adjacent blocks
     * (e.g. `<p>One</p><p>Two</p>`) count as separate words, and so does a character
     * reference that stands for whitespace (`&nbsp;`, `&#32;`, `&emsp;`), which is kept as
     * written. Invalid UTF-8 is replaced first (mb_scrub()). If the input exceeds
     * MAX_HTML_TAGS tags, falls back to escaped plain-text word truncation.
     *
     * @param string $value Source HTML fragment
     * @param int    $words Maximum visible words to keep (<= 0 returns '')
     * @param string $end   Suffix appended when truncation occurs (default '…')
     */
    public static function limitHtmlWords(string $value, int $words = 80, string $end = '…'): string
    {
        if ($words <= 0 || $value === '') {
            return '';
        }
        $value = mb_scrub($value, 'UTF-8');

        if (substr_count($value, '<') > self::MAX_HTML_TAGS) {
            $spaced = preg_replace_callback(
                '#</?([a-z][a-z0-9-]*+)(?:[^<>"\']++|"[^"]*+"|\'[^\']*+\')*+>#i',
                static fn(array $tag): string => in_array(strtolower($tag[1]), self::BLOCK_TAGS, true) ? ' ' : $tag[0],
                $value,
            );
            $plain = strip_tags($spaced ?? $value);
            $plain = mb_scrub(html_entity_decode($plain, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8'), 'UTF-8');
            $plainWords = preg_split('/\s+/u', trim($plain), -1, PREG_SPLIT_NO_EMPTY);
            if ($plainWords === false || count($plainWords) <= $words) {
                return HtmlBuilder::escape(trim((string) preg_replace('/\s+/u', ' ', $plain)));
            }

            return HtmlBuilder::escape(implode(' ', array_slice($plainWords, 0, $words))) . $end;
        }

        // Possessive: a tag-like fragment that never closes fails at once instead of backtracking.
        $tokenPattern = '/(<!--(?:-?>|[\s\S]*?(?:--!?>|\z))|<![A-Za-z][^>]*+(?:>|\z)|<\/?[A-Za-z][A-Za-z0-9:-]*+(?:[^<>"\']++|"[^"]*+"|\'[^\']*+\')*+>)/';
        $parts = preg_split($tokenPattern, $value, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $value;
        }

        $openTags = [];
        $output = '';
        $pending = '';
        $wordCount = 0;
        $truncated = false;
        $inWord = false;

        foreach ($parts as $idx => $part) {
            if ($part === '') {
                continue;
            }

            if (1 === $idx % 2) {
                // HTML tag, comment, or declaration. Markup inside a word that is still being
                // written belongs to that word, even the last one allowed.
                if (str_starts_with($part, '<!')) {
                    if ($wordCount < $words || $inWord) {
                        $output .= $part;
                    } else {
                        $pending .= $part;
                    }
                    continue;
                }

                $isClosing = preg_match('/^<\s*\/\s*([A-Za-z][A-Za-z0-9:-]*)\s*>$/', $part, $closeMatch) === 1;
                $isOpening = !$isClosing && preg_match('/^<\s*([A-Za-z][A-Za-z0-9:-]*)/', $part, $openMatch) === 1;

                if ($isClosing) {
                    $tagName = strtolower($closeMatch[1]);
                    if (in_array($tagName, self::BLOCK_TAGS, true)) {
                        $inWord = false;
                    }
                    // If we already reached $words and buffered a new opening tag, don't emit; otherwise close cleanly
                    if ($pending === '') {
                        if (end($openTags) === $tagName) {
                            array_pop($openTags);
                        } else {
                            $pos = array_search($tagName, array_reverse($openTags, true), true);
                            if ($pos !== false) {
                                unset($openTags[$pos]);
                            }
                        }
                        $output .= $part;
                    } else {
                        $pending .= $part;
                    }
                } elseif ($isOpening) {
                    $tagName = strtolower($openMatch[1]);
                    if (in_array($tagName, self::BLOCK_TAGS, true) || $tagName === 'br' || $tagName === 'hr') {
                        $inWord = false;
                    }
                    if ($wordCount >= $words && !$inWord) {
                        // Do not emit an opening tag past the word budget until we know no further word causes truncation
                        $pending .= $part;
                    } else {
                        if (!self::isEmptyHtmlElement($part)) {
                            $openTags[] = $tagName;
                        }
                        $output .= $part;
                    }
                } else {
                    if ($wordCount < $words || $inWord) {
                        $output .= $part;
                    } else {
                        $pending .= $part;
                    }
                }

                continue;
            }

            // Text segment: split into whitespace runs and character references; a reference is
            // a separator when it stands for whitespace, and part of its word otherwise.
            $segments = preg_split('/(\s+|&(?:#[0-9]++|#x[0-9a-f]++|[a-z][a-z0-9]*+);)/iu', $part, -1, PREG_SPLIT_DELIM_CAPTURE);
            if ($segments === false) {
                $output .= $part;
                continue;
            }

            foreach ($segments as $sIdx => $seg) {
                if ($seg === '') {
                    continue;
                }

                if (1 === $sIdx % 2 && ($seg[0] !== '&'
                    || preg_match('/^[\t\n\f\r \p{Z}]+$/u', self::referenceText($seg) ?? '') === 1)) {
                    // Whitespace / nbsp separator
                    $inWord = false;
                    if ($wordCount < $words) {
                        $output .= $seg;
                    } else {
                        $pending .= $seg;
                    }
                    continue;
                }

                if (!$inWord) {
                    if ($wordCount >= $words) {
                        $truncated = true;
                        break 2;
                    }
                    ++$wordCount;
                    $inWord = true;
                }

                $output .= $seg;
            }
        }

        if (!$truncated) {
            return $value;
        }

        $output = rtrim($output);
        $output .= $end;

        foreach (array_reverse($openTags) as $tag) {
            $output .= '</' . $tag . '>';
        }

        return $output;
    }

    /**
     * The text a character reference ("&amp;", "&#13;", "&#x80;") stands for as an HTML5
     * parser reads it, or null for an unknown name. html_entity_decode() leaves the numeric
     * references it rejects (a carriage return, the windows-1252 range, no character) as
     * written, so those are read here.
     */
    private static function referenceText(string $reference): ?string
    {
        if ($reference[1] !== '#') {
            $text = html_entity_decode($reference, ENT_QUOTES | ENT_HTML5, 'UTF-8');

            return $text === $reference ? null : $text;
        }
        $hex = strtolower($reference[2]) === 'x';
        $digits = ltrim(substr($reference, $hex ? 3 : 2, -1), '0');
        $code = strlen($digits) > 8 ? 0x110000 : (int) ($hex ? hexdec($digits) : $digits);
        $code = self::C1_REFERENCES[$code] ?? $code;
        if ($code === 0 || $code > 0x10FFFF || ($code >= 0xD800 && $code <= 0xDFFF)) {
            $code = 0xFFFD;
        }

        return mb_chr($code, 'UTF-8');
    }

    /**
     * Whether an opening tag leaves nothing open: a void element, or a tag that ends in a
     * self-closing "/". As in the HTML tokenizer, a "/" inside an unquoted attribute value
     * belongs to the value, so `<a href=/docs/>` is an open tag.
     */
    private static function isEmptyHtmlElement(string $tag): bool
    {
        $whitespace = " \t\n\r\v\f";
        $inner = substr($tag, 1, -1);
        $length = strlen($inner);
        $i = strcspn($inner, $whitespace . '/');
        $name = strtolower(substr($inner, 0, $i));
        $selfClosing = false;

        while ($i < $length) {
            $char = $inner[$i];
            if (str_contains($whitespace, $char)) {
                ++$i;
                continue;
            }
            if ($char === '/') {
                $selfClosing = true;
                ++$i;
                continue;
            }
            // An attribute name, then optionally "=" and a quoted or unquoted value.
            $selfClosing = false;
            $i += max(1, strcspn($inner, $whitespace . '/=', $i));
            $i += strspn($inner, $whitespace, $i);
            if ($i < $length && $inner[$i] === '=') {
                ++$i;
                $i += strspn($inner, $whitespace, $i);
                if ($i < $length && ($inner[$i] === '"' || $inner[$i] === "'")) {
                    $close = strpos($inner, $inner[$i], $i + 1);
                    $i = $close === false ? $length : $close + 1;
                } else {
                    $i += strcspn($inner, $whitespace, $i);
                }
            }
        }

        return $selfClosing || in_array($name, self::VOID_TAGS, true);
    }
}
