<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Provider;

use Xoops\Helpers\Contracts\CacheLookupInterface;

/** Reserve a distinct, non-overlapping prefix for each application. */
final class ApcuCache implements CacheLookupInterface
{
    use CacheOperations;

    public function __construct(private readonly string $prefix)
    {
    }

    public static function available(): bool
    {
        return function_exists('apcu_enabled') && apcu_enabled();
    }

    private function enabled(): bool
    {
        return $this->prefix !== '' && self::available();
    }

    public function lookup(string $key): array
    {
        if (!$this->enabled()) {
            return ['found' => false, 'value' => null];
        }
        $value = apcu_fetch($this->prefix . $key, $found);

        return ['found' => $found, 'value' => $found ? $value : null];
    }

    public function set(string $key, mixed $value, int $ttl = 3600): bool
    {
        if ($ttl < 0) {
            return $this->forget($key);
        }

        return $this->enabled() && apcu_store($this->prefix . $key, $value, $ttl) === true;
    }

    public function forget(string $key): bool
    {
        if (!$this->enabled()) {
            return false;
        }

        $name = $this->prefix . $key;
        return apcu_delete($name) === true || !apcu_exists($name);
    }

    public function flush(): bool
    {
        if (!$this->enabled() || !class_exists(\APCUIterator::class, false)) {
            return false;
        }

        $pattern = '~^' . preg_quote($this->prefix, '~') . '~';

        return apcu_delete(new \APCUIterator($pattern, APC_ITER_KEY)) === true;
    }
}
