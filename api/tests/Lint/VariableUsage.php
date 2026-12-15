<?php

declare(strict_types=1);

namespace Tests\Lint;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\NodeFinder;

final class VariableUsage
{
    // A reference can occur after a catch, inside a closure, or indirectly by name.
    public static function mayUse(array $statements, Expr\Variable $binding): bool
    {
        return (new NodeFinder())->findFirst($statements, static function (Node $node) use ($binding): bool {
            if ($node instanceof Expr\Variable) {
                return $node !== $binding && (!is_string($node->name) || $node->name === $binding->name);
            }

            if ($node instanceof Expr\FuncCall && $node->name instanceof Node\Name) {
                return in_array(strtolower($node->name->getLast()), [
                    'compact', 'get_defined_vars', 'func_get_args', 'func_get_arg', 'func_num_args',
                ], true);
            }

            return $node instanceof Expr\Eval_ || $node instanceof Expr\Include_;
        }) !== null;
    }
}
