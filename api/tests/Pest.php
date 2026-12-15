<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "uses()" function to bind a different classes or traits.
|
*/

use App\Models\Forms\Form;
use App\Models\User;
use App\Models\Workspace;

uses(\Tests\TestCase::class)->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function (): \Pest\Expectation {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function createUserWorkspace(User $user): Workspace
{
    return test()->createUserWorkspace($user);
}

function createForm(User $user, Workspace $workspace, array $data = []): Form
{
    return test()->createForm($user, $workspace, $data);
}

// Make the tested limit independent of memory retained by other tests in this worker.
function withEmailMemoryHeadroom(int $mebibytes, Closure $callback): mixed
{
    // Collect earlier messages now so the in-flight check cannot reclaim extra headroom.
    gc_collect_cycles();
    gc_mem_caches();
    $previous = ini_set('memory_limit', (string) (memory_get_usage(true) + $mebibytes * 1024 * 1024));
    try {
        return $callback();
    } finally {
        // Release large MIME buffers before restoring a smaller worker limit.
        gc_collect_cycles();
        gc_mem_caches();
        ini_set('memory_limit', $previous);
    }
}
