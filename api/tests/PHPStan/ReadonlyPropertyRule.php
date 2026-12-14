<?php

declare(strict_types=1);

namespace Tests\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\ClassPropertiesNode;
use PHPStan\Node\Property\PropertyWrite;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/** @implements Rule<ClassPropertiesNode> */
final class ReadonlyPropertyRule implements Rule
{
    public function getNodeType(): string
    {
        return ClassPropertiesNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $class = $node->getClass();
        if (!$class instanceof Class_ || $class->isReadonly() || !$constructor = $class->getMethod('__construct')) {
            return [];
        }

        // Only a direct assignment in the constructor is a safe initializer.
        // Conditional, repeated and deferred writes need a human decision.
        $initializers = [];
        foreach ($constructor->stmts ?? [] as $statement) {
            if ($statement instanceof Expression && $statement->expr instanceof Assign) {
                $target = $statement->expr->var;
                if ($target instanceof PropertyFetch && $target->var instanceof Variable && $target->var->name === 'this') {
                    $initializers[$target->getStartFilePos()] = true;
                }
            }
        }

        $writes = [];
        foreach ($node->getPropertyUsages() as $usage) {
            if (!$usage instanceof PropertyWrite || !($fetch = $usage->getFetch()) instanceof PropertyFetch) {
                continue;
            }
            if (!$fetch->name instanceof Identifier) {
                return [];
            }
            $writes[$fetch->name->toString()][] = $usage;
        }

        // PHPStan treats unset() as a read. PHP forbids it after initialization.
        $unset = [];
        $finder = new NodeFinder();
        foreach ($finder->findInstanceOf($class->stmts, Unset_::class) as $statement) {
            foreach ($finder->findInstanceOf($statement->vars, PropertyFetch::class) as $fetch) {
                if (!$fetch->name instanceof Identifier) {
                    return [];
                }
                $unset[$fetch->name->toString()] = true;
            }
        }

        $errors = [];
        foreach ($node->getProperties() as $property) {
            if (!$property->isPrivate() || $property->isReadOnly() || $property->isStatic()
                || $property->isDeclaredInTrait() || !$property->getNativeType() || $property->getDefault() !== null) {
                continue;
            }
            $name = $property->getName();
            if (isset($unset[$name]) || count($writes[$name] ?? []) !== 1) {
                continue;
            }
            $write = $writes[$name][0];
            if ($write->isByReference() || (!$write->isPromotedPropertyWrite() && !isset($initializers[$write->getFetch()->getStartFilePos()]))) {
                continue;
            }
            $errors[] = RuleErrorBuilder::message("Declare private property \$$name readonly.")
                ->identifier('opnform.readonlyProperty')
                ->line($property->getStartLine())
                ->build();
        }

        return $errors;
    }
}
