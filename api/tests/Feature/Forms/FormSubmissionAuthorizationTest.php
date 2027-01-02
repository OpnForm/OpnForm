<?php

it('rejects destroyMulti submission ids that do not belong to the target form', function (): void {
    $user = $this->actingAsProUser();
    $workspace = $this->createUserWorkspace($user);
    $formA = $this->createForm($user, $workspace);
    $formB = $this->createForm($user, $workspace);

    $ownSubmission = $formA->submissions()->create();
    $foreignSubmission = $formB->submissions()->create();

    $this->postJson(route('open.forms.submissions.destroy-multi', $formA), [
        'submissionIds' => [$ownSubmission->id, $foreignSubmission->id],
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['submissionIds.1']);

    expect($formA->submissions()->sole()->id)->toBe($ownSubmission->id)
        ->and($formB->submissions()->sole()->id)->toBe($foreignSubmission->id);
});
