<?php

use Symfony\Component\Process\Process;

it('checks native method signatures and return contracts with the project PHPStan configuration', function (): void {
    $fixture = __DIR__ . '/method-types.php.stub';
    $readonly = __DIR__ . '/readonly.php.stub';
    $process = new Process([
        PHP_BINARY, 'vendor/bin/phpstan', 'analyse', '--no-progress', '--error-format=json', '--memory-limit=1G', $fixture, $readonly,
    ], dirname(__DIR__, 3));

    $process->run();
    $report = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    $messages = $report['files'][$fixture]['messages'];

    expect(array_column($report['files'][$readonly]['messages'], 'message'))->toEqualCanonicalizing([
        'Declare private property $once readonly.',
        'Declare private property $stable readonly.',
        'Declare private property $label readonly.',
        'Declare private property $id readonly.',
    ]);

    expect($process->getExitCode())->toBe(1)
        ->and($report['errors'])->toBeEmpty()
        ->and(array_column($messages, 'identifier'))->toEqualCanonicalizing([
            'opnform.returnType',
            'opnform.privateParameterType',
            'return.phpDocType',
            'staticMethod.void',
        ])
        ->and(array_column($messages, 'message', 'identifier')['opnform.privateParameterType'])
        ->toContain('$value', 'Example::format()');
});
