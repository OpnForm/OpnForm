<?php

declare(strict_types=1);

namespace Tests\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/** @implements Rule<ClassMethod> */
final class NativeMethodTypesRule implements Rule
{
    public function getNodeType(): string
    {
        return ClassMethod::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $class = $scope->getClassReflection();
        $className = $class->isAnonymous() ? 'anonymous class' : $class->getDisplayName();
        $method = $className . '::' . $node->name . '()';
        $errors = [];

        if ($node->returnType === null && !in_array($node->name->toLowerString(), ['__construct', '__destruct'], true)) {
            $errors[] = RuleErrorBuilder::message("Declare a native return type for $method.")
                ->identifier('opnform.returnType')
                ->build();
        }

        // Public and protected parameters may need to match untyped framework signatures.
        if ($node->isPrivate()) {
            foreach ($node->params as $param) {
                if ($param->type === null) {
                    $errors[] = RuleErrorBuilder::message("Declare a native type for \${$param->var->name} in $method.")
                        ->identifier('opnform.privateParameterType')
                        ->line($param->getStartLine())
                        ->build();
                }
            }
        }

        return $errors;
    }
}
