<?php

namespace App\Http\Controllers\Forms;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnswerFormRequest;
use App\Http\Requests\FormSubmissionExportRequest;
use App\Http\Resources\FormSubmissionResource;
use App\Http\Resources\ExportJobStatusResource;
use App\Jobs\Form\StoreFormSubmissionJob;
use App\Jobs\Form\ExportFormSubmissionsJob;
use App\Models\Forms\Form;
use App\Models\Forms\FormSubmission;
use App\Service\Forms\FormExportService;
use App\Service\Forms\DeleteFormSubmission;
use App\Service\Storage\FileUploadPathService;
use App\Service\Storage\FilenameUrlEncoder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class FormSubmissionController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth', ['except' => ['submissionFile']]);
        $this->middleware('signed:relative', ['only' => ['submissionFile']]);
    }

    public function submissions(Form $form): AnonymousResourceCollection
    {
        $this->authorize('view', $form);

        $query = $form->submissions()->with('form');

        // Handle search parameter - search only in JSON values, not keys
        if (request()->has('search') && !empty(request()->get('search'))) {
            $searchTerm = request()->get('search');

            if (config('database.default') === 'mysql') {
                // MySQL: Use JSON_SEARCH to find values containing the search term
                $query->whereRaw("JSON_SEARCH(data, 'one', ?) IS NOT NULL", ["%{$searchTerm}%"]);
            } else {
                // PostgreSQL: Use jsonb_each_text to search only in values
                $query->whereRaw("EXISTS (
                    SELECT 1 FROM jsonb_each_text(data) AS kv(key, value) 
                    WHERE kv.value ILIKE ?
                )", ["%{$searchTerm}%"]);
            }
        }

        // Handle status filtering for pro forms with partial submissions
        if (request()->has('status') && request()->get('status') !== 'all') {
            $status = request()->get('status');
            if ($status === FormSubmission::STATUS_COMPLETED) {
                $query->where('status', '!=', FormSubmission::STATUS_PARTIAL);
            } elseif ($status === FormSubmission::STATUS_PARTIAL) {
                $query->where('status', FormSubmission::STATUS_PARTIAL);
            }
        }

        if (request()->get('sort') === 'completed_at') {
            // Latest completed first; submissions from before completed_at was recorded use created_at
            $query->orderByRaw('COALESCE(completed_at, created_at) DESC')->orderByDesc('id');
        } else {
            // Default ordering by created_at desc
            $query->orderByDesc('created_at');
        }

        // Use configurable per_page, default to 50 for better performance
        $perPage = min((int) request()->get('per_page', 100), 100);

        return FormSubmissionResource::collection($query->paginate($perPage));
    }

    public function fetch(Form $form, $submission_id): FormSubmissionResource
    {
        $this->authorize('view', $form);

        $submission = $form->submissions()->where('id', $submission_id)->firstOrFail();
        $this->authorize('view', $submission);
        return new FormSubmissionResource($submission);
    }

    public function update(AnswerFormRequest $request, Form $form, $submission_id): JsonResponse
    {
        $submission = $form->submissions()->where('id', $submission_id)->firstOrFail();
        $submission->setRelation('form', $form);
        $this->authorize('update', $submission);

        $submissionData = $request->validated();
        $submissionData['submission_id'] = $submission->id;
        $job = new StoreFormSubmissionJob($form, $submissionData);
        $job->allowCompletedUpdate = true;
        $job->handle();

        $submission = $submission->fresh()->setRelation('form', $form);
        $data = new FormSubmissionResource($submission);

        return $this->success([
            'message' => 'Record successfully updated.',
            'data' => $data,
        ]);
    }

    // ===== EXPORT METHODS =====

    public function export(FormSubmissionExportRequest $request, Form $form, FormExportService $exportService): JsonResponse|BinaryFileResponse
    {
        $displayColumns = collect($request->columns)->filter(fn ($value, $key): bool => $value === true)->toArray();
        $submissionIds = $request->input('submissionIds') ?? [];
        $format = $request->validated('format', 'csv');
        $submissionCount = !empty($submissionIds) ? count($submissionIds) : null;

        // Check if we should process asynchronously
        if ($exportService->shouldExportAsync($form, $submissionCount)) {
            return $this->startAsyncExport($form, $displayColumns, $submissionIds, $format, $exportService);
        }

        // Process synchronously for small exports
        return $this->processSyncExport($form, $displayColumns, $submissionIds, $format, $exportService);
    }

    public function exportStatus(Form $form, string $jobId, FormExportService $exportService): JsonResponse|ExportJobStatusResource
    {
        $this->authorize('view', $form);

        $cacheKey = $exportService->getCacheKey($jobId);
        $jobData = Cache::get($cacheKey);

        if (!$jobData || ($jobData['form_id'] ?? null) !== $form->id) {
            return $this->error([
                'message' => 'Export job not found or has expired.'
            ], 404);
        }

        // Add job_id to the response data
        $jobData['job_id'] = $jobId;

        return new ExportJobStatusResource($jobData);
    }

    private function startAsyncExport(Form $form, array $displayColumns, array $submissionIds, string $format, FormExportService $exportService): JsonResponse
    {
        $jobId = $exportService->initializeAsyncExport($form, Auth::id());

        ExportFormSubmissionsJob::dispatch($form, $displayColumns, $submissionIds, $jobId, Auth::id(), $format);

        return $this->success([
            'message' => 'Export started. Large export will be processed in the background.',
            'job_id' => $jobId,
            'is_async' => true
        ]);
    }

    private function processSyncExport(Form $form, array $displayColumns, array $submissionIds, string $format, FormExportService $exportService): BinaryFileResponse
    {
        $fileLinkExpiresAt = $exportService->fileLinkExpiresAt($form);
        $submissionQuery = $exportService->submissionQuery($form, $submissionIds);
        $numericColumns = $exportService->numericColumns($form, $format);
        $rows = function () use ($exportService, $submissionQuery, $form, $displayColumns, $fileLinkExpiresAt, $numericColumns): \Generator {
            foreach ($exportService->iterateSubmissions($submissionQuery, 500) as $submission) {
                yield $exportService->formatSubmissionForExport(
                    $form,
                    $submission,
                    $displayColumns,
                    $fileLinkExpiresAt,
                    $numericColumns
                );
            }
        };

        $file = $exportService->writeFile($rows(), $format);

        return response()->download(
            $file->getLocalPath(),
            $form->slug . '-submission-data.' . $format,
            ['Content-Type' => $exportService->contentType($format)]
        )->deleteFileAfterSend();
    }

    public function submissionFile(Form $form, $filename): Response
    {
        // Decode the base64url encoded filename
        // See: https://github.com/OpnForm/OpnForm/issues/1024
        $decodedFilename = FilenameUrlEncoder::decode($filename);

        // Build the full storage path
        $filePath = FileUploadPathService::getFileUploadPath($form->id, $decodedFilename);

        if (! Storage::exists($filePath)) {
            return $this->error([
                'message' => 'File not found.',
            ], 404);
        }

        if (config('filesystems.default') !== 's3') {
            return response()->download(
                Storage::path($filePath),
                basename($filePath),
                [
                    'Content-Type' => 'application/octet-stream',
                    'X-Content-Type-Options' => 'nosniff',
                    'Content-Disposition' => 'attachment; filename="' . basename($filePath) . '"'
                ]
            );
        }

        // Force download on S3 as well
        return redirect(
            Storage::temporaryUrl(
                $filePath,
                now()->addMinute(),
                [
                    'ResponseContentDisposition' => 'attachment; filename="' . basename($filePath) . '"',
                    'ResponseContentType' => 'application/octet-stream'
                ]
            )
        );
    }

    public function destroy(Form $form, $submission_id, DeleteFormSubmission $deleteSubmission): JsonResponse
    {
        $this->authorize('delete', $form);

        if (!$deleteSubmission->execute($form, (int) $submission_id)) {
            abort(404);
        }

        return $this->success([
            'message' => 'Record successfully removed.',
        ]);
    }

    public function destroyMulti(Request $request, Form $form, DeleteFormSubmission $deleteSubmission): JsonResponse
    {
        $request->validate([
            'submissionIds' => 'required|array',
            'submissionIds.*' => [
                'required',
                'integer',
                Rule::exists('form_submissions', 'id')->where('form_id', $form->id),
            ],
        ]);

        $this->authorize('delete', $form);

        $deleteSubmission->executeMany($form, $request->submissionIds);

        return $this->success([
            'message' => 'Records successfully removed.',
        ]);
    }
}
