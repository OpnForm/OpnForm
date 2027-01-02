<?php

use App\Models\PdfTemplate;
use App\Notifications\Forms\FormEmailNotification;
use App\Service\Pdf\PdfGeneratorService;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

function internalFieldsForm($test, array $data = [])
{
    $user = $test->actingAsBusinessUser();
    $workspace = $test->createUserWorkspace($user);

    return $test->createForm($user, $workspace, array_merge([
        'editable_submissions' => true,
        'properties' => [
            ['id' => 'name', 'name' => 'Name', 'type' => 'text', 'hidden' => false, 'required' => true],
            ['id' => 'review', 'name' => 'Review status', 'type' => 'text', 'hidden' => true, 'internal' => true],
        ],
    ], $data));
}

it('drops what a respondent sends for an internal field', function (): void {
    $form = internalFieldsForm($this);

    $this->postJson(route('forms.answer', $form->slug), ['name' => 'Jo', 'review' => 'Approved'])
        ->assertSuccessful();

    expect($form->submissions()->first()->data)->not->toHaveKey('review');
});

it('gives an internal field its default value on a new submission', function (): void {
    $form = internalFieldsForm($this, ['properties' => [
        ['id' => 'name', 'name' => 'Name', 'type' => 'text', 'hidden' => false, 'required' => true],
        ['id' => 'review', 'name' => 'Review status', 'type' => 'text', 'hidden' => true, 'internal' => true, 'prefill' => 'Pending'],
    ]]);

    $this->postJson(route('forms.answer', $form->slug), ['name' => 'Jo', 'review' => 'Approved'])
        ->assertSuccessful();

    expect($form->submissions()->first()->data['review'])->toBe('Pending');
});

it('lets the form owner write an internal field', function (): void {
    $form = internalFieldsForm($this);
    $this->postJson(route('forms.answer', $form->slug), ['name' => 'Jo'])->assertSuccessful();
    $submission = $form->submissions()->first();

    $this->putJson(route('open.forms.submissions.update', [
        'form' => $form,
        'submission_id' => $submission->id,
    ]), ['name' => 'Jo', 'review' => 'Approved'])->assertSuccessful();

    expect($submission->fresh()->data['review'])->toBe('Approved');
});

it('keeps an internal field when the respondent edits their submission', function (): void {
    $form = internalFieldsForm($this);
    $submissionId = $this->postJson(route('forms.answer', $form->slug), ['name' => 'Jo'])
        ->assertSuccessful()
        ->json('submission_id');
    $submission = $form->submissions()->first();
    $submission->update(['data' => array_merge($submission->data, ['review' => 'Approved'])]);

    $this->postJson(route('forms.answer', $form->slug), [
        'submission_id' => $submissionId,
        'name' => 'Joanna',
        'review' => 'Rejected',
    ])->assertSuccessful();

    expect($submission->fresh()->data)->toMatchArray(['name' => 'Joanna', 'review' => 'Approved']);
});

it('does not show internal fields or their answers to respondents', function (): void {
    $form = internalFieldsForm($this);
    $submissionId = $this->postJson(route('forms.answer', $form->slug), ['name' => 'Jo'])
        ->assertSuccessful()
        ->json('submission_id');
    $submission = $form->submissions()->first();
    $submission->update(['data' => array_merge($submission->data, ['review' => 'Approved'])]);

    $owner = $this->getJson(route('forms.show', $form->slug))->assertOk();
    expect(collect($owner->json('properties'))->pluck('id'))->toContain('review');

    $this->actingAsGuest();
    $guest = $this->getJson(route('forms.show', $form->slug))->assertOk();
    expect(collect($guest->json('properties'))->pluck('id')->all())->toBe(['name']);

    $fetched = $this->getJson(route('forms.fetchSubmission', [$form->slug, $submissionId]))->assertOk();
    expect($fetched->json('data'))->toHaveKey('name')->not->toHaveKey('review');
});

/**
 * A form with an email field, whose submission the team has reviewed, edited again by its respondent.
 */
function editReviewedSubmission($test, array $formData = [], array $answers = [])
{
    $form = internalFieldsForm($test, array_merge(['properties' => [
        ['id' => 'name', 'name' => 'Name', 'type' => 'text', 'hidden' => false, 'required' => true],
        ['id' => 'email', 'name' => 'Email', 'type' => 'email', 'hidden' => false],
        ['id' => 'review', 'name' => 'Review status', 'type' => 'text', 'hidden' => true, 'internal' => true],
    ]], $formData));
    $answers = array_merge(['name' => 'Jo', 'email' => 'jo@example.com'], $answers);
    $submissionId = $test->postJson(route('forms.answer', $form->slug), $answers)->assertSuccessful()->json('submission_id');
    $submission = $form->submissions()->first();
    $submission->update(['data' => array_merge($submission->data, ['review' => 'Approved'])]);

    return [$form, $submission, fn (): \Illuminate\Testing\TestResponse => $test->postJson(route('forms.answer', $form->slug), array_merge($answers, [
        'submission_id' => $submissionId,
        'name' => 'Joanna',
    ]))->assertSuccessful()];
}

it('leaves internal answers out of an email sent to an address from the answers', function (): void {
    [$form, , $edit] = editReviewedSubmission($this);
    $this->createFormIntegration('email', $form->id, [
        'send_to' => '<p>team@example.test</p><p><span mention="true" mention-field-id="email">Email</span></p>',
        'sender_name' => 'Club',
        'subject' => 'Your registration',
        'email_content' => 'Thanks',
        'include_submission_data' => true,
        'include_hidden_fields_submission_data' => true,
    ]);
    Notification::fake();

    $edit();

    $sentData = function (string $address): ?array {
        $data = null;
        Notification::assertSentTo(new AnonymousNotifiable(), FormEmailNotification::class, function ($notification, $channels, $notifiable) use ($address, &$data): bool {
            if ($notifiable->routes['mail'] !== $address) {
                return false;
            }
            $data = $notification->event->data;

            return true;
        });

        return $data;
    };
    expect($sentData('jo@example.com'))->toHaveKey('name', 'Joanna')->not->toHaveKey('review')
        ->and($sentData('team@example.test'))->toHaveKey('review', 'Approved');
});

it('leaves internal answers out of the redirect URL', function (): void {
    [, , $edit] = editReviewedSubmission($this, [
        'redirect_url' => 'https://example.com/done?status=<span mention="true" mention-field-id="review" mention-field-name="Review status" mention-fallback="none">Review status</span>',
    ]);

    expect($edit()->json('redirect_url'))->toBe('https://example.com/done?status=none');
});

it('leaves internal answers out of the PDF the respondent downloads, but not out of the team\'s', function (): void {
    Storage::fake('local');
    $generated = [];
    $this->partialMock(PdfGeneratorService::class, function ($mock) use (&$generated): void {
        $mock->shouldReceive('generateFromTemplate')->andReturnUsing(function ($form, $submission) use (&$generated): string {
            $generated[] = $submission->data;
            $path = 'pdf-temp/' . count($generated) . '.pdf';
            Storage::put($path, '%PDF-');

            return $path;
        });
    });
    [$form, $submission, $edit] = editReviewedSubmission($this, ['pdf_download_enabled' => true]);
    Storage::put("pdf-templates/{$form->id}/form.pdf", '%PDF-');
    $template = PdfTemplate::create([
        'form_id' => $form->id,
        'name' => 'Form',
        'filename' => 'form.pdf',
        'original_filename' => 'form.pdf',
        'file_path' => "pdf-templates/{$form->id}/form.pdf",
        'file_size' => 5,
        'page_count' => 1,
        'zone_mappings' => [],
        'filename_pattern' => PdfTemplate::DEFAULT_FILENAME_PATTERN,
    ]);
    $form->update(['pdf_template_id' => $template->id]);

    $this->get($edit()->json('pdf_download_url'))->assertSuccessful();
    $teamUrl = $this->getJson(route('open.forms.pdf-templates.submission.signed-url', [
        'form' => $form,
        'pdfTemplate' => $template,
        'submission_id' => \App\Service\Forms\SubmissionUrlService::getSubmissionIdentifier($submission),
    ]))->assertSuccessful()->json('url');
    $this->get($teamUrl)->assertSuccessful();

    expect($generated)->toHaveCount(2)
        ->and($generated[0])->toHaveKey('name', 'Joanna')->not->toHaveKey('review')
        ->and($generated[1])->toHaveKey('review', 'Approved');
});
