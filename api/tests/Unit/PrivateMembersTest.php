<?php

use Tests\Lint\NativeDeclarations;

it('checks ordinary and promoted private properties and unused private arguments', function (): void {
    $lint = new NativeDeclarations();
    $lint->inspect('app/Example.php', <<<'CODE'
        <?php
        class Example {
            private $untyped;
            private ?int $typed = null;
            public function __construct(private $promoted) {}
            private function run(int $unused, int $used): int { return $used; }
            private function dynamic(string $key): array { return compact('key'); }
            public function contract(string $argument): void {}
        }
        CODE);

    expect($lint->errors())->toBe([
        'app/Example.php:7 Use an array literal instead of compact().',
        'app/Example.php:3 Declare a native type for private property $untyped.',
        'app/Example.php:5 Declare a native type for private property $promoted.',
        'app/Example.php:6 Remove unused parameter $unused from run().',
    ]);
});
