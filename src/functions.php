<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

/**
 * XOOPS Helpers — Optional global function wrappers.
 *
 * This file is NOT auto-loaded by default. To use these functions,
 * either require this file explicitly in your module bootstrap:
 *
 *   require_once 'vendor/xoops/helpers/src/functions.php';
 *
 * Or add it to your module's composer.json autoload:
 *
 *   "autoload": { "files": ["vendor/xoops/helpers/src/functions.php"] }
 *
 * All functions are guarded by function_exists() to prevent
 * conflicts with other libraries.
 */

use Xoops\Helpers\Utility\Collection;
use Xoops\Helpers\Utility\Optional;
use Xoops\Helpers\Utility\Pipeline;
use Xoops\Helpers\Utility\Stringable;

// ── Value helpers ──────────────────────────────────────────

if (!function_exists('value')) {
    function value(mixed $value, mixed ...$args): mixed
    {
        return \Xoops\Helpers\value($value, ...$args);
    }
}

if (!function_exists('blank')) {
    function blank(mixed $value): bool
    {
        return \Xoops\Helpers\blank($value);
    }
}

if (!function_exists('filled')) {
    function filled(mixed $value): bool
    {
        return \Xoops\Helpers\filled($value);
    }
}

if (!function_exists('optional')) {
    function optional(mixed $value): Optional
    {
        return \Xoops\Helpers\optional($value);
    }
}

// ── Array helpers ──────────────────────────────────────────

if (!function_exists('arr_get')) {
    function arr_get(mixed $target, ?string $key, mixed $default = null): mixed
    {
        return \Xoops\Helpers\arr_get($target, $key, $default);
    }
}

if (!function_exists('arr_set')) {
    /**
     * @param array<mixed> $array
     * @return array<mixed>
     */
    function arr_set(array &$array, string $key, mixed $value): array
    {
        return \Xoops\Helpers\arr_set($array, $key, $value);
    }
}

if (!function_exists('arr_has')) {
    /**
     * @param string|array<string> $keys
     */
    function arr_has(mixed $target, string|array $keys): bool
    {
        return \Xoops\Helpers\arr_has($target, $keys);
    }
}

if (!function_exists('arr_pluck')) {
    /**
     * @param iterable<array-key, mixed> $array
     * @return array<array-key, mixed>
     */
    function arr_pluck(iterable $array, string $valueKey, ?string $keyKey = null): array
    {
        return \Xoops\Helpers\arr_pluck($array, $valueKey, $keyKey);
    }
}

if (!function_exists('arr_only')) {
    /**
     * @param array<string, mixed> $array
     * @param string|array<string> $keys
     * @return array<string, mixed>
     */
    function arr_only(array $array, string|array $keys): array
    {
        return \Xoops\Helpers\arr_only($array, $keys);
    }
}

if (!function_exists('arr_except')) {
    /**
     * @param array<string, mixed> $array
     * @param string|array<string> $keys
     * @return array<string, mixed>
     */
    function arr_except(array $array, string|array $keys): array
    {
        return \Xoops\Helpers\arr_except($array, $keys);
    }
}

// ── String helpers ─────────────────────────────────────────

if (!function_exists('str_slug')) {
    function str_slug(string $title, string $separator = '-'): string
    {
        return \Xoops\Helpers\str_slug($title, $separator);
    }
}

if (!function_exists('str_limit')) {
    function str_limit(string $value, int $limit = 100, string $end = '...'): string
    {
        return \Xoops\Helpers\str_limit($value, $limit, $end);
    }
}

if (!function_exists('str_random')) {
    function str_random(int $length = 16): string
    {
        return \Xoops\Helpers\str_random($length);
    }
}

if (!function_exists('str_camel')) {
    function str_camel(string $value): string
    {
        return \Xoops\Helpers\str_camel($value);
    }
}

if (!function_exists('str_snake')) {
    function str_snake(string $value, string $delimiter = '_'): string
    {
        return \Xoops\Helpers\str_snake($value, $delimiter);
    }
}

if (!function_exists('str_studly')) {
    function str_studly(string $value): string
    {
        return \Xoops\Helpers\str_studly($value);
    }
}

// ── Number helpers ─────────────────────────────────────────

if (!function_exists('number_format_human')) {
    function number_format_human(int|float $number, int $decimals = 1): string
    {
        return \Xoops\Helpers\number_format_human($number, $decimals);
    }
}

if (!function_exists('number_file_size')) {
    function number_file_size(int|float $bytes, int $precision = 2): string
    {
        return \Xoops\Helpers\number_file_size($bytes, $precision);
    }
}

// ── Collection ─────────────────────────────────────────────

if (!function_exists('collect')) {
    /**
     * @return Collection<array-key, mixed>
     */
    function collect(mixed $items = []): Collection
    {
        return \Xoops\Helpers\collect($items);
    }
}

// ── Fluent string ──────────────────────────────────────────

if (!function_exists('str')) {
    function str(string $value): Stringable
    {
        return \Xoops\Helpers\str($value);
    }
}

// ── Pipeline ───────────────────────────────────────────────

if (!function_exists('pipeline')) {
    function pipeline(mixed $value): Pipeline
    {
        return \Xoops\Helpers\pipeline($value);
    }
}

// ── Functional helpers ─────────────────────────────────────

if (!function_exists('tap')) {
    function tap(mixed $value, callable $callback): mixed
    {
        return \Xoops\Helpers\tap($value, $callback);
    }
}

if (!function_exists('transform')) {
    function transform(mixed $value, callable $callback, mixed $default = null): mixed
    {
        return \Xoops\Helpers\transform($value, $callback, $default);
    }
}

if (!function_exists('retry')) {
    function retry(int $times, callable $callback, int|callable $sleepMs = 0, ?callable $when = null): mixed
    {
        return \Xoops\Helpers\retry($times, $callback, $sleepMs, $when);
    }
}

if (!function_exists('rescue')) {
    function rescue(callable $callback, mixed $default = null, ?callable $when = null): mixed
    {
        return \Xoops\Helpers\rescue($callback, $default, $when);
    }
}

// ── Exception helpers ──────────────────────────────────────

if (!function_exists('throw_if')) {
    function throw_if(bool $condition, string $exceptionClass, mixed ...$args): void
    {
        \Xoops\Helpers\throw_if($condition, $exceptionClass, ...$args);
    }
}

if (!function_exists('throw_unless')) {
    function throw_unless(bool $condition, string $exceptionClass, mixed ...$args): void
    {
        \Xoops\Helpers\throw_unless($condition, $exceptionClass, ...$args);
    }
}

// ── HTML helpers ───────────────────────────────────────────

if (!function_exists('html_attributes')) {
    /**
     * @param array<string, string|bool|int|float|null> $attributes
     */
    function html_attributes(array $attributes): string
    {
        return \Xoops\Helpers\html_attributes($attributes);
    }
}

if (!function_exists('html_classes')) {
    /**
     * @param array<int|string, string|bool> $classes
     */
    function html_classes(array $classes): string
    {
        return \Xoops\Helpers\html_classes($classes);
    }
}

// ── Environment ────────────────────────────────────────────

if (!function_exists('env')) {
    function env(string $key, string $default = ''): string
    {
        return \Xoops\Helpers\env($key, $default);
    }
}

// ── Benchmark ──────────────────────────────────────────────

if (!function_exists('benchmark')) {
    /**
     * @return array<string, mixed>
     */
    function benchmark(callable $callback): array
    {
        return \Xoops\Helpers\benchmark($callback);
    }
}
