<?php

namespace App\Service\Formulas;

use App\Service\Formulas\Functions\FunctionRegistry;

class Evaluator
{
    private const int MAX_DEPTH = 10;

    private readonly array $context;

    private int $depth = 0;

    public function __construct(array $context = [])
    {
        $this->context = $context;
    }

    public static function evaluate(string $formula, array $context = []): mixed
    {
        try {
            $ast = Parser::parse($formula);
            $evaluator = new self($context);
            return $evaluator->evaluateNode($ast);
        } catch (FormulaException) {
            return null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $node
     */
    public function evaluateNode(array $node): mixed
    {
        return match ($node['type']) {
            'number' => $node['value'],
            'string' => $node['value'],
            'boolean' => $node['value'],
            'field' => $this->evaluateField($node),
            'binary' => $this->evaluateBinary($node),
            'unary' => $this->evaluateUnary($node),
            'function' => $this->evaluateFunction($node),
            default => throw new FormulaException("Unknown node type: {$node['type']}"),
        };
    }

    /**
     * @param array<string, mixed> $node
     */
    private function evaluateField(array $node): mixed
    {
        $fieldId = $node['id'];
        return $this->context[$fieldId] ?? null;
    }

    /**
     * @param array<string, mixed> $node
     */
    private function evaluateBinary(array $node): mixed
    {
        $left = $this->evaluateNode($node['left']);
        $right = $this->evaluateNode($node['right']);
        $operator = $node['operator'];

        // Handle comparison operators
        return match ($operator) {
            '=' => $this->compareEqual($left, $right),
            '<>' => !$this->compareEqual($left, $right),
            '<' => $this->compareLessThan($left, $right),
            '>' => $this->compareGreaterThan($left, $right),
            '<=' => $this->compareLessThanOrEqual($left, $right),
            '>=' => $this->compareGreaterThanOrEqual($left, $right),
            '+' => $this->add($left, $right),
            '-' => $this->subtract($left, $right),
            '*' => $this->multiply($left, $right),
            '/' => $this->divide($left, $right),
            default => throw new FormulaException("Unknown operator: {$operator}"),
        };
    }

    private function add(mixed $left, mixed $right): mixed
    {
        $leftNum = $this->toNumber($left);
        $rightNum = $this->toNumber($right);

        // Form answers arrive as strings, so "100" + "20" must add like it does in the browser
        if ($leftNum !== null && $rightNum !== null) {
            return $leftNum + $rightNum;
        }

        // String concatenation with +
        if (is_string($left) || is_string($right)) {
            return ($left ?? '') . ($right ?? '');
        }

        return null;
    }

    private function subtract(mixed $left, mixed $right): ?float
    {
        $leftNum = $this->toNumber($left);
        $rightNum = $this->toNumber($right);

        if ($leftNum === null || $rightNum === null) {
            return null;
        }

        return $leftNum - $rightNum;
    }

    private function multiply(mixed $left, mixed $right): ?float
    {
        $leftNum = $this->toNumber($left);
        $rightNum = $this->toNumber($right);

        if ($leftNum === null || $rightNum === null) {
            return null;
        }

        return $leftNum * $rightNum;
    }

    private function divide(mixed $left, mixed $right): ?float
    {
        $leftNum = $this->toNumber($left);
        $rightNum = $this->toNumber($right);

        if ($leftNum === null || $rightNum === null || $rightNum == 0) {
            return null;
        }

        return $leftNum / $rightNum;
    }

    /**
     * @param array<string, mixed> $node
     */
    private function evaluateUnary(array $node): mixed
    {
        $operand = $this->evaluateNode($node['operand']);
        $operator = $node['operator'];

        return match ($operator) {
            '-' => $this->toNumber($operand) !== null ? -$this->toNumber($operand) : null,
            'NOT' => !$this->toBoolean($operand),
            default => throw new FormulaException("Unknown unary operator: {$operator}"),
        };
    }

    /**
     * @param array<string, mixed> $node
     */
    private function evaluateFunction(array $node): mixed
    {
        $this->depth++;

        if ($this->depth > self::MAX_DEPTH) {
            $this->depth--;
            throw new FormulaException('Maximum formula nesting depth exceeded');
        }

        try {
            $funcName = strtoupper($node['name']);

            if (!FunctionRegistry::has($funcName)) {
                throw new FormulaException("Unknown function: {$funcName}");
            }

            if ($funcName === 'IF') {
                if (count($node['args']) < 2 || count($node['args']) > 3) {
                    return null;
                }
                $branch = $this->toBoolean($this->evaluateNode($node['args'][0]))
                    ? $node['args'][1] : ($node['args'][2] ?? null);
                return $branch ? $this->evaluateNode($branch) : '';
            }

            // Evaluate all arguments
            $args = array_map(fn ($arg): mixed => $this->evaluateNode($arg), $node['args']);

            return FunctionRegistry::call($funcName, $args);
        } catch (FormulaException $e) {
            throw $e;
        } catch (\Throwable) {
            return null;
        } finally {
            $this->depth--;
        }
    }

    private function toNumber(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return (float) $value;
        }
        if (is_bool($value)) {
            return $value ? 1.0 : 0.0;
        }
        return null;
    }

    private function toBoolean(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }
        if (is_bool($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return $value != 0;
        }
        if (is_string($value)) {
            $lower = strtolower($value);
            if (in_array($lower, ['false', 'no', '0'], true)) {
                return false;
            }
            return true;
        }
        return (bool) $value;
    }

    private function compareEqual(mixed $left, mixed $right): bool
    {
        if ($left === null && $right === null) {
            return true;
        }
        if ($left === null || $right === null) {
            return false;
        }

        // Try numeric comparison first
        $leftNum = $this->toNumber($left);
        $rightNum = $this->toNumber($right);
        if ($leftNum !== null && $rightNum !== null) {
            return $leftNum === $rightNum;
        }

        // String comparison (case-insensitive)
        if (is_string($left) || is_string($right)) {
            return strtolower((string) $left) === strtolower((string) $right);
        }

        return $left === $right;
    }

    private function compareLessThan(mixed $left, mixed $right): bool
    {
        $leftNum = $this->toNumber($left);
        $rightNum = $this->toNumber($right);
        if ($leftNum === null || $rightNum === null) {
            return false;
        }
        return $leftNum < $rightNum;
    }

    private function compareGreaterThan(mixed $left, mixed $right): bool
    {
        $leftNum = $this->toNumber($left);
        $rightNum = $this->toNumber($right);
        if ($leftNum === null || $rightNum === null) {
            return false;
        }
        return $leftNum > $rightNum;
    }

    private function compareLessThanOrEqual(mixed $left, mixed $right): bool
    {
        $leftNum = $this->toNumber($left);
        $rightNum = $this->toNumber($right);
        if ($leftNum === null || $rightNum === null) {
            return false;
        }
        return $leftNum <= $rightNum;
    }

    private function compareGreaterThanOrEqual(mixed $left, mixed $right): bool
    {
        $leftNum = $this->toNumber($left);
        $rightNum = $this->toNumber($right);
        if ($leftNum === null || $rightNum === null) {
            return false;
        }
        return $leftNum >= $rightNum;
    }
}
