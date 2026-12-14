<?php

use App\Service\OpenAi\GptCompleter;

it('rejects a JSON request with no parsing attempts configured', function () {
    $completer = new GptCompleter('test-model', 'test-key', retries: 0);

    expect(fn () => $completer->getArray())
        ->toThrow(InvalidArgumentException::class, 'At least one JSON parsing attempt is required.');
});
