<?php

use Symfony\Component\Process\Process;

it('checks native method signatures and return contracts with the project PHPStan configuration', function () {
    $fixture = __DIR__ . '/method-types.php.stub';
    $process = new Process([
        PHP_BINARY, 'vendor/bin/phpstan', 'analyse', '--no-progress', '--error-format=json', '--memory-limit=1G', $fixture,
    ], dirname(__DIR__, 3));

    $process->run();
    $report = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    $messages = $report['files'][$fixture]['messages'];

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
