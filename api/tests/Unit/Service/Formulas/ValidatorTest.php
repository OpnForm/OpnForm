<?php

use App\Service\Formulas\Validator;

describe('Formula Validator', function (): void {
    describe('syntax validation', function (): void {
        it('validates correct syntax', function (): void {
            $validator = new Validator();
            $result = $validator->validate('1 + 2');
            expect($result->valid)->toBe(true);
            expect($result->errors)->toHaveCount(0);
        });

        it('rejects empty formulas', function (): void {
            $validator = new Validator();
            $result = $validator->validate('');
            expect($result->valid)->toBe(false);
            expect($result->errors[0]['message'])->toContain('empty');
        });

        it('rejects whitespace-only formulas', function (): void {
            $validator = new Validator();
            $result = $validator->validate('   ');
            expect($result->valid)->toBe(false);
        });

        it('rejects invalid syntax', function (): void {
            $validator = new Validator();
            $result = $validator->validate('1 + + 2');
            expect($result->valid)->toBe(false);
        });

        it('rejects unterminated strings', function (): void {
            $validator = new Validator();
            $result = $validator->validate('"unterminated');
            expect($result->valid)->toBe(false);
        });
    });

    describe('field reference validation', function (): void {
        it('validates known field references', function (): void {
            $fields = [
                ['id' => 'field1', 'name' => 'Field 1'],
                ['id' => 'field2', 'name' => 'Field 2']
            ];
            $validator = new Validator(['availableFields' => $fields]);
            $result = $validator->validate('{field1} + {field2}');
            expect($result->valid)->toBe(true);
        });

        it('rejects unknown field references', function (): void {
            $fields = [
                ['id' => 'field1', 'name' => 'Field 1']
            ];
            $validator = new Validator(['availableFields' => $fields]);
            $result = $validator->validate('{unknown_field}');
            expect($result->valid)->toBe(false);
            expect($result->errors[0]['message'])->toContain('Unknown field');
        });

        it('suggests similar field names', function (): void {
            $fields = [
                ['id' => 'field1', 'name' => 'Field 1'],
                ['id' => 'field2', 'name' => 'Field 2']
            ];
            $validator = new Validator(['availableFields' => $fields]);
            $result = $validator->validate('{field}');
            expect($result->valid)->toBe(false);
            expect($result->errors[0]['message'])->toContain('Did you mean');
        });
    });

    describe('function validation', function (): void {
        it('validates known functions', function (): void {
            $validator = new Validator();
            $result = $validator->validate('SUM(1, 2, 3)');
            expect($result->valid)->toBe(true);
        });

        it('rejects unknown functions', function (): void {
            $validator = new Validator();
            $result = $validator->validate('UNKNOWN_FUNC()');
            expect($result->valid)->toBe(false);
            expect($result->errors[0]['message'])->toContain('Unknown function');
        });

        it('suggests similar function names', function (): void {
            $validator = new Validator();
            $result = $validator->validate('SUMM(1, 2)');
            expect($result->valid)->toBe(false);
            expect($result->errors[0]['message'])->toContain('Did you mean');
        });

        it('rejects function calls with too few arguments', function (): void {
            $validator = new Validator([
                'availableFields' => [['id' => 'field1', 'name' => 'Field 1']],
            ]);
            $result = $validator->validate('MOD({field1})');

            expect($result->valid)->toBe(false);
            expect($result->errors[0]['message'])->toBe('Function MOD() requires exactly 2 arguments, but got 1.');
        });

        it('rejects function calls with too many arguments', function (): void {
            $validator = new Validator([
                'availableFields' => [['id' => 'field1', 'name' => 'Field 1']],
            ]);
            $result = $validator->validate('COUNT({field1}, 1)');

            expect($result->valid)->toBe(false);
            expect($result->errors[0]['message'])->toBe('Function COUNT() accepts at most 1 argument, but got 2.');
        });
    });

    describe('computed variable validation', function (): void {
        it('validates references to computed variables', function (): void {
            $fields = [['id' => 'field1', 'name' => 'Field 1']];
            $variables = [
                ['id' => 'cv_var1', 'name' => 'Variable 1'],
                ['id' => 'cv_var2', 'name' => 'Variable 2']
            ];

            $validator = new Validator([
                'availableFields' => $fields,
                'availableVariables' => $variables
            ]);
            $result = $validator->validate('{cv_var1} + {field1}');
            expect($result->valid)->toBe(true);
        });

        it('detects self-reference', function (): void {
            $fields = [['id' => 'field1', 'name' => 'Field 1']];
            $variables = [['id' => 'cv_var1', 'name' => 'Variable 1']];

            $validator = new Validator([
                'availableFields' => $fields,
                'availableVariables' => $variables,
                'currentVariableId' => 'cv_var1'
            ]);
            $result = $validator->validate('{cv_var1} + 1');
            expect($result->valid)->toBe(false);
            expect($result->errors[0]['message'])->toContain('reference itself');
        });
    });

    describe('extractFieldReferences', function (): void {
        it('extracts field IDs from formula', function (): void {
            $refs = Validator::extractFieldReferences('{field1} + {field2} * {field3}');
            expect($refs)->toContain('field1');
            expect($refs)->toContain('field2');
            expect($refs)->toContain('field3');
        });

        it('handles formulas without field references', function (): void {
            $refs = Validator::extractFieldReferences('1 + 2 + 3');
            expect($refs)->toHaveCount(0);
        });

        it('handles duplicate field references', function (): void {
            $refs = Validator::extractFieldReferences('{field1} + {field1}');
            expect(count($refs))->toBe(2);
        });
    });
});
