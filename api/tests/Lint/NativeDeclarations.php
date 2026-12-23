<?php

declare(strict_types=1);

namespace Tests\Lint;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassConst;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\Parser;
use PhpParser\ParserFactory;

// Scan tests and routes as well as application code. Subclasses and test
// doubles can disqualify a readonly class in a different file.
final class NativeDeclarations extends NodeVisitorAbstract
{
    private readonly Parser $parser;
    private string $file;
    private array $errors = [];
    private array $candidates = [];
    private array $extended = [];

    public function __construct()
    {
        $this->parser = (new ParserFactory())->createForHostVersion();
    }

    public function inspect(string $file, string $source): void
    {
        $this->file = $file;
        (new NodeTraverser(new NameResolver(), $this))->traverse($this->parser->parse($source));
    }

    public function leaveNode(Node $node): null
    {
        $location = $this->file . ':' . $node->getStartLine();
        if ($node instanceof Node\FunctionLike && str_starts_with($this->file, 'app/')) {
            $body = $node->getStmts() ?? [];
            $finder = new NodeFinder();
            foreach ($finder->findInstanceOf($body, Node\Stmt\Catch_::class) as $catch) {
                // A closure's catches have already been checked in their own scope.
                if (!$catch->var || $catch->getAttribute('usageChecked')) {
                    continue;
                }
                $catch->setAttribute('usageChecked', true);
                if (!VariableUsage::mayUse([$node], $catch->var)) {
                    $name = $catch->var->name;
                    $this->errors[] = "{$this->file}:{$catch->getStartLine()} Remove unused catch variable \${$name}.";
                }
            }
        }
        if (($node instanceof Closure || $node instanceof ArrowFunction) && !$node->returnType) {
            $kind = $node instanceof Closure ? 'closure' : 'arrow function';
            $this->errors[] = "{$location} Declare a native return type for this {$kind}.";
        }
        if ($node instanceof Node\Expr\FuncCall) {
            $this->checkArrayCallbackParams($node);
        }
        if ($node instanceof ClassConst && !$node->type) {
            $this->errors[] = "{$location} Declare a native type for class constant {$node->consts[0]->name}.";
        }
        if ($node instanceof Class_ && str_starts_with($this->file, 'app/')) {
            $this->checkPrivateMembers($node);
        }
        if ($node instanceof Class_) {
            if ($node->extends) {
                $this->extended[$node->extends->toLowerString()] = true;
            }
            if ($this->canBeReadonly($node)) {
                $this->candidates[$node->namespacedName->toLowerString()] = "{$location} Declare class {$node->name} readonly.";
            }
        }
        if ($node instanceof CallLike && $this->isMockFactory($node)) {
            foreach ($node->getRawArgs() as $arg) {
                if ($arg instanceof Arg && ($target = $this->mockTarget($arg->value)) !== null) {
                    // Mockery accepts partial mocks such as Service::class . '[run]'.
                    $class = preg_replace('/^(alias|overload):/', '', explode('[', $target, 2)[0]);
                    $this->extended[strtolower(ltrim($class, '\\'))] = true;
                }
            }
        }

        if ($node instanceof Expr && $this->file !== 'app/Service/Forms/Analytics/BrowserDetection.php') {
            $issue = MembershipChecks::issue($node);
            if ($issue !== null) {
                $this->errors[] = "{$location} {$issue}";
            }
        }

        return null;
    }

    private function checkPrivateMembers(Class_ $class): void
    {
        // Bundled third-party browser detection library.
        if ($this->file === 'app/Service/Forms/Analytics/BrowserDetection.php') {
            return;
        }

        foreach ($class->getProperties() as $property) {
            if ($property->isPrivate() && !$property->type) {
                foreach ($property->props as $prop) {
                    $this->errors[] = "{$this->file}:{$prop->getStartLine()} Declare a native type for private property \${$prop->name}.";
                }
            }
        }

        foreach ($class->getMethods() as $method) {
            foreach ($method->params as $param) {
                $name = $param->var->name;
                if ($param->isPrivate() && !$param->type) {
                    $this->errors[] = "{$this->file}:{$param->getStartLine()} Declare a native type for private property \${$name}.";
                }
                if (!$method->isPrivate() || $method->stmts === null || $param->isPromoted() || $param->byRef) {
                    continue;
                }
                if (!VariableUsage::mayUse($method->stmts, $param->var)) {
                    $this->errors[] = "{$this->file}:{$param->getStartLine()} Remove unused parameter \${$name} from {$method->name}().";
                }
            }
        }
    }

    private function checkArrayCallbackParams(Node\Expr\FuncCall $call): void
    {
        if (!$call->name instanceof Name || !in_array($call->name->toLowerString(), [
            'array_map', 'array_filter', 'array_walk', 'array_reduce', 'usort', 'uasort', 'uksort',
        ], true)) {
            return;
        }

        foreach ($call->getArgs() as $arg) {
            if (!$arg->value instanceof Closure && !$arg->value instanceof ArrowFunction) {
                continue;
            }
            $body = $arg->value instanceof Closure ? $arg->value->stmts : [$arg->value->expr];
            foreach ($arg->value->params as $param) {
                $name = $param->var->name;
                $readsDim = (new NodeFinder())->findFirst($body, static fn (Node $node): bool => $node instanceof Node\Expr\ArrayDimFetch
                    && $node->var instanceof Node\Expr\Variable && $node->var->name === $name);
                if (!$param->type && $readsDim) {
                    $this->errors[] = "{$this->file}:{$param->getStartLine()} Declare a native type for callback parameter \${$name}, it is read as an array.";
                }
            }
        }
    }

    private function isMockFactory(CallLike $call): bool
    {
        $name = $call->name ?? null;
        if ($name instanceof Name) {
            $name = new Identifier($name->getLast());
        }

        return $name instanceof Identifier && in_array($name->toLowerString(), [
            'mock', 'spy', 'partialmock', 'createmock', 'getmockbuilder', 'createstub', 'namedmock',
        ], true);
    }

    private function mockTarget(Expr $value): ?string
    {
        if ($value instanceof ClassConstFetch && $value->class instanceof Name
            && $value->name instanceof Identifier && $value->name->toLowerString() === 'class') {
            return $value->class->toString();
        }
        if ($value instanceof String_) {
            return $value->value;
        }
        if ($value instanceof Concat) {
            return $this->mockTarget($value->left) . $this->mockTarget($value->right);
        }

        return null;
    }

    private function canBeReadonly(Class_ $class): bool
    {
        if (!$class->name || $class->extends || $class->isReadonly() || $class->isAbstract()
            || $class->getTraitUses() || $class->getMethod('__set')) {
            return false;
        }
        foreach ($class->attrGroups as $group) {
            foreach ($group->attrs as $attribute) {
                if ($attribute->name->toLowerString() === 'allowdynamicproperties') {
                    return false;
                }
            }
        }

        $properties = $class->getProperties();
        foreach ($class->getMethod('__construct')?->params ?? [] as $param) {
            if ($param->isPromoted()) {
                $properties[] = $param;
            }
        }
        foreach ($properties as $property) {
            if (!$property->isReadonly()) {
                return false;
            }
        }

        return $properties !== [];
    }

    public function errors(): array
    {
        return array_merge($this->errors, array_values(array_diff_key($this->candidates, $this->extended)));
    }
}
