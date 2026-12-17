<?php

declare(strict_types=1);

namespace Tests\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<Empty_>
 */
final class EmptyArrayRule implements Rule
{
    public function getNodeType(): string
    {
        return Empty_::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        // Missing keys, uninitialized properties and nullable inputs need empty() semantics.
        $value = $node->expr;
        if (!$value instanceof Variable || !is_string($value->name)
            || !$scope->hasVariableType($value->name)->yes()
            || !$scope->getNativeType($value)->isArray()->yes()) {
            return [];
        }

        return [RuleErrorBuilder::message('Compare this defined array with === [] or !== [] instead of empty().')
            ->identifier('opnform.emptyArray')->build()];
    }
}
