<?php

use App\Models\User;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\get;

test('validate auth', function (): void {
    $user = User::factory()->create();

    Sanctum::actingAs($user);

    get(route('zapier.validate'))
        ->assertOk()
        ->assertJson([
            'name' => $user->name,
            'email' => $user->email,
        ]);
});

test('cannot validate auth with incorrect credentials', function (): void {
    get(route('zapier.validate'))
        ->assertUnauthorized();
});
