<?php

use App\Models\Integration\FormZapierWebhook;

it('returns only the saved webhook id when a workspace member creates a Zapier hook', function (): void {
    $admin = $this->createProUser();
    $workspace = $this->createUserWorkspace($admin);
    $form = $this->createForm($admin, $workspace);
    $member = $this->createUser();
    $workspace->users()->attach($member, ['role' => 'user']);
    $this->actingAsUser($member);

    $response = $this->postJson(route('open.forms.integrations.zapier-hooks.store'), [
        'form_slug' => $form->slug,
        'hook_url' => 'https://zapier.com/hook/test',
    ])->assertOk();

    $hook = FormZapierWebhook::where('form_id', $form->id)->sole();
    $response->assertExactJson([
        'type' => 'success',
        'message' => 'Webhook created.',
        'hook' => ['id' => $hook->id],
    ]);
});
