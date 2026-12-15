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
 * Contract for resolving XOOPS filesystem paths.
 *
 * Implementations map logical path names to absolute filesystem paths.
 * The default implementation uses XOOPS constants; custom implementations
 * can be injected for testing or non-standard installations.
 */
interface PathLocatorInterface
{
    /**
     * Get the base installation path (XOOPS_ROOT_PATH).
     */
    public function basePath(string $path = ''): string;

    /**
     * Get the public web-accessible path.
     */
    public function publicPath(string $path = ''): string;

    /**
     * Get the private storage/data path (XOOPS_VAR_PATH).
     */
    public function storagePath(string $path = ''): string;

    /**
     * Get the uploads directory path (XOOPS_UPLOAD_PATH).
     */
    public function uploadsPath(string $path = ''): string;

    /**
     * Get the modules directory path.
     */
    public function modulesPath(string $path = ''): string;

    /**
     * Get the themes directory path.
     */
    public function themesPath(string $path = ''): string;

    /**
     * Get a module-specific path.
     *
     * @param string $dirname Module directory name
     * @param string $path    Relative path within the module
     */
    public function modulePath(string $dirname, string $path = ''): string;

    /**
     * Get a theme-specific path.
     *
     * @param string $name Theme name
     * @param string $path Relative path within the theme
     */
    public function themePath(string $name, string $path = ''): string;
}
