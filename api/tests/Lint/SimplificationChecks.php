<?php

declare(strict_types=1);

namespace Tests\Lint;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\Cast\String_ as StringCast;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\If_;
use PhpParser\PrettyPrinter\Standard;

final class SimplificationChecks
{
    public static function issue(Node $node): ?string
    {
        if ($node instanceof Concat && ($node->left instanceof StringCast || $node->right instanceof StringCast)) {
            return 'Remove the (string) cast, concatenation already converts the value.';
        }

        if ($node instanceof Expr\FuncCall && $node->name instanceof Name
            && $node->name->toLowerString() === 'compact') {
            return 'Use an array literal instead of compact().';
        }

        if ($node instanceof If_ && self::assignsDefaultToNull($node)) {
            return 'Use ??= to assign a default to a null value.';
        }

        return null;
    }

    // Match if ($value === null) { $value = ...; } without other branches.
    private static function assignsDefaultToNull(If_ $if): bool
    {
        if ($if->else !== null || $if->elseifs !== [] || count($if->stmts) !== 1
            || !$if->cond instanceof Identical || !$if->stmts[0] instanceof Expression
            || !$if->stmts[0]->expr instanceof Assign) {
            return false;
        }

        $compared = match (true) {
            self::isNull($if->cond->right) => $if->cond->left,
            self::isNull($if->cond->left) => $if->cond->right,
            default => null,
        };
        if ($compared === null) {
            return false;
        }

        $printer = new Standard();

        return $printer->prettyPrintExpr($compared) === $printer->prettyPrintExpr($if->stmts[0]->expr->var);
    }

    private static function isNull(Expr $expr): bool
    {
        return $expr instanceof Expr\ConstFetch && $expr->name->toLowerString() === 'null';
    }
}
