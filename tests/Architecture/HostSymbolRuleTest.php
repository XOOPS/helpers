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

use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class HostSymbolRuleTest extends TestCase
{
    #[TestWith(['rootPath', 'XOOPS_ROOT_PATH'])]
    #[TestWith(['varPath', 'XOOPS_VAR_PATH'])]
    #[TestWith(['siteUrl', 'XOOPS_URL'])]
    #[TestWith(['environment', 'XOOPS_ENVIRONMENT'])]
    public function testApprovedReads(string $method, string $constant): void
    {
        $read = new ConstFetch(new Name($constant));
        self::assertSame([], (new HostSymbolRule())->processNode($read, $this->scope($method)));
    }

    public function testHostDefaultsPermissionDoesNotExtendToOtherContexts(): void
    {
        $rule = new HostSymbolRule();
        $url = new ConstFetch(new Name('XOOPS_URL'));
        foreach ([
            $this->scope('varPath'),
            $this->scope('siteUrl', class: 'Other'),
            $this->scope('siteUrl', file: 'Other.php'),
        ] as $scope) {
            self::assertSame('helpers.hostRead', $rule->processNode($url, $scope)[0]->getIdentifier());
        }

        $literal = new String_('XOOPS_URL');
        self::assertSame('helpers.hostSymbol', $rule->processNode($literal, $this->scope('siteUrl'))[0]->getIdentifier());
    }

    private function scope(
        string $method,
        string $class = 'Xoops\Helpers\Support\HostDefaults',
        string $file = 'HostDefaults.php',
    ): Scope {
        $scope = $this->createStub(Scope::class);
        $scope->method('getFile')->willReturn(dirname(__DIR__, 2) . '/src/Support/' . $file);
        $scope->method('resolveName')->willReturn($class);
        $scope->method('getFunctionName')->willReturn($method);
        return $scope;
    }
}
