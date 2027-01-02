<?php

use Tests\Lint\NativeDeclarations;

it('requires typed callbacks and class constants, including in test code', function (): void {
    $lint = new NativeDeclarations();
    $lint->inspect('tests/Example.php', <<<'CODE'
        <?php
        class Example { public const LABEL = 'label'; }
        $void = function () {};
        $map = fn ($value) => $value;
        $typed = static fn (): int => 1;
        $callback = static function (): void {};
        interface Contract { public const int NUMBER = 1; }
        CODE);

    expect($lint->errors())->toBe([
        'tests/Example.php:2 Declare a native type for class constant LABEL.',
        'tests/Example.php:3 Declare a native return type for this closure.',
        'tests/Example.php:4 Declare a native return type for this arrow function.',
    ]);
});

it('only suggests readonly for stateful classes compatible with inheritance and test doubles', function (): void {
    $lint = new NativeDeclarations();
    $lint->inspect('app/Models.php', <<<'CODE'
        <?php
        namespace App;
        class Eligible { public function __construct(private readonly int $id) {} }
        class AlsoEligible { public readonly int $id; }
        class Mutable { private int $id; }
        class Stateless {}
        class Base { public readonly int $id; }
        class Mocked { public readonly int $id; }
        class Partial { public readonly int $id; }
        class PartialString { public readonly int $id; }
        class PartialClass { public readonly int $id; }
        class Fake { public readonly int $id; }
        class WithStatic { public static int $count; public readonly int $id; }
        class WithTrait { use ExampleTrait; public readonly int $id; }
        #[\AllowDynamicProperties] class Dynamic { public readonly int $id; }
        readonly class Done { public int $id; }
        CODE);
    $lint->inspect('tests/Example.php', <<<'CODE'
        <?php
        namespace Tests;
        use App\Mocked as Service;
        class Child extends \App\Base { public readonly int $other; }
        \Mockery::mock(Service::class);
        $this->partialMock(\App\Partial::class);
        \Mockery::spy('App\Fake');
        \Mockery::mock('App\PartialString[run]');
        \Mockery::mock(\App\PartialClass::class . '[run]');
        CODE);

    expect($lint->errors())->toBe([
        'app/Models.php:3 Declare class Eligible readonly.',
        'app/Models.php:4 Declare class AlsoEligible readonly.',
    ]);
});

it('requires first-class callables over function name strings, in positional and named arguments', function (): void {
    $lint = new NativeDeclarations();
    $lint->inspect('tests/Example.php', <<<'CODE'
        <?php
        array_map('intval', ['3']);
        array_filter(['3'], 'strlen');
        array_map(array: ['3'], callback: 'intval');
        array_filter(callback: 'strlen', array: ['3']);
        array_map(intval(...), ['3']);
        array_map(array: ['3'], callback: intval(...));
        array_filter(callback: strlen(...), array: ['3']);
        CODE);

    expect($lint->errors())->toBe([
        'tests/Example.php:2 Use the first-class callable intval(...) over a function name string.',
        'tests/Example.php:3 Use the first-class callable strlen(...) over a function name string.',
        'tests/Example.php:4 Use the first-class callable intval(...) over a function name string.',
        'tests/Example.php:5 Use the first-class callable strlen(...) over a function name string.',
    ]);
});
