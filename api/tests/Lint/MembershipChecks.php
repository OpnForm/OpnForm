<?php

declare(strict_types=1);

namespace Tests\Lint;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;

final class MembershipChecks
{
    public static function issue(Expr $expr): ?string
    {
        if ($expr instanceof Expr\FuncCall && self::hasSingleString($expr)) {
            return 'Compare directly with the single string, preserving the strictness of in_array().';
        }

        // Match three consecutive literal comparisons, never repeated calls or property reads.
        if ($expr instanceof BooleanOr && $expr->left instanceof BooleanOr) {
            $name = self::comparedVariable($expr->right);
            if ($name !== null && self::comparedVariable($expr->left->right) === $name
                && self::comparedVariable($expr->left->left) === $name) {
                return 'Use strict in_array(..., true) for repeated string comparisons.';
            }
        }

        return null;
    }

    private static function hasSingleString(Expr\FuncCall $call): bool
    {
        if (!$call->name instanceof Name || strtolower($call->name->toString()) !== 'in_array'
            || $call->isFirstClassCallable()) {
            return false;
        }

        $args = $call->getArgs();
        if (count($args) < 2 || count($args) > 3) {
            return false;
        }
        foreach ($args as $arg) {
            if ($arg->name !== null || $arg->unpack) {
                return false;
            }
        }

        $strict = $args[2]->value ?? null;
        if ($strict !== null && (!$strict instanceof Expr\ConstFetch
            || !in_array(strtolower($strict->name->toString()), ['true', 'false'], true))) {
            return false;
        }

        $values = $args[1]->value;

        return $values instanceof Expr\Array_ && count($values->items) === 1
            && !$values->items[0]->unpack && $values->items[0]->key === null
            && $values->items[0]->value instanceof String_;
    }

    private static function comparedVariable(Expr $expr): ?string
    {
        if ($expr instanceof Identical && $expr->right instanceof String_
            && $expr->left instanceof Expr\Variable && is_string($expr->left->name)) {
            return $expr->left->name;
        }

        return null;
    }
}
