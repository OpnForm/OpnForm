<?php

use App\Models\User;

it('allows a writable member to move a form between workspaces', function (): void {
    $owner = $this->createUser();
    $source = $this->createUserWorkspace($owner);
    $destination = $this->createUserWorkspace($owner);
    $form = $this->createForm($owner, $source);
    $member = $this->createUser();
    $member->workspaces()->attach([
        $source->id => ['role' => User::ROLE_USER],
        $destination->id => ['role' => User::ROLE_USER],
    ]);
    $this->actingAs($member, 'api');

    $this->postJson(route('open.forms.workspace.update', [$form, $destination]))
        ->assertOk()
        ->assertJsonPath('message', 'Form workspace updated successfully.');

    $movedForm = $form->fresh();
    expect($movedForm->workspace_id)->toBe($destination->id)
        ->and($movedForm->creator_id)->toBe($member->id);
});

it('rejects moving a form into a readonly workspace', function (): void {
    $owner = $this->createUser();
    $source = $this->createUserWorkspace($owner);
    $destination = $this->createUserWorkspace($owner);
    $form = $this->createForm($owner, $source);
    $member = $this->createUser();
    $member->workspaces()->attach([
        $source->id => ['role' => User::ROLE_USER],
        $destination->id => ['role' => User::ROLE_READONLY],
    ]);
    $this->actingAs($member, 'api');

    $this->postJson(route('open.forms.workspace.update', [$form, $destination]))
        ->assertForbidden();

    $unchangedForm = $form->fresh();
    expect($unchangedForm->workspace_id)->toBe($source->id)
        ->and($unchangedForm->creator_id)->toBe($owner->id);
});

it('rejects moving a form from a readonly workspace', function (): void {
    $owner = $this->createUser();
    $source = $this->createUserWorkspace($owner);
    $destination = $this->createUserWorkspace($owner);
    $form = $this->createForm($owner, $source);
    $member = $this->createUser();
    $member->workspaces()->attach([
        $source->id => ['role' => User::ROLE_READONLY],
        $destination->id => ['role' => User::ROLE_USER],
    ]);
    $this->actingAs($member, 'api');

    $this->postJson(route('open.forms.workspace.update', [$form, $destination]))
        ->assertForbidden();

    expect($form->fresh()->workspace_id)->toBe($source->id);
});

it('rejects moving a form without access to its source workspace', function (): void {
    $owner = $this->createUser();
    $source = $this->createUserWorkspace($owner);
    $form = $this->createForm($owner, $source);
    $otherUser = $this->createUser();
    $destination = $this->createUserWorkspace($otherUser);
    $this->actingAs($otherUser, 'api');

    $this->postJson(route('open.forms.workspace.update', [$form, $destination]))
        ->assertForbidden();

    $unchangedForm = $form->fresh();
    expect($unchangedForm->workspace_id)->toBe($source->id)
        ->and($unchangedForm->creator_id)->toBe($owner->id);
});


it('rejects moving a form into a workspace without membership', function (): void {
    $owner = $this->createUser();
    $source = $this->createUserWorkspace($owner);
    $form = $this->createForm($owner, $source);
    $member = $this->createUser();
    $member->workspaces()->attach($source->id, ['role' => User::ROLE_USER]);
    $destinationOwner = $this->createUser();
    $destination = $this->createUserWorkspace($destinationOwner);
    $this->actingAs($member, 'api');

    $this->postJson(route('open.forms.workspace.update', [$form, $destination]))
        ->assertForbidden();

    $unchangedForm = $form->fresh();
    expect($unchangedForm->workspace_id)->toBe($source->id)
        ->and($unchangedForm->creator_id)->toBe($owner->id);
});
