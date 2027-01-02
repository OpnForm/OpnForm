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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Http\JsonResponse;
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

        return $this->success([
            'message' => 'Partial submission saved',
            'submission_hash' => SubmissionUrlService::getSubmissionIdentifierById($form, $job->getSubmissionId())
        ]);
    }

    public function answer(AnswerFormRequest $request, Form $form, FormSubmissionProcessor $formSubmissionProcessor): JsonResponse
    {
        $isFirstSubmission = ($form->submissions_count === 0);
        $isPartialSubmission = $request->isPartialSubmission();
        $submissionData = $request->submissionData();

        $existingSubmission = $this->resolveSubmission($request, $submissionData, $form);
        unset($submissionData['submission_id'], $submissionData['submission_hash']);
        if ($existingSubmission) {
            $submissionData['submission_id'] = $existingSubmission->id;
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

        $payment = $request->verifiedPayment();
        $job = new StoreFormSubmissionJob($form, $submissionData, $payment);
        $job->allowCompletedUpdate = $existingSubmission?->status === FormSubmission::STATUS_COMPLETED;

        // Report payment claim conflicts before returning success to the respondent.
        if ($payment !== null || $formSubmissionProcessor->shouldProcessSynchronously($form)) {
            $job->handle();

            $submission = $form->submissions()->findOrFail($job->getSubmissionId());
            $encodedSubmissionId = SubmissionUrlService::getSubmissionIdentifier($submission);

            // Only the completed submission response grants its respondent a download URL.
            // The owner-only signed-URL endpoint remains authenticated.
            if ($form->pdf_download_enabled) {
                $template = $form->pdfTemplates()->find($form->pdf_template_id);
                if ($template) {
                    $pdfDownloadUrl = SubmissionUrlService::buildPdfDownloadUrl($form, $template, $submission, forRespondent: true);
                }
            }

            // Update submission data with generated values for redirect URL
            $submissionData = $job->getProcessedData();
        } else {
            dispatch($job);
        }

        // The redirect URL goes to the respondent, who never sees the answers to internal fields
        $submissionData = array_diff_key($submissionData, array_flip($form->internalFieldIds()));

        // Return the response
        return $this->success(array_merge([
            'message' => 'Form submission saved.',
            'submission_id' => $encodedSubmissionId ?? null,
            'pdf_download_url' => $pdfDownloadUrl ?? null,
            'is_first_submission' => $isFirstSubmission,
        ], $formSubmissionProcessor->getRedirectData($form, $submissionData)));
    }

    private function resolveSubmission(AnswerFormRequest $request, array $submissionData, Form $form): ?FormSubmission
    {
        $draftHash = $request->get('submission_hash');
        $editId = $request->get('submission_id') ?? ($submissionData['submission_id'] ?? null);
        $submissionIdentifier = $draftHash ?? $editId;

        if ($submissionIdentifier === null) {
            return null;
        }

        $canEditSubmissions = $form->editable_submissions
            && $form->workspace
            && $form->workspace->hasFeature('editable_submissions');
        $canPartialSubmit = $form->enable_partial_submissions
            && $form->workspace
            && $form->workspace->hasFeature('partial_submissions');

        if (!$canEditSubmissions && !$canPartialSubmit) {
            return null;
        }

        if (!is_string($submissionIdentifier) || !Str::isUuid($submissionIdentifier)) {
            abort(404, 'Submission not found');
        }

        $submission = $form->submissions()
            ->where('public_id', $submissionIdentifier)
            ->first();
        if (!$submission) {
            abort(404, 'Submission not found');
        }

        if ($submission->status === FormSubmission::STATUS_PARTIAL) {
            return $submission;
        }

        if ($canEditSubmissions && $editId === $submission->public_id) {
            return $submission;
        }

        if ($draftHash !== null) {
            // A late autosave still gets its draft hash back. The job skips updates to completed responses.
            if ($request->isPartialSubmission()) {
                return $submission;
            }

            abort($this->error([
                'code' => 'draft_completed',
                'message' => 'This response was already received.',
            ], 409));
        }

        return null;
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
