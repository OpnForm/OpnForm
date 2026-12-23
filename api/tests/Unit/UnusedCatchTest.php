<?php

use Tests\Lint\NativeDeclarations;

it('only flags unused exception bindings and respects uses after the catch', function (): void {
    $lint = new NativeDeclarations();
    $lint->inspect('app/Example.php', <<<'CODE'
        <?php
        function unused(): void { try {} catch (Exception $unused) {} }
        function used(): void { try {} catch (Exception $e) { throw $e; } }
        function later(): void { try {} catch (Exception $e) {} report($e); }
        function dynamic(): void { try {} catch (Exception $e) { compact('e'); } }
        function omitted(): void { try {} catch (Exception) {} }
        function outer(): void { $fn = function (): void { try {} catch (Exception $inner) {} }; }
        function capture(?Exception &$error): void { try {} catch (Exception $error) {} }
        CODE);

    expect($lint->errors())->toBe([
        'app/Example.php:2 Remove unused catch variable $unused.',
        'app/Example.php:5 Use an array literal instead of compact().',
        'app/Example.php:7 Remove unused catch variable $inner.',
    ]);
});
