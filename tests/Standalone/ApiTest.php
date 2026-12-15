<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Tests\Standalone;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use ReflectionFunction;
use Xoops\Helpers\Contracts\DateTimeProviderInterface;
use Xoops\Helpers\Provider\SystemDateTimeProvider;
use Xoops\Helpers\Utility\Date;

final class ApiTest extends TestCase
{
    public function testBothClockSettersShareOneResettableSource(): void
    {
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('@100');
            }
        };
        $provider = new class implements DateTimeProviderInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('@200');
            }
        };
        self::assertInstanceOf(ClockInterface::class, new SystemDateTimeProvider());
        try {
            Date::useClock($clock);
            self::assertEquals($clock->now(), Date::now());
            Date::setProvider($provider);
            self::assertEquals($provider->now(), Date::now());
            Date::useClock($clock);
            self::assertEquals($clock->now(), Date::now());
        } finally {
            Date::resetProvider();
        }
        self::assertGreaterThan(200, Date::now()->getTimestamp());
    }

    public function testComposerProvidesNamespacedFunctionsOnly(): void
    {
        self::assertFalse(function_exists('collect'));
        $this->checkFunctions('Xoops\\Helpers\\');
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testOptInGlobalsKeepSignaturesAndBehavior(): void
    {
        require dirname(__DIR__, 2) . '/src/functions.php';
        $this->checkFunctions('');
        $count = 0;
        foreach (get_defined_functions()['user'] as $name) {
            if (str_starts_with($name, 'xoops\\helpers\\')) {
                $global = substr($name, strlen('xoops\\helpers\\'));
                self::assertSame($this->signature($name), $this->signature($global), $name);
                ++$count;
            }
        }
        self::assertSame(31, $count);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testFrameworkFunctionKeepsItsName(): void
    {
        require __DIR__ . '/../fixtures/other-framework.php';
        require dirname(__DIR__, 2) . '/src/functions.php';
        self::assertSame('framework', \collect());
        self::assertSame([], \Xoops\Helpers\collect()->all());
        self::assertSame('test', \str_slug('Test'));
    }

    private function signature(string $name): array
    {
        $function = new ReflectionFunction($name);
        return [(string) $function->getReturnType(), array_map('strval', $function->getParameters())];
    }

    private function checkFunctions(string $ns): void
    {
        $double = static fn (int $n): int => 2 * $n;
        $one = static fn (): int => 1;
        self::assertSame(4, ($ns . 'value')($double, 2));
        self::assertTrue(($ns . 'blank')(' '));
        self::assertTrue(($ns . 'filled')(0));
        self::assertSame(3, ($ns . 'optional')(3)->value());
        $array = [];
        self::assertSame(['a' => 3], ($ns . 'arr_set')($array, 'a', 3));
        self::assertSame(3, ($ns . 'arr_get')($array, 'a'));
        self::assertTrue(($ns . 'arr_has')($array, 'a'));
        self::assertSame([3], ($ns . 'arr_pluck')([$array], 'a'));
        self::assertSame($array, ($ns . 'arr_only')($array, 'a'));
        self::assertSame([], ($ns . 'arr_except')($array, 'a'));
        self::assertSame('one_two', ($ns . 'str_slug')('One Two', separator: '_'));
        self::assertSame('ab!', ($ns . 'str_limit')('abc', 2, '!'));
        self::assertSame(7, strlen(($ns . 'str_random')(7)));
        self::assertSame('oneTwo', ($ns . 'str_camel')('one two'));
        self::assertSame('one_two', ($ns . 'str_snake')('oneTwo'));
        self::assertSame('OneTwo', ($ns . 'str_studly')('one two'));
        self::assertSame('1.5K', ($ns . 'number_format_human')(1500));
        self::assertSame('1.0 KB', ($ns . 'number_file_size')(1024, 1));
        self::assertSame([3], ($ns . 'collect')([3])->all());
        self::assertSame('a', (string) ($ns . 'str')('a'));
        self::assertSame(3, ($ns . 'pipeline')(3)->thenReturn());
        self::assertSame(3, ($ns . 'tap')(3, $double));
        self::assertSame(6, ($ns . 'transform')(3, $double));
        self::assertSame(1, ($ns . 'retry')(2, $one));
        self::assertSame(1, ($ns . 'rescue')($one));
        foreach (['throw_if' => true, 'throw_unless' => false] as $function => $condition) {
            try {
                ($ns . $function)($condition, \RuntimeException::class, 'test');
                self::fail($function);
            } catch (\RuntimeException $error) {
                self::assertSame('test', $error->getMessage());
            }
        }
        self::assertSame('id="test"', ($ns . 'html_attributes')(['id' => 'test']));
        self::assertSame('one', ($ns . 'html_classes')(['one' => true, 'two' => false]));
        self::assertSame('missing', ($ns . 'env')('HELPERS_UNSET_TEST_KEY', 'missing'));
        self::assertSame(1, ($ns . 'benchmark')($one)['result']);
    }
}
