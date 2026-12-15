<?php

declare(strict_types=1);

/**
 * Runs XoopsCacheAdapter operations without the test bootstrap, so XOOPS_VAR_PATH
 * stays undefined and the adapter takes its temp-directory file fallback.
 *
 * Usage: php file-cache.php '[["set","k","v"],["get","k"]]'
 * Each operation uses a new adapter instance; the results print as a JSON list.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Provider;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

function scandir(string $directory): array|false
{
    return $GLOBALS['failScan'] ? false : \scandir($directory);
}

function rename(string $from, string $to): bool
{
    return $GLOBALS['failCleanup'] ? false : \rename($from, $to);
}

function unlink(string $path): bool
{
    return $GLOBALS['failCleanup'] ? false : \unlink($path);
}

function error_log(string $message): bool
{
    $GLOBALS['diagnostics'][] = $message;
    return true;
}

$results = [];
$diagnostics = [];

foreach (json_decode($argv[1], true, 8, JSON_THROW_ON_ERROR) as $entry) {
    [$op, $key, $value] = $entry + [1 => '', 2 => null];
    $cache = new XoopsCacheAdapter();
    $failCleanup = $op === 'failCleanup';
    if ($op === 'flush' || $op === 'restricted' || $failCleanup) {
        $failScan = $key === 'failScan';
        $strict = static function (int $level, string $message): never {
            throw new \ErrorException($message, 0, $level);
        };
        set_error_handler($strict);
        try {
            if ($op === 'restricted') {
                $files = new FileCache(sys_get_temp_dir());
                if (ini_set('open_basedir', dirname(__DIR__, 2)) === false) {
                    throw new \RuntimeException('Cannot restrict the fixture directory.');
                }
                $results = [
                    $files->get('key'), $files->has('key'), $files->set('key', 7),
                    $files->forget('key'), $files->flush(),
                ];
                continue;
            }
            $results[] = $failCleanup ? $cache->set($key, $value) : $cache->flush();
            if ($failCleanup) {
                $results[] = $diagnostics;
            }
        } finally {
            if (set_error_handler($strict) !== $strict) {
                throw new \RuntimeException('Cache operation did not restore the caller’s error handler.');
            }
            restore_error_handler();
            restore_error_handler();
        }
        continue;
    }
    $results[] = match ($op) {
        'set' => $cache->set($key, $value),
        'get' => $cache->get($key),
        'forget' => $cache->forget($key),
    };
}

echo json_encode($results);
