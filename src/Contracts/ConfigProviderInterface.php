<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

namespace Xoops\Helpers\Contracts;

/**
 * Contract for configuration data providers.
 *
 * Implementations load configuration data from a source
 * (database, file, array) for a given module.
 */
interface ConfigProviderInterface
{
    /**
     * Load all configuration values for a module.
     *
     * @param string $module Module directory name (e.g. "system", "news")
     * @return array<string, mixed> Configuration key-value pairs
     */
    public function load(string $module): array;

    /**
     * Save configuration values for a module.
     *
     * @param string              $module Module directory name
     * @param array<string,mixed> $config Configuration to save
     */
    public function save(string $module, array $config): bool;

    /**
     * Check if this provider supports loading config for the given module.
     */
    public function supports(string $module): bool;
}
