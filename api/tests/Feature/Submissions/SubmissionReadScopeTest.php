<?php

use App\Service\Forms\FormExportService;

it('requires forms-read for form and submission data', function (string $operation, array $abilities, int $status): void {
    $user = $this->createUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user));
    $this->withToken($user->createToken('Read scope test', $abilities)->plainTextToken);

    $response = match ($operation) {
        'form' => $this->getJson(route('open.forms.show', $form->slug)),
        'list' => $this->getJson(route('open.forms.submissions.index', $form)),
        'csv', 'xlsx' => $this->postJson(route('open.forms.submissions.export', $form), [
            'columns' => ['created_at' => true],
            'format' => $operation,
        ]),
    };

    $response->assertStatus($status);
})->with(['form', 'list', 'csv', 'xlsx'])->with([
    'integration only' => [['manage-integrations'], 403],
    'read only' => [['forms-read'], 200],
    'combined' => [['manage-integrations', 'forms-read'], 200],
]);

it('checks read access before validating or scheduling exports', function (array $columns): void {
    $this->mock(FormExportService::class)->shouldNotReceive('shouldExportAsync');
    $user = $this->createUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user));
    $this->withToken($user->createToken('Integration', ['manage-integrations'])->plainTextToken)
        ->postJson(route('open.forms.submissions.export', $form), ['columns' => $columns])
        ->assertForbidden();
})->with([
    'invalid request' => [[]],
    'valid request' => [['created_at' => true]],
]);

it('allows integration-only tokens to list integrations', function (): void {
    $user = $this->createUser();
    $form = $this->createForm($user, $this->createUserWorkspace($user));

    $this->withToken($user->createToken('Integration', ['manage-integrations'])->plainTextToken)
        ->getJson(route('open.forms.integrations.index', $form))
        ->assertOk();
});
