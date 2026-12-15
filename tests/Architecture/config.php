<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

use Xoops\Helpers\Tests\Architecture\HostLayer;

$host = HostLayer::paths();

return [
    'parameters' => [
        'filesRootDir' => dirname(__DIR__, 2),
        'disallowedNamespaces' => [
            [
                'namespace' => array_map(static fn(string $class): string => 'Xoops\\Helpers\\' . $class, HostLayer::CLASSES),
                'allowIn' => $host,
            ],
            [
                'namespace' => ['Xoops*', 'Smarty*'],
                'exclude' => 'Xoops\Helpers\*',
                'allowIn' => $host,
            ],
        ],
        'disallowedSuperglobals' => [
            ['superglobal' => '$GLOBALS', 'allowIn' => $host],
        ],
    ],
];
