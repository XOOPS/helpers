<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Tests\Architecture;

final class HostLayer
{
    // PSR-4 names relative to Xoops\Helpers. Everything else belongs to the toolkit.
    public const CLASSES = [
        'Contracts\ConfigProviderInterface',
        'Contracts\PathLocatorInterface',
        'Contracts\UrlGeneratorInterface',
        'Provider\DefaultPathLocator',
        'Provider\DefaultUrlGenerator',
        'Provider\XoopsCacheAdapter',
        'Service\Cache',
        'Service\Config',
        'Service\Path',
        'Service\Url',
        'Integration\*',
    ];

    /** @return list<string> */
    public static function paths(): array
    {
        return array_map(
            static fn(string $class): string => 'src/' . str_replace('\\', '/', $class) . '.php',
            self::CLASSES,
        );
    }

    public static function contains(string $file): bool
    {
        foreach (self::paths() as $pattern) {
            if (fnmatch($pattern, $file)) {
                return true;
            }
        }

        return false;
    }
}
