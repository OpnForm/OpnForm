<?php

declare(strict_types=1);

namespace Tests\PHPStan;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/** @implements Rule<InClassMethodNode> */
final class NativeMethodTypesRule implements Rule
{
    public function getNodeType(): string
    {
        return InClassMethodNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $class = $node->getClassReflection();
        $declaration = $node->getOriginalNode();
        $className = $class->isAnonymous() ? 'anonymous class' : $class->getDisplayName();
        $method = $className . '::' . $declaration->name . '()';
        $errors = [];

        if ($declaration->returnType === null && !in_array($declaration->name->toLowerString(), ['__construct', '__destruct'], true)) {
            $errors[] = RuleErrorBuilder::message("Declare a native return type for {$method}.")
                ->identifier('opnform.returnType')
                ->build();
        }

        // Public and protected parameters may need to match untyped framework signatures.
        if ($declaration->isPrivate()) {
            foreach ($declaration->params as $index => $param) {
                if ($param->type === null) {
                    $name = $node->getMethodReflection()->getParameters()[$index]->getName();
                    $errors[] = RuleErrorBuilder::message("Declare a native type for \${$name} in {$method}.")
                        ->identifier('opnform.privateParameterType')
                        ->line($param->getStartLine())
                        ->build();
                }
            }
        }

        return $errors;
    }
}
