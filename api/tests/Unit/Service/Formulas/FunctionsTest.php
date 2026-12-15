<?php

use App\Service\Formulas\Functions\MathFunctions;
use App\Service\Formulas\Functions\TextFunctions;
use App\Service\Formulas\Functions\LogicFunctions;

describe('Formula Functions', function (): void {
    describe('Math Functions', function (): void {
        describe('SUM', function (): void {
            it('adds numbers', function (): void {
                expect(MathFunctions::SUM([1, 2, 3]))->toBe(6.0);
            });

            it('handles empty input', function (): void {
                expect(MathFunctions::SUM([]))->toBe(0.0);
            });

            it('ignores non-numeric values', function (): void {
                expect(MathFunctions::SUM([1, 'invalid', 2, null, 3]))->toBe(6.0);
            });

            it('flattens arrays', function (): void {
                expect(MathFunctions::SUM([[1, 2], [3, 4]]))->toBe(10.0);
            });
        });

        describe('AVERAGE', function (): void {
            it('calculates mean', function (): void {
                expect(MathFunctions::AVERAGE([1, 2, 3, 4, 5]))->toBe(3.0);
            });

            it('returns null for empty input', function (): void {
                expect(MathFunctions::AVERAGE([]))->toBe(null);
            });
        });

        describe('MIN/MAX', function (): void {
            it('finds minimum', function (): void {
                expect(MathFunctions::MIN([5, 3, 8, 1]))->toBe(1.0);
            });

            it('finds maximum', function (): void {
                expect(MathFunctions::MAX([5, 3, 8, 1]))->toBe(8.0);
            });
        });

        describe('ROUND', function (): void {
            it('rounds to integer by default', function (): void {
                expect(MathFunctions::ROUND(3.7))->toBe(4.0);
                expect(MathFunctions::ROUND(3.2))->toBe(3.0);
            });

            it('rounds to specified decimals', function (): void {
                expect(MathFunctions::ROUND(3.14159, 2))->toBe(3.14);
                expect(MathFunctions::ROUND(3.14159, 4))->toBe(3.1416);
            });
        });

        describe('FLOOR/CEIL', function (): void {
            it('floors down', function (): void {
                expect(MathFunctions::FLOOR(3.7))->toBe(3.0);
            });

            it('ceils up', function (): void {
                expect(MathFunctions::CEIL(3.2))->toBe(4.0);
            });
        });

        describe('ABS', function (): void {
            it('returns absolute value', function (): void {
                expect(MathFunctions::ABS(-5))->toBe(5.0);
                expect(MathFunctions::ABS(5))->toBe(5.0);
            });
        });

        describe('MOD', function (): void {
            it('returns remainder', function (): void {
                expect(MathFunctions::MOD(10, 3))->toBe(1.0);
            });

            it('returns null for division by zero', function (): void {
                expect(MathFunctions::MOD(10, 0))->toBe(null);
            });
        });

        describe('POWER', function (): void {
            it('raises to power', function (): void {
                expect(MathFunctions::POWER(2, 3))->toBe(8.0);
            });
        });

        describe('SQRT', function (): void {
            it('returns square root', function (): void {
                expect(MathFunctions::SQRT(16))->toBe(4.0);
            });

            it('returns null for negative numbers', function (): void {
                expect(MathFunctions::SQRT(-1))->toBe(null);
            });
        });
    });

    describe('Text Functions', function (): void {
        describe('CONCAT', function (): void {
            it('joins strings', function (): void {
                expect(TextFunctions::CONCAT('Hello', ' ', 'World'))->toBe('Hello World');
            });

            it('converts non-strings', function (): void {
                expect(TextFunctions::CONCAT('Value: ', 42))->toBe('Value: 42');
            });
        });

        describe('UPPER/LOWER', function (): void {
            it('converts to uppercase', function (): void {
                expect(TextFunctions::UPPER('hello'))->toBe('HELLO');
            });

            it('converts to lowercase', function (): void {
                expect(TextFunctions::LOWER('HELLO'))->toBe('hello');
            });
        });

        describe('TRIM', function (): void {
            it('removes leading/trailing whitespace', function (): void {
                expect(TextFunctions::TRIM('  hello  '))->toBe('hello');
            });
        });

        describe('LEFT/RIGHT/MID', function (): void {
            it('gets left characters', function (): void {
                expect(TextFunctions::LEFT('Hello', 2))->toBe('He');
            });

            it('gets right characters', function (): void {
                expect(TextFunctions::RIGHT('Hello', 2))->toBe('lo');
            });

            it('gets middle characters (1-indexed)', function (): void {
                expect(TextFunctions::MID('Hello', 2, 3))->toBe('ell');
            });
        });

        describe('LEN', function (): void {
            it('returns string length', function (): void {
                expect(TextFunctions::LEN('Hello'))->toBe(5);
                expect(TextFunctions::LEN(''))->toBe(0);
            });
        });

        describe('SUBSTITUTE', function (): void {
            it('replaces all occurrences', function (): void {
                expect(TextFunctions::SUBSTITUTE('hello hello', 'hello', 'hi'))->toBe('hi hi');
            });

            it('replaces specific instance', function (): void {
                expect(TextFunctions::SUBSTITUTE('hello hello hello', 'hello', 'hi', 2))->toBe('hello hi hello');
            });
        });

        describe('REPT', function (): void {
            it('repeats text N times', function (): void {
                expect(TextFunctions::REPT('ab', 3))->toBe('ababab');
            });

            it('returns empty string for negative count', function (): void {
                expect(TextFunctions::REPT('ab', -1))->toBe('');
            });

            it('limits repetitions to 100 to prevent memory abuse', function (): void {
                $result = TextFunctions::REPT('x', 200);
                expect(strlen($result))->toBe(100);
            });
        });
    });

    describe('Logic Functions', function (): void {
        describe('IF', function (): void {
            it('returns true value when condition is true', function (): void {
                expect(LogicFunctions::IF(true, 'yes', 'no'))->toBe('yes');
            });

            it('returns false value when condition is false', function (): void {
                expect(LogicFunctions::IF(false, 'yes', 'no'))->toBe('no');
            });

            it('treats non-empty strings as truthy', function (): void {
                expect(LogicFunctions::IF('hello', 'yes', 'no'))->toBe('yes');
            });

            it('treats empty string as falsy', function (): void {
                expect(LogicFunctions::IF('', 'yes', 'no'))->toBe('no');
            });
        });

        describe('AND', function (): void {
            it('returns true when all conditions are true', function (): void {
                expect(LogicFunctions::AND(true, true, true))->toBe(true);
            });

            it('returns false when any condition is false', function (): void {
                expect(LogicFunctions::AND(true, false, true))->toBe(false);
            });
        });

        describe('OR', function (): void {
            it('returns true when any condition is true', function (): void {
                expect(LogicFunctions::OR(false, true, false))->toBe(true);
            });

            it('returns false when all conditions are false', function (): void {
                expect(LogicFunctions::OR(false, false, false))->toBe(false);
            });
        });

        describe('NOT', function (): void {
            it('negates boolean', function (): void {
                expect(LogicFunctions::NOT(true))->toBe(false);
                expect(LogicFunctions::NOT(false))->toBe(true);
            });
        });

        describe('XOR', function (): void {
            it('returns true for odd number of true values', function (): void {
                expect(LogicFunctions::XOR(true, false))->toBe(true);
            });

            it('returns false for even number of true values', function (): void {
                expect(LogicFunctions::XOR(true, true))->toBe(false);
            });
        });

        describe('ISBLANK', function (): void {
            it('returns true for blank values', function (): void {
                expect(LogicFunctions::ISBLANK(''))->toBe(true);
                expect(LogicFunctions::ISBLANK(null))->toBe(true);
            });

            it('returns false for non-blank values', function (): void {
                expect(LogicFunctions::ISBLANK('hello'))->toBe(false);
                expect(LogicFunctions::ISBLANK(0))->toBe(false);
            });
        });

        describe('ISNUMBER', function (): void {
            it('returns true for numbers', function (): void {
                expect(LogicFunctions::ISNUMBER(42))->toBe(true);
                expect(LogicFunctions::ISNUMBER('42'))->toBe(true);
            });

            it('returns false for non-numbers', function (): void {
                expect(LogicFunctions::ISNUMBER('hello'))->toBe(false);
            });
        });

        describe('ISTEXT', function (): void {
            it('returns true for non-empty strings', function (): void {
                expect(LogicFunctions::ISTEXT('hello'))->toBe(true);
            });

            it('returns false for empty string or non-strings', function (): void {
                expect(LogicFunctions::ISTEXT(''))->toBe(false);
                expect(LogicFunctions::ISTEXT(42))->toBe(false);
            });
        });

        describe('IFBLANK', function (): void {
            it('returns fallback for blank values', function (): void {
                expect(LogicFunctions::IFBLANK('', 'default'))->toBe('default');
                expect(LogicFunctions::IFBLANK(null, 'default'))->toBe('default');
            });

            it('returns value for non-blank values', function (): void {
                expect(LogicFunctions::IFBLANK('hello', 'default'))->toBe('hello');
            });
        });

        describe('COALESCE', function (): void {
            it('returns first non-blank value', function (): void {
                expect(LogicFunctions::COALESCE('', null, 'third', 'fourth'))->toBe('third');
            });

            it('returns null if all blank', function (): void {
                expect(LogicFunctions::COALESCE('', null, ''))->toBe(null);
            });
        });

        describe('SWITCH', function (): void {
            it('returns matching case result', function (): void {
                expect(LogicFunctions::SWITCH('A', 'A', 4, 'B', 3, 'C', 2, 0))->toBe(4);
                expect(LogicFunctions::SWITCH('B', 'A', 4, 'B', 3, 'C', 2, 0))->toBe(3);
            });

            it('returns default when no match', function (): void {
                expect(LogicFunctions::SWITCH('D', 'A', 4, 'B', 3, 'C', 2, 0))->toBe(0);
            });
        });

        describe('CHOOSE', function (): void {
            it('returns value at index (1-indexed)', function (): void {
                expect(LogicFunctions::CHOOSE(2, 'a', 'b', 'c'))->toBe('b');
            });

            it('returns null for invalid index', function (): void {
                expect(LogicFunctions::CHOOSE(0, 'a', 'b', 'c'))->toBe(null);
                expect(LogicFunctions::CHOOSE(5, 'a', 'b', 'c'))->toBe(null);
            });
        });
    });
});
