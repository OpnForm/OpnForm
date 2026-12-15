<?php

namespace App\Http\Controllers\Forms;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnswerFormRequest;
use App\Models\Forms\Form;
use App\Models\Forms\FormSubmission;
use App\Http\Resources\FormResource;
use App\Http\Resources\FormSubmissionResource;
use App\Jobs\Form\ResolveFormViewCountry;
use App\Jobs\Form\StoreFormSubmissionJob;
use App\Service\Forms\Analytics\UserAgentHelper;
use App\Service\Forms\FormSubmissionProcessor;
use App\Service\Forms\FormCleaner;
use App\Service\Forms\SubmissionUrlService;
use App\Service\Storage\FileUploadPathService;
use App\Service\Storage\SafeFileResponseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicFormController extends Controller
{
    public function show(Request $request, Form $form): JsonResponse|FormResource
    {
        // Ensure form is public or closed
        if (!in_array($form->visibility, ['public', 'closed'])) {
            abort(404);
        }
        if ($form->workspace == null) {
            // Workspace deleted
            return $this->error([
                'message' => 'Form not found.',
            ], 404);
        }

        $formCleaner = new FormCleaner();

        // Disable pro features if needed
        $form->fill(
            $formCleaner
                ->processForm($request, $form)
                ->performCleaning($form->workspace)
                ->getData()
        );

        return (new FormResource($form))
            ->setCleanings($formCleaner->getPerformedCleanings());
    }

    public function view(Request $request, Form $form): JsonResponse
    {
        // Ensure form is public
        if ($form->visibility !== 'public') {
            abort(404);
        }

        if ($form->workspace == null) {
            return $this->error([
                'message' => 'Form not found.',
            ], 404);
        }

        if (Auth::check()) {
            return $this->success([
                'message' => 'Form viewed by logged in user.',
            ]);
        }

        // Increment view count and store metadata for analytics; the country is filled in from the queue
        $userAgent = new UserAgentHelper($request);
        $view = $form->views()->create(['meta' => $userAgent->getMetadata()]);
        ResolveFormViewCountry::dispatchFor($view, $request->ip());

        return $this->success([
            'message' => 'Form viewed.',
        ]);
    }

    public function showAsset(string $assetFileName, SafeFileResponseService $safeFileResponseService): JsonResponse|StreamedResponse
    {
        if (!FileUploadPathService::isValidFileName($assetFileName)
            || preg_match('/\p{C}/u', $assetFileName) !== 0) {
            return $this->error(['message' => 'File not found.']);
        }

        $path = FormController::ASSETS_UPLOAD_PATH . '/' . $assetFileName;
        if (!Storage::exists($path)) {
            return $this->error([
                'message' => 'File not found.',
                'file_name' => $assetFileName,
            ]);
        }

        return $safeFileResponseService->serve($path, $assetFileName);
    }

    /**
     * Handle partial form submissions
     *
     * @return \Illuminate\Http\JsonResponse
     */
    private function handlePartialSubmissions(array $submissionData, Form $form): JsonResponse
    {
        // Validate that at least one field has a value
        $hasValue = false;
        foreach ($submissionData as $key => $value) {
            if (Str::isUuid($key) && !empty($value)) {
                $hasValue = true;
                break;
            }
        }
        if (!$hasValue) {
            return $this->error([
                'message' => 'At least one field must have a value for partial submissions.'
            ], 422);
        }

        $submissionData['is_partial'] = true;
        $job = new StoreFormSubmissionJob($form, $submissionData);
        $job->handle();

        $submission = $form->submissions()->find($job->getSubmissionId());
        if (!$submission && SubmissionUrlService::consumedDraft($form, $job->getSubmissionId())) {
            return $this->completedDraftResponse(request()->get('submission_hash'));
        }
        abort_unless($submission !== null, 404, 'Submission not found');
        if ($submission->status === FormSubmission::STATUS_COMPLETED) {
            // Completion can win the row lock. Only echo a hash the client already supplied.
            return $this->completedDraftResponse(
                ($submissionData['submission_id'] ?? null) === $submission->id ? $submission->public_id : null
            );
        }

        return $this->success([
            'message' => 'Partial submission saved',
            'submission_hash' => SubmissionUrlService::getSubmissionIdentifier($submission),
        ]);
    }

    private function completedDraftResponse(?string $hash): JsonResponse
    {
        return $this->success([
            'message' => 'Submission already completed.',
            'already_completed' => true,
            'submission_hash' => $hash,
        ]);
    }

    public function answer(AnswerFormRequest $request, Form $form, FormSubmissionProcessor $formSubmissionProcessor): JsonResponse
    {
        // Check if user can answer this form
        $this->authorize('answer', $form);

        $isFirstSubmission = ($form->submissions_count === 0);

        // Check for partial submission flag early (before validation)
        $isPartial = $request->boolean('is_partial');
        $canPartialSubmit = $form->enable_partial_submissions && $form->workspace->hasFeature('partial_submissions');
        $isPartialSubmission = $isPartial && $canPartialSubmit;

        // The form client always sends submission_hash on autosave, including
        // null before the first save or after retiring a completed draft.
        // Legacy requests that omit the key retain their full validation flow.
        if ($isPartial && !$canPartialSubmit && $request->has('submission_hash')) {
            return $this->error(['message' => 'Partial submissions are no longer enabled.'], 422);
        }

        // Use raw data for partial submissions (don't validate all required fields)
        // Use validated data for complete submissions
        $submissionData = $isPartialSubmission
            ? $request->all()
            : $request->validated();

        // Process submission hash and ID
        $draftId = null;
        $submissionData = $this->processSubmissionIdentifiers($request, $submissionData, $form, $isPartialSubmission, $draftId);
        if ($submissionData instanceof JsonResponse) {
            return $submissionData;
        }

        // Add IP address for tracking if enabled
        unset($submissionData['submitter_ip']);
        if ($form->enable_ip_tracking && $form->workspace->hasFeature('enable_ip_tracking')) {
            $submissionData['submitter_ip'] = $request->ip();
        }

        // Handle partial submissions
        if ($isPartialSubmission) {
            return $this->handlePartialSubmissions($submissionData, $form);
        }

        // Create the job with all data (including metadata)
        $job = new StoreFormSubmissionJob($form, $submissionData);
        if ($draftId) {
            $job->markDraftCompletion($draftId);
        }

        // Process the submission
        if ($formSubmissionProcessor->shouldProcessSynchronously($form)) {
            $job->handle();

            $submission = $form->submissions()->findOrFail($job->getSubmissionId());
            // Matching configured values permits a write only. Do not grant
            // access to previously stored answers or their attachments.
            if (!$job->matchedByValue()) {
                $encodedSubmissionId = SubmissionUrlService::getSubmissionIdentifier($submission);
            }

            // Only the completed submission response grants its respondent a download URL.
            // The owner-only signed-URL endpoint remains authenticated.
            if ($form->pdf_download_enabled && !$job->matchedByValue()) {
                $template = $form->pdfTemplates()->find($form->pdf_template_id);
                if ($template) {
                    $pdfDownloadUrl = SubmissionUrlService::buildPdfDownloadUrl($form, $template, $submission);
                }
            }

            // Update submission data with generated values for redirect URL
            $submissionData = $job->getProcessedData();
        } else {
            dispatch($job);
        }

        // Return the response
        return $this->success(array_merge([
            'message' => 'Form submission saved.',
            'submission_id' => $encodedSubmissionId ?? null,
            'pdf_download_url' => $pdfDownloadUrl ?? null,
            'is_first_submission' => $isFirstSubmission,
        ], $formSubmissionProcessor->getRedirectData($form, $submissionData)));
    }

    /**
     * Processes submission identifiers to ensure consistent format
     *
     * Handles UUID submission identifiers and converts them to internal numeric IDs.
     */
    private function processSubmissionIdentifiers(
        Request $request,
        array $submissionData,
        Form $form,
        bool $isPartialSubmission,
        ?int &$draftId
    ): array|JsonResponse {
        // Explicit edits take precedence over a background draft on final submit.
        $editId = $request->get('submission_id') ?? ($submissionData['submission_id'] ?? null);
        $draftHash = $request->get('submission_hash');

        unset($submissionData['submission_id'], $submissionData['submission_hash']);

        if ($draftHash === null && $editId === null) {
            return $submissionData;
        }

        // Only resolve identifiers when the form permits edits or partial draft updates
        $canEditSubmissions = $form->editable_submissions
            && $form->workspace
            && $form->workspace->hasFeature('editable_submissions');
        $canPartialSubmit = $form->enable_partial_submissions
            && $form->workspace
            && $form->workspace->hasFeature('partial_submissions');

        if (!$canEditSubmissions && !$canPartialSubmit) {
            return $submissionData;
        }

        $explicitEdit = !$isPartialSubmission && $canEditSubmissions && $editId !== null;
        $submissionIdentifier = $explicitEdit ? $editId : ($draftHash ?? $editId);

        if (!is_string($submissionIdentifier) || !Str::isUuid($submissionIdentifier)) {
            abort(404, 'Submission not found');
        }

        $submission = $form->submissions()
            ->where('public_id', $submissionIdentifier)
            ->first();
        if (!$submission) {
            // A consumed draft is terminal for autosaves. Its old UUID cannot
            // authorize editing, or reveal the matching record's UUID.
            if (!$explicitEdit && $submissionIdentifier === $draftHash
                && ($matched = SubmissionUrlService::consumedDraft($form, $draftHash))) {
                if ($isPartialSubmission) {
                    return $this->completedDraftResponse($draftHash);
                }
                $draftId = $matched;
                return $submissionData;
            }
            abort(404, 'Submission not found');
        }
        // A late autosave must not fall through to creating a new draft.
        // The job also checks under a row lock if completion races this lookup.
        if ($isPartialSubmission && $submission->status === FormSubmission::STATUS_COMPLETED) {
            return $this->completedDraftResponse($submission->public_id);
        }
        // Editing also permits finishing an existing draft after autosave is
        // disabled. Only an explicit edit can replace an already completed row.
        $draftId = !$isPartialSubmission && !$explicitEdit ? $submission->id : null;
        // An already completed draft must not be a dependency of a queued answer.
        if (!$draftId || $submission->status !== FormSubmission::STATUS_COMPLETED) {
            $submissionData['submission_id'] = $submission->id;
        }

        return $submissionData;
    }

    public function fetchSubmission(Request $request, Form $form, string $submission_id): JsonResponse
    {
        // Ensure form is public and allows editable submissions
        if ($form->visibility !== 'public') {
            abort(404);
        }
        if ($form->workspace == null || !$form->editable_submissions
            || !$form->workspace->hasFeature(\App\Service\Billing\Feature::EDITABLE_SUBMISSIONS)) {
            abort(403);
        }

        if (!Str::isUuid($submission_id)) {
            return $this->error([
                'message' => 'Submission not found.',
            ], 404);
        }

        $submission = $form->submissions()
            ->where('public_id', $submission_id)
            ->first();

        if (!$submission) {
            return $this->error([
                'message' => 'Submission not found.',
            ], 404);
        }

        $submission->setRelation('form', $form);
        $resource = new FormSubmissionResource($submission);
        $resource->publiclyAccessed();

        return $this->success($resource->toArray($request));
    }
}
