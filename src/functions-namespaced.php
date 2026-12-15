<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers;

use Xoops\Helpers\Utility\Arr;
use Xoops\Helpers\Utility\Benchmark;
use Xoops\Helpers\Utility\Collection;
use Xoops\Helpers\Utility\Encoding;
use Xoops\Helpers\Utility\Environment;
use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\Helpers\Utility\Number;
use Xoops\Helpers\Utility\Optional;
use Xoops\Helpers\Utility\Pipeline;
use Xoops\Helpers\Utility\Retry;
use Xoops\Helpers\Utility\Str;
use Xoops\Helpers\Utility\Stringable;
use Xoops\Helpers\Utility\Tap;
use Xoops\Helpers\Utility\ThrowHelper;
use Xoops\Helpers\Utility\Transform;
use Xoops\Helpers\Utility\Value;

// ── Value helpers ──────────────────────────────────────────

function value(mixed $value, mixed ...$args): mixed
{
    return Value::value($value, ...$args);
}

function blank(mixed $value): bool
{
    return Value::blank($value);
}

function filled(mixed $value): bool
{
    return Value::filled($value);
}

function optional(mixed $value): Optional
{
    return Value::optional($value);
}

// ── Array helpers ──────────────────────────────────────────

function arr_get(mixed $target, ?string $key, mixed $default = null): mixed
{
    return Arr::get($target, $key, $default);
}

/**
 * @param array<mixed> $array
 * @return array<mixed>
 */
function arr_set(array &$array, string $key, mixed $value): array
{
    return Arr::set($array, $key, $value);
}

/**
 * @param string|array<string> $keys
 */
function arr_has(mixed $target, string|array $keys): bool
{
    return Arr::has($target, $keys);
}

/**
 * @param iterable<array-key, mixed> $array
 * @return array<array-key, mixed>
 */
function arr_pluck(iterable $array, string $valueKey, ?string $keyKey = null): array
{
    return Arr::pluck($array, $valueKey, $keyKey);
}

/**
 * @param array<string, mixed> $array
 * @param string|array<string> $keys
 * @return array<string, mixed>
 */
function arr_only(array $array, string|array $keys): array
{
    return Arr::only($array, $keys);
}

/**
 * @param array<string, mixed> $array
 * @param string|array<string> $keys
 * @return array<string, mixed>
 */
function arr_except(array $array, string|array $keys): array
{
    return Arr::except($array, $keys);
}

// ── String helpers ─────────────────────────────────────────

function str_slug(string $title, string $separator = '-'): string
{
    return Str::slug($title, $separator);
}

function str_limit(string $value, int $limit = 100, string $end = '...'): string
{
    return Str::limit($value, $limit, $end);
}

function str_random(int $length = 16): string
{
    return Str::random($length);
}

function str_camel(string $value): string
{
    return Str::camel($value);
}

function str_snake(string $value, string $delimiter = '_'): string
{
    return Str::snake($value, $delimiter);
}

function str_studly(string $value): string
{
    return Str::studly($value);
}

// ── Number helpers ─────────────────────────────────────────

function number_format_human(int|float $number, int $decimals = 1): string
{
    return Number::forHumans($number, $decimals);
}

function number_file_size(int|float $bytes, int $precision = 2): string
{
    return Number::fileSize($bytes, $precision);
}

// ── Collection ─────────────────────────────────────────────

/**
 * @return Collection<array-key, mixed>
 */
function collect(mixed $items = []): Collection
{
    return Collection::make($items);
}

// ── Fluent string ──────────────────────────────────────────

function str(string $value): Stringable
{
    return Stringable::of($value);
}

// ── Pipeline ───────────────────────────────────────────────

function pipeline(mixed $value): Pipeline
{
    return Pipeline::send($value);
}

// ── Functional helpers ─────────────────────────────────────

function tap(mixed $value, callable $callback): mixed
{
    return Tap::tap($value, $callback);
}

function transform(mixed $value, callable $callback, mixed $default = null): mixed
{
    return Transform::transform($value, $callback, $default);
}

function retry(int $times, callable $callback, int|callable $sleepMs = 0, ?callable $when = null): mixed
{
    return Retry::retry($times, $callback, $sleepMs, $when);
}

function rescue(callable $callback, mixed $default = null, ?callable $when = null): mixed
{
    return Retry::rescue($callback, $default, $when);
}

// ── Exception helpers ──────────────────────────────────────

function throw_if(bool $condition, string $exceptionClass, mixed ...$args): void
{
    ThrowHelper::throwIf($condition, $exceptionClass, ...$args);
}

function throw_unless(bool $condition, string $exceptionClass, mixed ...$args): void
{
    ThrowHelper::throwUnless($condition, $exceptionClass, ...$args);
}

// ── HTML helpers ───────────────────────────────────────────

/**
 * @param array<string, string|bool|int|float|null> $attributes
 */
function html_attributes(array $attributes): string
{
    return HtmlBuilder::attributes($attributes);
}

/**
 * @param array<int|string, string|bool> $classes
 */
function html_classes(array $classes): string
{
    return HtmlBuilder::classes($classes);
}

// ── Environment ────────────────────────────────────────────

function env(string $key, string $default = ''): string
{
    return Environment::get($key, $default);
}

// ── Benchmark ──────────────────────────────────────────────

/**
 * @return array<string, mixed>
 */
function benchmark(callable $callback): array
{
    return Benchmark::measure($callback);
}
