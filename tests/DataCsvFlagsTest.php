<?php

declare(strict_types=1);

namespace Xoops\Helpers\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Utility\Data;

/**
 * Data::toCsv(iterable $rows, int $flags = 0) with CSV_BOM and
 * CSV_ESCAPE_FORMULAS instead of two booleans.
 *
 * @category  Test
 * @package   Helpers
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversClass(Data::class)]
final class DataCsvFlagsTest extends TestCase
{
    private const ROWS = [['name', 'total'], ['=SUM(A1)', '-5'], ['a "q"', null]];

    #[Test]
    public function cellsAreRawByDefault(): void
    {
        self::assertSame("name,total\n=SUM(A1),-5\n\"a \"\"q\"\"\",\n", Data::toCsv(self::ROWS));
    }

    #[Test]
    public function theFlagsAddTheBomAndTheFormulaGuard(): void
    {
        self::assertSame("\xEF\xBB\xBFname,total\n", Data::toCsv([['name', 'total']], Data::CSV_BOM));
        self::assertSame("'=SUM(A1),-5\n", Data::toCsv([['=SUM(A1)', '-5']], Data::CSV_ESCAPE_FORMULAS));
        self::assertSame(
            "\xEF\xBB\xBF'=SUM(A1),-5\n",
            Data::toCsv([['=SUM(A1)', '-5']], Data::CSV_BOM | Data::CSV_ESCAPE_FORMULAS)
        );
    }

    #[Test]
    public function anUnknownFlagBitThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Data::toCsv(self::ROWS, 4);
    }

    #[Test]
    public function aCellThatIsNotScalarThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Data::toCsv([[['nested']]]);
    }

    /**
     * A memory stream that cannot be opened, a row write that fails (fputcsv() then returns
     * 0), one cut short (fputcsv() then reports the bytes it wrote), a read that comes back
     * short, or one that warns: the exception, also under an error handler that throws.
     */
    #[Test]
    #[\PHPUnit\Framework\Attributes\TestWith(['open'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['write'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['short'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['read'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['warning'])]
    public function csvTextThatCannotBeWrittenOrReadBackThrows(string $failure): void
    {
        $wrapper = new class () {
            /** @var resource|null */
            public $context;
            public static string $failure = '';
            private string $data = '';
            private bool $read = false;

            public function stream_open(string $path, string $mode, int $options, ?string &$opened): bool
            {
                // A refused open: fopen() warns and returns false.
                return self::$failure !== 'open';
            }

            public function stream_write(string $data): int
            {
                $kept = match (self::$failure) {
                    'write' => '',
                    // A stream with room for three bytes: PHP retries the rest, which fails.
                    'short' => substr($data, 0, max(0, 3 - strlen($this->data))),
                    default => $data,
                };
                $this->data .= $kept;

                return strlen($kept);
            }

            public function stream_truncate(int $size): bool
            {
                $this->data = substr($this->data, 0, $size);

                return true;
            }

            public function stream_read(int $count): string
            {
                if (self::$failure === 'warning') {
                    trigger_error('read failed', E_USER_WARNING);
                }
                // 'read': the first three bytes, then the end.
                $out = match (true) {
                    $this->read, self::$failure === 'warning' => '',
                    self::$failure === 'read' => substr($this->data, 0, 3),
                    default => $this->data,
                };
                $this->read = true;

                return $out;
            }

            public function stream_eof(): bool
            {
                return $this->read;
            }

            public function stream_seek(int $offset, int $whence): bool
            {
                $this->read = false;

                return true;
            }

            public function stream_tell(): int
            {
                return 0;
            }

            /** @return array<string, int> */
            public function stream_stat(): array
            {
                return [];
            }
        };
        $wrapper::$failure = $failure;
        stream_wrapper_unregister('php');
        stream_wrapper_register('php', $wrapper::class);
        set_error_handler(static function (int $severity, string $message): bool {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage(match ($failure) {
                'open' => 'Cannot open a memory stream.',
                'write', 'short' => 'Cannot write a CSV row.',
                default => 'Cannot read the CSV text back.',
            });
            Data::toCsv([['a', 'b'], ['c']]);
        } finally {
            restore_error_handler();
            stream_wrapper_restore('php');
        }
    }

    /** 10 MiB of rows under a 16 MiB memory limit: about the memory of the text itself. */
    #[Test]
    public function longCsvTextNeedsAboutTheMemoryOfTheText(): void
    {
        self::assertSame((string) (10240 * 1024), $this->longCsvInAChild(['memory_limit=16M']));
    }

    /** One 5 MiB row under a 24 MiB memory limit: a long row is not copied over and over. */
    #[Test]
    public function aLongCsvRowNeedsAboutTheMemoryOfTheRow(): void
    {
        self::assertSame((string) (5242880 + 1), $this->longCsvInAChild(['memory_limit=24M'], [], '[[str_repeat(\'a\', 5242880)]]'));
    }

    /** Past 2 MB without a usable temporary folder: an exception, never a truncated text. */
    #[Test]
    public function longCsvTextWithoutATemporaryFolderThrows(): void
    {
        $missing = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'missing-' . bin2hex(random_bytes(8));
        $output = $this->longCsvInAChild(['sys_temp_dir=' . $missing], ['TMPDIR' => $missing, 'TMP' => $missing, 'TEMP' => $missing]);
        self::assertSame('RuntimeException: Cannot write a CSV row.', $output);
    }

    /** Past 2 MB where tmpfile() is disabled: the documented exception, not an Error. */
    #[Test]
    public function longCsvTextWithoutTmpfileThrows(): void
    {
        self::assertSame('RuntimeException: Cannot write a CSV row.', $this->longCsvInAChild(['disable_functions=tmpfile']));
    }

    /**
     * toCsv() of $rows (PHP code; by default 10 MiB of rows) in a separate PHP; the length of
     * its text, or the exception and its message.
     *
     * @param list<string>          $ini
     * @param array<string, string> $env
     */
    private function longCsvInAChild(array $ini, array $env = [], string $rows = ''): string
    {
        if (!function_exists('proc_open')) {
            self::markTestSkipped('Starting an isolated PHP interpreter requires proc_open().');
        }
        $rows = $rows !== '' ? $rows : <<<'PHP'
            (static function (): \Generator {
                for ($i = 0; $i < 10240; $i++) {
                    yield [str_repeat('a', 1023)];
                }
            })()
            PHP;
        $program = <<<'PHP'
            require $argv[1];
            set_error_handler(static function (int $severity, string $message): bool {
                echo 'warning: ', $message, "\n";
                return true;
            });
            $rows =
            PHP . $rows . ";\n" . <<<'PHP'
            try {
                echo strlen(Xoops\Helpers\Utility\Data::toCsv($rows));
            } catch (\RuntimeException $e) {
                echo get_class($e), ': ', $e->getMessage();
            }
            PHP;
        $command = [PHP_BINARY, '-n'];
        foreach ($ini as $setting) {
            array_push($command, '-d', $setting);
        }
        array_push($command, '-r', $program, dirname(__DIR__) . '/vendor/autoload.php');
        $process = @proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, null, $env + getenv());
        if ($process === false) {
            self::markTestSkipped('Cannot start an isolated PHP interpreter.');
        }
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        self::assertSame(0, proc_close($process), $output);

        return $output;
    }
}
