<?php

use App\Models\PdfTemplate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
    Queue::fake();
    $owner = $this->createProUser();
    $workspace = $this->createUserWorkspace($owner);
    $this->pdfForm = $this->createForm($owner, $workspace, ['pdf_download_enabled' => true]);

    $pdf = new \setasign\Fpdi\Fpdi();
    $pdf->AddPage();
    $pdf->SetFont('Helvetica', '', 12);
    $pdf->Cell(0, 10, 'Respondent PDF regression');
    $content = $pdf->Output('S');
    $path = "pdf-templates/{$this->pdfForm->id}/respondent.pdf";
    Storage::put($path, $content);
    $this->pdfTemplate = PdfTemplate::create([
        'form_id' => $this->pdfForm->id,
        'name' => 'Respondent PDF',
        'filename' => 'respondent.pdf',
        'original_filename' => 'respondent.pdf',
        'file_path' => $path,
        'file_size' => strlen($content),
        'page_count' => 1,
        'zone_mappings' => [],
        'filename_pattern' => PdfTemplate::DEFAULT_FILENAME_PATTERN,
    ]);
    $this->pdfForm->update(['pdf_template_id' => $this->pdfTemplate->id]);
});

function submitForRespondentPdf($test)
{
    return $test->postJson(
        route('forms.answer', $test->pdfForm->slug),
        $test->generateFormSubmissionData($test->pdfForm)
    )->assertSuccessful();
}

it('lets an anonymous respondent download the PDF returned by their completed submission', function (): void {
    $response = submitForRespondentPdf($this);
    $url = $response->json('pdf_download_url');
    $submission = $this->pdfForm->submissions()->sole();

    expect($url)->toBeString()->toContain($submission->public_id)->toContain('signature=');
    $this->assertGuest();
    $download = $this->get($url)->assertSuccessful()->assertHeader('content-type', 'application/pdf');
    expect($download->streamedContent())->toStartWith('%PDF-');

    // Knowing the submission UUID cannot mint additional unbounded download links.
    $this->getJson(route('open.forms.pdf-templates.submission.signed-url', [
        'form' => $this->pdfForm,
        'pdfTemplate' => $this->pdfTemplate,
        'submission_id' => $submission->public_id,
    ]))->assertUnauthorized();
});

it('rejects switching the signed URL to a different submission', function (): void {
    $url = submitForRespondentPdf($this)->json('pdf_download_url');
    $original = $this->pdfForm->submissions()->sole();
    $other = $this->pdfForm->submissions()->create(['data' => []]);
    $otherId = \App\Service\Forms\SubmissionUrlService::getSubmissionIdentifier($other);

    $this->get(str_replace($original->public_id, $otherId, $url))->assertForbidden();
});

it('rejects the respondent download after its 24 hour lifetime', function (): void {
    $url = submitForRespondentPdf($this)->json('pdf_download_url');
    $this->travel(25)->hours();

    $this->get($url)->assertForbidden();
});

it('does not issue a download URL when PDF download is disabled', function (): void {
    $this->pdfForm->update(['pdf_download_enabled' => false]);

    submitForRespondentPdf($this)->assertJsonPath('pdf_download_url', null);
});

it('does not issue a URL for a PDF template belonging to another form', function (): void {
    $other = $this->createForm($this->pdfForm->creator, $this->pdfForm->workspace);
    $this->pdfTemplate->update(['form_id' => $other->id]);

    submitForRespondentPdf($this)->assertJsonPath('pdf_download_url', null);
});

it('does not issue a download URL for a partial draft', function (): void {
    $business = $this->createBusinessUser();
    $workspace = $this->createUserWorkspace($business);
    $this->pdfForm->update([
        'creator_id' => $business->id,
        'workspace_id' => $workspace->id,
        'enable_partial_submissions' => true,
    ]);
    $this->pdfForm->refresh();
    $data = $this->generateFormSubmissionData($this->pdfForm);
    $data['is_partial'] = true;

    $this->postJson(route('forms.answer', $this->pdfForm->slug), $data)
        ->assertSuccessful()
        ->assertJsonStructure(['submission_hash'])
        ->assertJsonMissingPath('pdf_download_url');
});

it('does not disclose the matched record through a respondent PDF, email or edit link', function (): void {
    $form = $this->pdfForm;
    $form->update([
        'editable_submissions' => true,
        'database_fields_update' => ['reference'],
        'clear_empty_fields_on_update' => false,
        'properties' => [
            ['id' => 'reference', 'name' => 'Reference', 'type' => 'text'],
            ['id' => 'email', 'name' => 'Email', 'type' => 'email'],
            ['id' => 'note', 'name' => 'Note', 'type' => 'text'],
        ],
    ]);
    \Illuminate\Support\Facades\Event::fake([\App\Events\Forms\FormSubmitted::class]);
    $url = route('forms.answer', $form->slug);
    $first = $this->postJson($url, ['reference' => 'A', 'email' => 'one@example.com', 'note' => 'Private note'])->assertSuccessful();
    expect($first->json('pdf_download_url'))->toContain('signature=');
    $this->postJson($url, ['reference' => 'A', 'email' => 'two@example.com'])
        ->assertSuccessful()->assertJsonPath('submission_id', null)->assertJsonPath('pdf_download_url', null);

    $submission = $form->submissions()->sole();
    expect($submission->data['note'])->toBe('Private note');
    $events = \Illuminate\Support\Facades\Event::dispatched(\App\Events\Forms\FormSubmitted::class);
    $config = (object) [
        'email_content' => 'New submission', 'include_submission_data' => true,
        'link_edit_submission' => true, 'pdf_template_ids' => [$this->pdfTemplate->id],
    ];
    $mail = (new \App\Notifications\Forms\FormEmailNotification($events->last()[0], $config))
        ->toMail(new \Illuminate\Notifications\AnonymousNotifiable());
    expect($mail->rawAttachments)->toBeEmpty()
        ->and((string) $mail->render())->toContain('two@example.com')->not->toContain('Private note', '?submission_id=', $submission->public_id);
});
