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

use stdClass;

/**
 * Data conversion helpers.
 *
 * Provides conversions between arrays, objects, and
 * query string representations.
 */
final class Data
{
    /** toCsv(): start with a UTF-8 byte-order mark. */
    public const CSV_BOM = 1;
    /** toCsv(): pass every cell through Str::escapeCsvCell(). */
    public const CSV_ESCAPE_FORMULAS = 2;

    /**
     * Recursively convert a value to an associative array.
     *
     * @return array<string, mixed>|mixed
     */
    public static function toArray(mixed $value): mixed
    {
        if (is_array($value)) {
            $result = [];

            foreach ($value as $k => $v) {
                $result[$k] = self::toArray($v);
            }

            return $result;
        }

        if (is_object($value)) {
            $result = [];

            foreach (get_object_vars($value) as $k => $v) {
                $result[$k] = self::toArray($v);
            }

            return $result;
        }

        return $value;
    }

    /**
     * Recursively convert a value to a stdClass object.
     */
    public static function toObject(mixed $value): object
    {
        if (is_object($value)) {
            return $value;
        }

        if (!is_array($value)) {
            return (object) ['value' => $value];
        }

        $obj = new stdClass();

        foreach ($value as $k => $v) {
            $obj->{$k} = is_array($v) ? self::toObject($v) : $v;
        }

        return $obj;
    }

    /**
     * Build an RFC 3986 query string from an associative array.
     *
     * @param array<array-key, mixed> $data      Query parameters
     * @param string                  $separator Argument separator (default '&'; pass '&amp;' for raw HTML attributes)
     *
     * @throws \InvalidArgumentException When $separator is empty
     */
    public static function toQueryString(array $data, string $separator = '&'): string
    {
        if ($separator === '') {
            throw new \InvalidArgumentException('Query string separator must not be empty.');
        }

        return http_build_query($data, '', $separator, PHP_QUERY_RFC3986);
    }

    /**
     * Parse a query string into an associative array.
     *
     * A string holding a raw NUL byte is not a query string and gives an empty array;
     * parse_str() cut it at the NUL up to PHP 8.5 and throws as of 8.6. An encoded
     * one (%00) is decoded like any other byte.
     *
     * @return array<string, string>
     */
    public static function fromQueryString(string $queryString): array
    {
        $result = [];
        if (str_contains($queryString, "\0")) {
            return $result;
        }
        parse_str($queryString, $result);

        return $result;
    }

    /**
     * Write rows as CSV text for a spreadsheet download.
     *
     * RFC 4180 quoting (fputcsv() with no escape character, so a trailing backslash or a
     * quoted newline survives); each row ends in "\n", not RFC 4180's "\r\n". Cells are
     * written as they are, so the text round-trips for data interchange, except a row that
     * is one empty cell: it is written as an empty line, which fgetcsv() reads as [null].
     * For a file a person opens in a spreadsheet, pass CSV_ESCAPE_FORMULAS:
     * every cell, the heading row included, then passes through Str::escapeCsvCell(), so a
     * value a spreadsheet would run as a formula gets a leading quote (a negative number
     * keeps its sign). CSV_BOM starts the text with a UTF-8 byte-order mark (Excel then reads
     * UTF-8). A heading row is just the first row.
     *
     * @param iterable<array<array-key, mixed>> $rows Each cell a scalar, null or Stringable
     * @param int $flags CSV_BOM and/or CSV_ESCAPE_FORMULAS
     *
     * @throws \InvalidArgumentException for a cell that is not a scalar, null or Stringable,
     *                                   or an unknown flag bit
     * @throws \RuntimeException         when a temporary stream cannot be opened, written
     *                                   or read back in full
     */
    public static function toCsv(iterable $rows, int $flags = 0): string
    {
        if (($flags & ~(self::CSV_BOM | self::CSV_ESCAPE_FORMULAS)) !== 0) {
            throw new \InvalidArgumentException('Unknown toCsv() flag: ' . $flags);
        }

        $bom = ($flags & self::CSV_BOM) !== 0;
        $escapeFormulas = ($flags & self::CSV_ESCAPE_FORMULAS) !== 0;

        // One row at a time, each checked by its length (a write cut short still reports the
        // bytes it wrote): in memory up to 2 MB, then in a temporary file the text is copied
        // to (checked too: php://temp does not check that copy), so memory stays about the
        // size of the text. A row that cannot be written in full (a full disk, no usable
        // temporary folder) throws instead of truncating the text.
        $stream = self::quietly(static fn () => fopen('php://memory', 'w+b'));

        if ($stream === false) {
            throw new \RuntimeException('Cannot open a memory stream.');
        }

        try {
            $written = 0;

            if ($bom) {
                $written = self::quietly(static fn (): int|false => fwrite($stream, "\xEF\xBB\xBF"));

                if ($written !== 3) {
                    throw new \RuntimeException('Cannot write a CSV row.');
                }
            }

            $inFile = false;

            foreach ($rows as $row) {
                $cells = [];

                foreach ($row as $cell) {
                    if ($cell !== null && !is_scalar($cell) && !$cell instanceof \Stringable) {
                        throw new \InvalidArgumentException('A CSV cell is a scalar, null or Stringable.');
                    }

                    $value = is_bool($cell) ? ($cell ? '1' : '0') : (string) $cell;
                    $cells[] = $escapeFormulas ? Str::escapeCsvCell($value) : $value;
                }

                $length = self::csvLineLength($cells);

                if (!$inFile && $written + $length > 2097152) {
                    $file = function_exists('tmpfile') ? self::quietly(static fn () => tmpfile()) : false;

                    if ($file === false) {
                        throw new \RuntimeException('Cannot write a CSV row.');
                    }

                    $memory = $stream;
                    $stream = $file;
                    $inFile = true;

                    try {
                        // At most 2 MB: the text so far, written to the file and checked.
                        $prefix = self::quietly(static fn (): string|false => rewind($memory) ? stream_get_contents($memory) : false);
                        $copied = $prefix === false ? false : self::quietly(static fn (): int|false => fwrite($file, $prefix));
                    } finally {
                        // Not held until the text is read back.
                        unset($prefix);
                        fclose($memory);
                    }

                    if ($copied !== $written) {
                        throw new \RuntimeException('Cannot write a CSV row.');
                    }
                }

                $file = $stream;

                if (self::quietly(static fn (): int|false => fputcsv($file, $cells, ',', '"', '')) !== $length) {
                    throw new \RuntimeException('Cannot write a CSV row.');
                }

                $written += $length;
            }

            $text = $stream;
            $csv = self::quietly(static fn (): string|false => rewind($text) ? stream_get_contents($text) : false);

            if ($csv === false || strlen($csv) !== $written) {
                throw new \RuntimeException('Cannot read the CSV text back.');
            }

            return $csv;
        } finally {
            fclose($stream);
        }
    }

    /**
     * The length of the line fputcsv() writes for $cells with ',', '"' and no escape
     * character: a cell holding the delimiter, a quote, "\n", "\r", "\t" or a space is
     * quoted, with each quote doubled; the cells are joined by ',' and end in "\n".
     *
     * @param list<string> $cells
     */
    private static function csvLineLength(array $cells): int
    {
        $length = max(count($cells), 1);

        foreach ($cells as $cell) {
            $length += strlen($cell);

            if (strcspn($cell, ",\"\n\r\t ") !== strlen($cell)) {
                $length += 2 + substr_count($cell, '"');
            }
        }

        return $length;
    }

    /**
     * Run $call with every warning held back: a stream that fails is this method's
     * exception, not a warning to the caller's error handler.
     *
     * @template T
     *
     * @param \Closure(): T $call
     *
     * @return T
     */
    private static function quietly(\Closure $call): mixed
    {
        set_error_handler(static fn (): bool => true);
        try {
            return $call();
        } finally {
            restore_error_handler();
        }
    }
}
