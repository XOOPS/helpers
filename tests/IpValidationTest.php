<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */
namespace Xoops\Helpers\Tests;

use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Utility\Str;

final class IpValidationTest extends TestCase
{
    public function testAddressFamiliesAndRangeFlags(): void
    {
        self::assertTrue(Str::isIp('127.0.0.1'));
        self::assertTrue(Str::isIp('8.8.8.8', FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE));
        self::assertFalse(Str::isIp('10.0.0.1', FILTER_FLAG_NO_PRIV_RANGE));
        self::assertTrue(Str::isIp('::1', FILTER_FLAG_IPV6));
        self::assertFalse(Str::isIp('::1', FILTER_FLAG_IPV4));
        self::assertFalse(Str::isIp(''));
        self::assertFalse(Str::isIp("8.8.8.8\0"));
    }

    public function testNullOnFailureStillRejects(): void
    {
        self::assertFalse(Str::isIp('::1', FILTER_FLAG_IPV4 | FILTER_NULL_ON_FAILURE));
        self::assertFalse(Str::isIp('not an address', FILTER_NULL_ON_FAILURE));
        self::assertTrue(Str::isIp('8.8.8.8', FILTER_FLAG_IPV4 | FILTER_NULL_ON_FAILURE));
    }
}
