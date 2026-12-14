<?php

use App\Models\User;
use Tymon\JWTAuth\JWT;

it('issues a JWT with the correct impersonation claims', function (string $role, string $claim): void {
    $actor = User::factory()->create();
    $target = User::factory()->create();
    config(["opnform.{$role}_emails" => [$actor->email]]);

    $response = $this->actingAs($actor)
        ->getJson("/moderator/impersonate/{$target->id}")
        ->assertSuccessful()
        ->assertJsonPath('token_type', 'bearer');

    $payload = app(JWT::class)->setToken($response->json('token'))->getPayload();
    expect($payload->get('sub'))->toBe((string) $target->id)
        ->and($payload->get('impersonator_id'))->toBe($actor->id)
        ->and($payload->get($claim))->toBeTrue()
        ->and($response->json('expires_in'))->toBeGreaterThan(0);
})->with([
    ['admin', 'admin_impersonating'],
    ['moderator', 'impersonating'],
]);
