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

use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Utility\Number;

final class CurrencyFallbackTest extends TestCase
{
    public function testFallbackWithoutIntl(): void
    {
        $program = <<<'PHP'
require $argv[1];
use Xoops\Helpers\Utility\Number;
echo json_encode([Number::currency(12.5, 'EUR'), Number::currency(0, 'usd'),
    Number::currency(-1.25, 'GBP'), Number::currency(1, '<invalid>')]);
PHP;
        $process = proc_open(
            [PHP_BINARY, '-n', '-r', $program, (new \ReflectionClass(Number::class))->getFileName()],
            [1 => ['pipe', 'w']],
            $pipes
        );
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        self::assertSame(0, proc_close($process));
        self::assertSame(['EUR 12.50', 'USD 0.00', 'GBP -1.25', '1.00'], json_decode($output, true));
    }
}
