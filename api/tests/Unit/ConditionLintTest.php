<?php

use Symfony\Component\Process\Process;
use Tests\Lint\NativeDeclarations;

it('requires strict empty array comparisons only on definitely defined arrays', function (): void {
    $fixture = __DIR__ . '/PHPStan/empty-array.php.stub';
    $process = new Process([
        PHP_BINARY, 'vendor/bin/phpstan', 'analyse', '--no-progress', '--error-format=json', '--memory-limit=1G', $fixture,
    ], dirname(__DIR__, 2));
    $process->run();
    $report = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    $messages = $report['files'][$fixture]['messages'];

    expect($report['errors'])->toBeEmpty()
        ->and(array_column($messages, 'identifier'))->toBe(array_fill(0, 3, 'opnform.emptyArray'))
        ->and(array_column($messages, 'line'))->toBe([8, 9, 12]);
});

it('limits membership checks to literal strings and stable comparisons', function (): void {
    $lint = new NativeDeclarations();
    $lint->inspect('app/Example.php', <<<'CODE'
        <?php
        in_array($x, ['one']);
        in_array($x, ['one'], true);
        $x === 'a' || $x === 'b' || $x === 'c';
        $x === 'a' || $x === 'b' || $y === 'c';
        $x == 'a' || $x == 'b' || $x == 'c';
        nextValue() === 'a' || nextValue() === 'b' || nextValue() === 'c';
        in_array($x, [...$values]);
        in_array($x, ['a'], $strict);
        in_array($x, ['a', 'b'], true);
        CODE);

    expect($lint->errors())->toHaveCount(3);
    foreach ([2, 3, 4] as $index => $line) {
        expect($lint->errors()[$index])->toStartWith("app/Example.php:{$line} ");
    }
});
