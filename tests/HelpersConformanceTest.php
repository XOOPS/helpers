<?php
/**
 * Conformance of collection, URL, query, string and pagination helpers.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Tests
 * @package   Helpers
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=0); // Covers callers that rely on scalar coercion.

namespace Xoops\Helpers\Tests;

use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Integration\XoopsCollection;
use Xoops\Helpers\Service\Url;
use Xoops\Helpers\Utility\Arr;
use Xoops\Helpers\Utility\Data;
use Xoops\Helpers\Utility\Pagination;
use Xoops\Helpers\Utility\Str;
use Xoops\Helpers\Utility\Stringable;

final class HelpersConformanceTest extends TestCase
{
    public function testHandlerReceivesCriteriaAndKeyChoice(): void
    {
        $handler = new class {
            public array $calls = [];

            public function getObjects(?object $criteria, bool $idAsKey): array
            {
                $this->calls[] = [$criteria, $idAsKey];
                return $idAsKey ? [9 => 'nine', 42 => 'forty-two'] : ['nine', 'forty-two'];
            }
        };
        $criteria = new \stdClass();
        self::assertSame([9 => 'nine', 42 => 'forty-two'], XoopsCollection::fromHandler($handler, $criteria, true)->all());
        self::assertSame(['nine', 'forty-two'], XoopsCollection::fromHandler($handler)->all());
        self::assertSame([[$criteria, true], [null, false]], $handler->calls);
    }

    public function testWeakCallerCanSelectAndExcludeAnIntegerKey(): void
    {
        require_once dirname(__DIR__) . '/src/functions.php';
        $items = [9 => 'nine', 42 => 'forty-two'];
        self::assertSame([9 => 'nine'], Arr::only($items, 9));
        self::assertSame([42 => 'forty-two'], Arr::except($items, 9));
        self::assertSame([9 => 'nine'], \arr_only($items, 9));
        self::assertSame([42 => 'forty-two'], \arr_except($items, 9));
    }

    public function testNavigationReturnsRawQuerySeparators(): void
    {
        foreach (['news.php?a=1&b=2', 'https://example.org/news?a=1&b=2'] as $target) {
            self::assertSame($target, Url::navigationTarget($target));
        }
    }

    public function testEvenAnEmptyQueryRejectsAnEmptySeparator(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Data::toQueryString([], '');
    }

    public function testQueryReplacementKeepsItsPositionAndNewKeysAppendInOrder(): void
    {
        $query = Data::fromQueryString('z=1&b=old&a=3');
        $merged = array_merge($query, ['y' => 'first new', 'b' => 'a&b', 'x' => 'last']);
        self::assertSame('z=1&b=a%26b&a=3&y=first%20new&x=last', Data::toQueryString($merged));
    }

    public function testCharacterLimitExcludesTheEndingThroughAllEntryPoints(): void
    {
        require_once dirname(__DIR__) . '/src/functions.php';
        self::assertSame('aé界!!', Str::limit('aé界xyz', 3, '!!'));
        self::assertSame('aé界!!', (string) Stringable::of('aé界xyz')->limit(3, '!!'));
        self::assertSame('aé界!!', \str_limit('aé界xyz', 3, '!!'));
    }

    public function testExactlyFittingMultibyteTextKeepsItsOriginalBytes(): void
    {
        self::assertSame('aé界', Str::limitBytes('aé界', 6, 'oversized ending'));
    }

    public function testSchemeListIsOptionalAndUrlValidationStillApplies(): void
    {
        self::assertTrue(Str::isUrl('custom://example.org/a'));
        self::assertTrue(Str::isUrl('javascript://example.org/a'));
        self::assertFalse(Str::isUrl('custom://example.org/a', ['https']));
        self::assertFalse(Str::isUrl('custom://'));
    }

    public function testDefaultAndFixedMaskLengths(): void
    {
        self::assertSame('é界••', Str::mask('é界冬x', '•', -2));
        self::assertSame('é••x', Str::mask('é界冬x', '•', -3, 2, null));
        self::assertSame('é**x', Str::mask('é界x', '*', 1, 1, 2));
        self::assertSame('é**x', Str::mask('é界冬春x', '*', 1, 3, 2));
    }

    public function testPaginationIsReadonlyAndClampsItsInputs(): void
    {
        self::assertTrue((new \ReflectionClass(Pagination::class))->isReadOnly());
        $defaults = new Pagination(23);
        self::assertSame([20, 1, 10], [$defaults->limit(), $defaults->currentPage(), $defaults->pageLimit()]);
        $empty = new Pagination(-3, 0, -2, 0);
        self::assertSame([0, 1, 1, 1, 10, 0, 0], [
            $empty->total(), $empty->limit(), $empty->pageCount(), $empty->currentPage(),
            $empty->pageLimit(), $empty->rangeStart(), $empty->rangeEnd(),
        ]);
        $last = new Pagination(23, 2, 100, -1);
        self::assertSame([12, 10, [11, 12]], [$last->currentPage(), $last->pageLimit(), $last->pages()]);
        self::assertSame(1, (new Pagination(23, 2, -1))->currentPage());
    }

    public function testBothPaginationConstructorsAndAllGettersWorkInBarePhpWithoutOutput(): void
    {
        if (!function_exists('proc_open')) {
            self::markTestSkipped('Starting an isolated PHP interpreter requires proc_open().');
        }
        $script = <<<'PHP'
            ob_start();
            require $argv[1];
            $class = \Xoops\Helpers\Utility\Pagination::class;
            $results = [];
            foreach ([new $class(7, 3, 2, 2), $class::fromOffset(7, 3, 4, 2)] as $p) {
                $results[] = [$p->total(), $p->limit(), $p->pageCount(), $p->currentPage(), $p->offset(),
                    $p->rangeStart(), $p->rangeEnd(), $p->hasPrevious(), $p->hasNext(), $p->isFirst(),
                    $p->isLast(), $p->band(), $p->bandStart(), $p->bandEnd(), $p->pages(), $p->pageLimit()];
            }
            echo json_encode([ob_get_clean(), $results], JSON_THROW_ON_ERROR);
            PHP;
        $process = @proc_open([PHP_BINARY, '-n', '-r', $script, dirname(__DIR__) . '/src/Utility/Pagination.php'],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
        if ($process === false) {
            self::markTestSkipped('Cannot start an isolated PHP interpreter.');
        }
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        self::assertSame(0, proc_close($process), $output);
        $state = [7, 3, 3, 2, 3, 4, 6, true, true, false, false, 1, 1, 2, [1, 2], 2];
        self::assertSame(['', [$state, $state]], json_decode($output, true, flags: JSON_THROW_ON_ERROR));
    }

    /** A declaration is kept and uses none of the visible-character budget. */
    public function testDoctypeIsNotCountedAsText(): void
    {
        self::assertSame('<!DOCTYPE html><p>Lo!</p>', Str::limitHtml('<!DOCTYPE html><p>Longer text</p>', 2, '!'));
    }

    /** A declaration leaves a fragment whose visible text fits unchanged. */
    public function testDoctypeLeavesAnExactlyFittingFragmentAlone(): void
    {
        self::assertSame('<p>Hi</p>', Str::limitHtml('<p>Hi</p>', 2, '!'));
        self::assertSame('<!DOCTYPE html><p>Hi</p>', Str::limitHtml('<!DOCTYPE html><p>Hi</p>', 2, '!'));
    }
}
