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

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Cover quoted names and arbitrary XOOPS_* constants, including ones that
 * aren't in the stubs. PHPStan parses the source, so comments are ignored.
 *
 * @implements Rule<Expr>
 */
final class HostSymbolRule implements Rule
{
    private const APPROVED_READS = [
        'XOOPS_ROOT_PATH' => 'rootPath',
        'XOOPS_VAR_PATH' => 'varPath',
        'XOOPS_URL' => 'siteUrl',
        'XOOPS_ENVIRONMENT' => 'environment',
    ];

    public function getNodeType(): string
    {
        return Expr::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node instanceof String_ && !$node instanceof ConstFetch) {
            return [];
        }

        $symbol = $node instanceof String_ ? ltrim($node->value, '\\') : $node->name->toString();
        if (!str_starts_with($symbol, 'XOOPS_') && !$this->isHostClass($symbol)) {
            return [];
        }

        $path = str_replace('\\', '/', substr($scope->getFile(), strlen(dirname(__DIR__, 2)) + 1));
        if (str_starts_with($path, 'tests/Architecture/') || HostLayer::contains($path)) {
            return [];
        }

        if (isset(self::APPROVED_READS[$symbol]) && $this->isRead($node, $scope)) {
            $location = $scope->getFunctionName() ?? 'file scope';
            if ($path === 'src/Support/HostDefaults.php'
                && $location === self::APPROVED_READS[$symbol]
                && $scope->resolveName(new Name('self')) === 'Xoops\Helpers\Support\HostDefaults'
            ) {
                return [];
            }

            return [RuleErrorBuilder::message("Host constant {$symbol} read in {$location}.")
                ->identifier('helpers.hostRead')->build()];
        }

        return [RuleErrorBuilder::message("Host symbol {$symbol} is forbidden in the toolkit.")
            ->identifier('helpers.hostSymbol')->build()];
    }

    private function isRead(Expr $node, Scope $scope): bool
    {
        if ($node instanceof ConstFetch) {
            return true;
        }

        $calls = $scope->getFunctionCallStack();
        $call = end($calls);
        return $call instanceof FunctionReflection && in_array($call->getName(), ['defined', 'constant'], true);
    }

    private function isHostClass(string $symbol): bool
    {
        if (str_starts_with(strtolower($symbol), 'xoops\\helpers\\')) {
            foreach (HostLayer::CLASSES as $class) {
                if (fnmatch('Xoops\\Helpers\\' . $class, $symbol, FNM_NOESCAPE | FNM_CASEFOLD)) {
                    return true;
                }
            }
            return false;
        }

        return preg_match('/^(?:xoops|smarty)[a-z0-9_\\\\]*$/iD', $symbol) === 1;
    }
}
