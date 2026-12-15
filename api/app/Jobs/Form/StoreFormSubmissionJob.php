<?php

namespace App\Jobs\Form;

use App\Events\Forms\FormSubmitted;
use App\Service\Storage\FileUploadPathService;
use App\Models\Forms\Form;
use App\Models\Forms\FormSubmission;
use App\Models\Forms\FormSubmissionFile;
use App\Models\Forms\FormSubmissionFileDeletion;
use App\Service\Forms\FormPaymentService;
use App\Service\Forms\FormSubmissionProcessor;
use App\Service\Billing\Feature;
use App\Service\Forms\DeleteFormSubmission;
use App\Service\Forms\FormAutoIncrementSequence;
use App\Service\Forms\FormLogicPropertyResolver;
use App\Service\Forms\SubmissionAttribution;
use App\Service\Forms\SubmissionUrlService;
use App\Service\Forms\SubmissionFileRegistryService;
use App\Service\Storage\StorageFileNameParser;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Stevebauman\Purify\Facades\Purify;

/**
 * Job to store form submissions
 *
 * This job handles the storage of form submissions, including processing of metadata
 * and special field types like files and signatures.
 *
 * The job accepts all data in the submissionData array, including metadata fields:
 * - submission_id: ID of an existing submission to update (must be an integer)
 * - completion_time: Time in seconds it took to complete the form
 * - is_partial: Whether this is a partial submission (will be stored with STATUS_PARTIAL)
 * - submitter_ip: IP address of the submitter (will be stored in meta if form has IP tracking enabled)
 *   If not specified, submissions are treated as complete by default.
 *
 * These metadata fields will be automatically extracted and removed from the stored form data.
 *
 * For partial submissions:
 * - The submission will be stored with STATUS_PARTIAL
 * - All file uploads and signatures will be processed normally
 * - The submission can later be updated to STATUS_COMPLETED when the user completes the form
 */
class StoreFormSubmissionJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    // An internal marker must never compare equal to a submitted answer.
    private ?\stdClass $autoIncrementMarker = null;

    public ?int $submissionId = null;

    /**
     * When true, allows a completed submission to be updated via an explicit edit.
     */
    public bool $allowCompletedUpdate = false;
    private ?string $draftCompletionId = null;
    private ?int $originalDraftId = null;
    private bool $matchedByValue = false;
    private bool $eventDelivered = false;

    private ?float $submittedAt = null;
    private ?array $formData = null;
    private ?int $completionTime = null;
    private bool $isPartial = false;
    private bool $isClientProvidedSubmissionId = false;
    private ?string $submitterIp = null;
    private array $attribution = [];
    private array $storedMeta = [];
    private ?string $completedAt = null;
    private bool $isResubmission = false;
    private array $prefilledFileCopies = [];
    private ?array $existingFileCopies = null;
    /** @var array<string, string|null> New destination => original temporary path, or null for a copy or signature. */
    private array $createdFiles = [];

    /**
     * Create a new job instance.
     *
     * @param Form $form The form being submitted
     * @param array $submissionData Form data including metadata fields (submission_id, completion_time, etc.)
     * @return void
     */
    public function __construct(
        public Form $form,
        public array $submissionData,
        private readonly ?array $verifiedPayment = null
    ) {
        $this->submittedAt = (float) now()->format('U.u');
    }

    public function markDraftCompletion(?int $draftId = null): void
    {
        // Created once before dispatch so queue retries carry the same identifier.
        $this->draftCompletionId = (string) Str::uuid();
        $this->originalDraftId = $draftId ?? $this->submissionData['submission_id'] ?? null;
    }

    private function prepareData(): array
    {
        $data = $this->getFormData();
        $this->addHiddenPrefills($data);
        return $data;
    }

    private function resumeDraftCompletion(): bool
    {
        // Decide which row owns the files before reusing any existing upload.
        $draft = $this->submissionId
            ? $this->form->submissions()->lockForUpdate()->find($this->submissionId)
            : null;
        if (!$draft || $draft->status === FormSubmission::STATUS_COMPLETED) {
            $previous = ($draft->meta['draft_completion_id'] ?? null) === $this->draftCompletionId
                ? $draft
                : $this->form->submissions()->where('public_id', $this->draftCompletionId)->first();
            if (!$previous) {
                // A field match keeps its own public ID, and the values used to
                // find it may have changed since the first delivery.
                $previous = $this->form->submissions()
                    ->whereJsonContains('meta->matched_draft_completions', $this->draftCompletionId)
                    ->first();
                $this->isResubmission = $previous !== null;
            }
            if ($previous) {
                // Storage committed before a later step failed. Resume notification
                // without rewriting a respondent's subsequent edits or moving files.
                $this->submissionId = $previous->id;
                // Never rebuild an integration event from the current row. It
                // can include preserved fields and edits by another respondent.
                $snapshot = $previous->meta['pending_completion_events'][$this->draftCompletionId] ?? null;
                if ($snapshot) {
                    [$this->formData, $this->storedMeta, $this->completedAt, $this->isResubmission] = decrypt($snapshot);
                } else {
                    $this->eventDelivered = true;
                }
                return true;
            }

            if (!$draft && $this->submissionId && !SubmissionUrlService::consumedDraft($this->form, $this->submissionId)) {
                // A successfully matched draft is consumed in the same transaction.
                // Without a retry marker a missing draft must not be recreated.
                throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(FormSubmission::class, [$this->submissionId]);
            }

            // The retired hash cannot authorize an edit. Apply the same
            // configured field matching as a new submission without a hash.
            $this->submissionId = null;
            $this->isClientProvidedSubmissionId = false;
        }
        return false;
    }

    public function handle(): void
    {
        $this->extractMetadata();
        $this->prefilledFileCopies = [];
        $this->createdFiles = [];
        $this->formData = [];
        $this->storeSubmission();

        // Laravel drops a successful savepoint's rollback callbacks. If the caller
        // owns a transaction, keep this attempt's files tied to its outcome too.
        if ($this->createdFiles && DB::transactionLevel() > 0) {
            $files = $this->createdFiles;
            DB::afterRollBack(static fn (): null => self::rollBackFiles($files));
        }

        $this->formData['submission_id'] = $this->submissionId;
        if (!$this->isPartial && !$this->eventDelivered) {
            $event = new FormSubmitted($this->form, $this->formData, $this->storedMeta);
            $event->submittedAt = $this->submittedAt;
            $event->completedAt = $this->completedAt;
            $event->isResubmission = $this->isResubmission;
            event($event);
            if ($this->draftCompletionId) {
                $this->forgetCompletionEvent();
            }
        }
    }

    public function matchedByValue(): bool
    {
        return $this->matchedByValue;
    }

    private function forgetCompletionEvent(): void
    {
        DB::transaction(function (): void {
            $row = $this->form->submissions()->lockForUpdate()->find($this->submissionId);
            if (!$row) {
                return;
            }
            $meta = $row->meta ?? [];
            unset($meta['pending_completion_events'][$this->draftCompletionId]);
            if (empty($meta['pending_completion_events'])) {
                unset($meta['pending_completion_events']);
            }
            // Internal bookkeeping must not create another submission version.
            DB::table('form_submissions')->where('id', $row->id)->update(['meta' => json_encode($meta, JSON_THROW_ON_ERROR)]);
        });
    }

    /**
     * Extract metadata from submission data
     *
     * This method extracts and removes metadata fields from the submission data:
     * - submission_id
     * - completion_time
     * - is_partial
     * - submitter_ip
     */
    private function extractMetadata(): void
    {
        $this->attribution = app(SubmissionAttribution::class)->sanitize(
            $this->submissionData['tracking_parameters'] ?? null
        );
        unset($this->submissionData['tracking_parameters']);

        if (isset($this->submissionData['completion_time'])) {
            $this->completionTime = $this->submissionData['completion_time'];
            unset($this->submissionData['completion_time']);
        }
        if (isset($this->submissionData['submission_id']) && $this->submissionData['submission_id']) {
            if (is_numeric($this->submissionData['submission_id'])) {
                $this->submissionId = (int)$this->submissionData['submission_id'];
                $this->isClientProvidedSubmissionId = true;
            }
            unset($this->submissionData['submission_id']);
        }
        if (isset($this->submissionData['is_partial'])) {
            $this->isPartial = (bool)$this->submissionData['is_partial'];
            unset($this->submissionData['is_partial']);
        }
        if (isset($this->submissionData['submitter_ip'])) {
            $this->submitterIp = $this->submissionData['submitter_ip'];
            unset($this->submissionData['submitter_ip']);
        }
    }

    /**
     * Get the submission ID
     *
     * @return int|null
     */
    public function getSubmissionId(): ?int
    {
        return $this->submissionId;
    }

    /**
     * Resolve the record to update
     *
     * @return int|null
     */
    private function resolveRecordToUpdate(array $submissionData, bool $completedOnly = false): ?int
    {
        if (!$this->form->workspace?->hasFeature(Feature::EDITABLE_SUBMISSIONS) || !isset($this->form->database_fields_update) || ($this->submissionId && !$completedOnly)) {
            return null;
        }

        $propertyIds = $this->form->database_fields_update;
        $properties = collect($this->form->properties)->filter(function ($property) use ($propertyIds): bool {
            return in_array($property['id'], $propertyIds);
        });

        // Every configured match must have a value before running a lookup.
        // An empty or partial predicate could overwrite an unrelated submission.
        if ($properties->isEmpty() || $properties->count() !== count($propertyIds)) {
            return null;
        }

        // A competing finalization can consume a matched draft. Lock it in
        // the lookup itself, before resolving any attachment ownership.
        $query = $this->form->submissions()->lockForUpdate();
        if ($completedOnly) {
            $query->where('status', FormSubmission::STATUS_COMPLETED);
        }
        foreach ($properties as $property) {
            $fieldId = $property['id'];
            if (!array_key_exists($fieldId, $submissionData)
                || $submissionData[$fieldId] === null
                || $submissionData[$fieldId] === ''
                || $submissionData[$fieldId] === []) {
                return null;
            }

            $newValue = $submissionData[$fieldId];
            if ($property['type'] === 'phone_number' && !($property['use_simple_text_input'] ?? false)) {
                $newValue = substr($newValue, 2);
                if ($newValue === '') {
                    return null;
                }
            }

            $query->where("data->$fieldId", $newValue);
        }
        $record = $query->orderBy('id')->first();

        if ($record) {
            return $record->id;
        }
        return null;
    }

    /**
     * Store the submission in the database
     */
    private function storeSubmission(): void
    {
        DB::transaction(function (): void {
            if ($this->draftCompletionId !== null && $this->resumeDraftCompletion()) {
                return;
            }

            // A draft may have been saved with different match values. Resolve
            // the final destination before transferring any of its attachments.
            $consumedDraftId = null;
            if ($this->draftCompletionId && $this->submissionId
                && ($match = $this->resolveRecordToUpdate($this->submissionData, completedOnly: true))) {
                $consumedDraftId = $this->submissionId;
                $this->submissionId = $match;
                $this->isClientProvidedSubmissionId = false;
            }

            if ($recordToUpdate = $this->resolveRecordToUpdate($this->submissionData)) {
                $this->submissionId = $recordToUpdate;
            }

            if ($this->submissionId) {
                $submission = $this->form->submissions()->lockForUpdate()->find($this->submissionId);
                if (!$submission && $this->isPartial && SubmissionUrlService::consumedDraft($this->form, $this->submissionId)) {
                    return;
                }
                if (!$submission) {
                    throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(FormSubmission::class, [$this->submissionId]);
                }

                if ($submission->status === FormSubmission::STATUS_COMPLETED && !$this->allowCompletedUpdate) {
                    if ($this->isPartial) {
                        return;
                    }

                    // Older jobs with an explicit destination have no draft retry marker.
                    if ($this->isClientProvidedSubmissionId) {
                        if (isset($this->verifiedPayment)) {
                            throw ValidationException::withMessages([
                                $this->verifiedPayment['field'] => 'This response was already received. Contact the form owner if you need help with your payment.',
                            ]);
                        }

                        $this->formData = $submission->data ?? [];
                        $this->eventDelivered = true;
                        return;
                    }
                }
            } else {
                $submission = new FormSubmission();
                $submission->form_id = $this->form->id;
            }

            if (!$this->submissionId) {
                $submission->public_id = $this->draftCompletionId ?? Str::uuid()->toString();
            }

            $receiptKey = null;
            if (isset($this->verifiedPayment)) {
                $payments = app(FormPaymentService::class);
                $submission->public_id ??= Str::uuid()->toString();
                $claimed = $payments->claim(
                    $this->form,
                    $submission,
                    $this->verifiedPayment,
                    $this->allowCompletedUpdate && $submission->status === FormSubmission::STATUS_COMPLETED
                    && $this->isClientProvidedSubmissionId
                );
                if ($claimed) {
                    $receiptKey = $payments->receiptKey($this->verifiedPayment['account'], $this->verifiedPayment['intent']);
                }
            }

            $isNewSubmission = !$submission->exists;
            $this->isResubmission = $submission->status === FormSubmission::STATUS_COMPLETED;

            // Files belong to the locked destination and roll back with it.
            DB::afterRollBack(fn (): null => self::rollBackFiles($this->createdFiles));
            $formData = $this->prepareData();
            if ($this->isPartial) {
                foreach ($formData as $fieldId => $value) {
                    if ($this->autoIncrementMarker !== null && $value === $this->autoIncrementMarker) {
                        unset($formData[$fieldId]);
                    }
                }
            } elseif ($this->autoIncrementMarker !== null) {
                $existingData = $submission->exists ? ($submission->data ?? []) : [];
                $isCompletedEdit = $submission->exists && $submission->status === FormSubmission::STATUS_COMPLETED;
                $generatedAutoIncrementId = null;

                foreach ($formData as $fieldId => $value) {
                    if ($value !== $this->autoIncrementMarker) {
                        continue;
                    }

                    if ($this->isClientProvidedSubmissionId && array_key_exists($fieldId, $existingData)) {
                        $formData[$fieldId] = $existingData[$fieldId];
                        continue;
                    }

                    if ($isCompletedEdit) {
                        unset($formData[$fieldId]);
                        continue;
                    }

                    $generatedAutoIncrementId ??= FormAutoIncrementSequence::allocateNext($this->form);
                    $formData[$fieldId] = $generatedAutoIncrementId;
                }
            }

            // Only merge into storage. Previously recorded values must not
            // become part of this respondent's redirect or submission payload.
            $this->matchedByValue = $submission->exists && !$this->isClientProvidedSubmissionId;
            $preserveEmpty = $this->matchedByValue && $this->isResubmission && !$this->form->clear_empty_fields_on_update;
            $retained = $preserveEmpty ? ($submission->data ?? []) : [];
            if ($this->matchedByValue && $this->isResubmission) {
                // Both kinds of generated ID identify the existing record. Keep
                // them in storage even when empty answers normally clear fields.
                foreach ($this->form->properties as $field) {
                    if ($field['type'] !== 'text' || (empty($field['generates_uuid']) && empty($field['generates_auto_increment_id']))) {
                        continue;
                    }
                    $id = $field['id'];
                    if (isset($submission->data[$id])) {
                        $retained[$id] = $submission->data[$id];
                        unset($formData[$id]);
                    }
                }
            }
            $submission->data = array_replace($retained, $formData);
            $submission->completion_time = $this->completionTime;
            $submission->status = $this->isPartial
                ? FormSubmission::STATUS_PARTIAL
                : FormSubmission::STATUS_COMPLETED;

            $existingMeta = $submission->meta ?? [];
            $metaChanged = false;
            // Manual email retries rebuild the event from storage. Preserve the
            // submitted field set, never a second copy of the respondent's data.
            if ($this->matchedByValue) {
                $existingMeta['matched_submission_fields'] = array_keys($formData);
                $metaChanged = true;
            } elseif (isset($existingMeta['matched_submission_fields'])) {
                unset($existingMeta['matched_submission_fields']);
                $metaChanged = true;
            }
            if ($consumedDraftId) {
                $hash = $this->form->submissions()->whereKey($consumedDraftId)->value('public_id');
                $existingMeta['consumed_drafts'][] = hash('sha256', (string) $consumedDraftId);
                if ($hash) {
                    $existingMeta['consumed_drafts'][] = hash('sha256', $hash);
                }
                $metaChanged = true;
            }
            // A field match on the same row must preserve the first job's retry marker.
            if ($this->draftCompletionId !== null && !$this->isResubmission && $this->originalDraftId === $submission->id) {
                $existingMeta['draft_completion_id'] = $this->draftCompletionId;
                $metaChanged = true;
            } elseif ($this->draftCompletionId !== null && !$isNewSubmission) {
                $existingMeta['matched_draft_completions'][] = $this->draftCompletionId;
                $metaChanged = true;
            }

            if (!$this->isPartial && !$this->isResubmission && $this->submittedAt !== null) {
                $submission->submitted_at = Carbon::createFromTimestampUTC($this->submittedAt);
            }

            if ($this->prefilledFileCopies !== []) {
                $existingMeta['prefilled_files'] = array_replace($existingMeta['prefilled_files'] ?? [], $this->prefilledFileCopies);
                $metaChanged = true;
            }

            if ($isNewSubmission && !empty($this->attribution)) {
                $existingMeta['attribution'] = $this->attribution;
                $metaChanged = true;
            }

            if ($this->form->enable_ip_tracking && $this->form->workspace->hasFeature('enable_ip_tracking') && $this->submitterIp) {
                $existingMeta['ip_address'] = $this->submitterIp;
                $metaChanged = true;
            }

            if ($receiptKey !== null) {
                $existingMeta['payment_receipts'][$receiptKey] = ['completion_time' => $this->completionTime]
                    + app(FormSubmissionProcessor::class)->getRedirectData($this->form, $formData);
                $metaChanged = true;
            }

            $this->completedAt = $submission->submitted_at?->toIso8601ZuluString();
            $this->storedMeta = $existingMeta;
            unset($this->storedMeta['pending_completion_events'], $this->storedMeta['payment_receipts']);
            if ($this->draftCompletionId) {
                // Commit the exact processed payload with the retry marker, then
                // remove it once the event has been dispatched successfully.
                $existingMeta['pending_completion_events'][$this->draftCompletionId] = encrypt([
                    $formData, $this->storedMeta, $this->completedAt, $this->isResubmission,
                ]);
                $metaChanged = true;
            }
            if ($metaChanged) {
                $submission->meta = $existingMeta;
            }

            $submission->save();
            if ($consumedDraftId) {
                // A second accepted completion can still name an upload the
                // first omitted. Keep draft uploads with the target's history.
                $draft = $this->form->submissions()->findOrFail($consumedDraftId);
                app(SubmissionFileRegistryService::class)->inheritDraftFiles($submission, $draft);
                app(DeleteFormSubmission::class)->execute($this->form, $consumedDraftId, invalidateCaches: false);
            }
            $this->formData = $formData;
            $this->submissionId = $submission->id;
        });
    }

    /**
     * Retrieve data from request object, and pre-format it if needed.
     * - Replace notionforms id with notion field ids
     * - Clean \ in select id values
     * - Stores file and replace value with url
     * - Generate auto increment id & unique id features for rich text field
     */
    private function getFormData(): array
    {
        $data = $this->submissionData;
        $finalData = [];
        $properties = collect($this->form->properties);

        foreach ($data as $answerKey => $answerValue) {
            $field = $properties->where('id', $answerKey)->first();
            if (!$field) {
                continue;
            }

            // For editable submissions, always include empty values to clear fields
            // For field-matching updates, respect the form's clear_empty_fields_on_update setting
            $shouldSkipEmpty = !$this->isClientProvidedSubmissionId && !($this->form->clear_empty_fields_on_update ?? false);
            if ($shouldSkipEmpty && empty($answerValue) && $answerValue !== 0 && $answerValue !== '0' && $answerValue !== false) {
                continue;
            }


            // Sanitize only rich text; plain text fields are stored as-is and rendered safely in UI
            if ($field['type'] === 'rich_text') {
                if (is_string($answerValue)) {
                    // Ensure rich text is cleaned with strict allowlist (defense-in-depth)
                    $answerValue = Purify::clean($answerValue);
                }
            }

            if (
                ($field['type'] == 'url' && isset($field['file_upload']) && $field['file_upload'])
                || $field['type'] == 'files'
            ) {
                if (is_array($answerValue)) {
                    $processedFiles = [];
                    foreach ($answerValue as $fileItem) {
                        if (is_string($fileItem) && !empty($fileItem)) {
                            $singleStoredFile = $this->storeFile($fileItem, $field);
                            if ($singleStoredFile) {
                                $processedFiles[] = $singleStoredFile;
                            }
                        }
                    }
                    $finalData[$field['id']] = $processedFiles;
                } else {
                    if (is_string($answerValue) && !empty($answerValue)) {
                        $singleFileResult = $this->storeFile($answerValue, $field);
                        $finalData[$field['id']] = $singleFileResult;
                    } else {
                        $finalData[$field['id']] = $this->storeFile($answerValue, $field); // Handles null/empty $answerValue by returning null
                    }
                }
            } else {
                // Standard field processing (text, ID generation, etc.)
                if (isset($field['generates_uuid']) && $field['generates_uuid'] && $field['type'] == 'text') {
                    if (empty($answerValue) || !Str::isUuid($answerValue)) {
                        $finalData[$field['id']] = $this->workspaceHasIdGenerationAccess() ? Str::uuid()->toString() : 'Please upgrade your OpenForm subscription to use our ID generation features';
                    } else {
                        $finalData[$field['id']] = $answerValue;
                    }
                } elseif (isset($field['generates_auto_increment_id']) && $field['generates_auto_increment_id'] && $field['type'] == 'text') {
                    if (empty($answerValue) || !is_numeric($answerValue)) {
                        $finalData[$field['id']] = $this->autoIncrementIdPlaceholder();
                    } else {
                        $finalData[$field['id']] = $answerValue;
                    }
                } else {
                    $finalData[$field['id']] = $answerValue;
                }
            }
            // Special field types
            if ($field['type'] == 'signature') {
                $finalData[$field['id']] = $this->storeSignature($answerValue);
            }
            if ($field['type'] == 'phone_number' && $answerValue && ctype_alpha(substr($answerValue, 0, 2)) && (!isset($field['use_simple_text_input']) || !$field['use_simple_text_input'])) {
                $finalData[$field['id']] = substr($answerValue, 2);
            }
        }
        return $finalData;
    }

    // This is use when updating a record, and file uploads aren't changed.
    private function isSkipForUpload(string $value): bool
    {
        $parser = StorageFileNameParser::parse($value);
        $canonicalStoredName = $parser->getMovedFileName();

        if (!$canonicalStoredName) {
            return false; // Input $value couldn't be resolved to a canonical stored name format
        }

        $fullPathToCheck = FileUploadPathService::getFileUploadPath($this->form->id, $canonicalStoredName);
        return Storage::exists($fullPathToCheck);
    }

    /**
     * Custom Back-end Value formatting. Use case:
     * - File uploads (move file from tmp storage to persistent)
     *
     * File can have 2 formats:
     * - file_name-{uuid}.{ext}
     * - {uuid}
     */
    private function storeFile(?string $value, ?array $field = null): ?string
    {
        if (is_null($value) || empty($value)) {
            return null;
        }
        // Re-check URLs here because partial submissions may skip request validation.
        // Submission processing must never move shared form assets.
        if (filter_var($value, FILTER_VALIDATE_URL) !== false) {
            if ($assetName = FileUploadPathService::resolvePrefilledAssetUrl($value, $field)) {
                if ($this->existingFileCopies === null) {
                    $existingSubmission = $this->submissionId ? $this->form->submissions()->findOrFail($this->submissionId) : null;
                    $this->existingFileCopies = $existingSubmission?->meta['prefilled_files'] ?? [];
                }
                $copyKey = hash('sha256', json_encode([$field['id'], $assetName]));
                $existingCopy = $this->prefilledFileCopies[$copyKey] ?? $this->existingFileCopies[$copyKey] ?? null;
                if ($existingCopy && Storage::exists(FileUploadPathService::getFileUploadPath($this->form->id, $existingCopy))) {
                    return $existingCopy;
                }
                $parser = StorageFileNameParser::parse($assetName);
                $parser->uuid = (string) Str::uuid();
                $newFileName = $parser->getMovedFileName();
                $this->copyFile('assets/forms/' . $assetName, $newFileName);
                $this->prefilledFileCopies[$copyKey] = $newFileName;
                return $newFileName;
            }
            return $this->reuseStoredFile(FileUploadPathService::resolveSubmissionFileUrl($value, $this->form->id));
        }

        $shouldSkip = $this->isSkipForUpload($value);

        if ($shouldSkip) {
            // File (based on canonical name derived from $value) already exists in permanent storage.
            // Return its canonical name.
            $parser = StorageFileNameParser::parse($value);
            return $this->reuseStoredFile($parser->getMovedFileName() ?? $value);
        }

        // Process as a new file upload (or one whose temp version needs to be moved)
        $fileNameParser = StorageFileNameParser::parse($value); // $value is the temp file reference (e.g., originalname_uuid.ext or uuid)

        if (!$fileNameParser->uuid) {
            return null; // Cannot derive UUID from the reference
        }
        $fileNameInTmp = FileUploadPathService::getTmpFileUploadPath($fileNameParser->uuid);
        if (!Storage::exists($fileNameInTmp)) {
            return null; // Temporary file not found
        }
        $movedFileName = $fileNameParser->getMovedFileName(); // This is the canonical name for storage
        if (empty($movedFileName)) {
            return null; // Canonical name generation failed
        }
        $completeNewFilename = FileUploadPathService::getFileUploadPath($this->form->id, $movedFileName);
        if (!Storage::move($fileNameInTmp, $completeNewFilename)) {
            throw new \RuntimeException('File storage failed.');
        }
        $this->createdFiles[$completeNewFilename] = $fileNameInTmp;
        return $movedFileName;
    }

    private function reuseStoredFile(?string $file): ?string
    {
        if (!$file) {
            return $file;
        }

        // A tab can retire its hash and still hold the previous upload name.
        // Keep a stable mapping when the new draft posts that name again.
        $copyKey = hash('sha256', 'upload:' . $file);
        $targetId = $this->submissionId;
        $path = FileUploadPathService::getFileUploadPath($this->form->id, $file);
        $pathHash = hash('sha256', $path);
        if ($targetId) {
            $target = $this->form->submissions()->findOrFail($targetId);
            if ($existing = $target->meta['prefilled_files'][$copyKey] ?? null) {
                return $existing;
            }
            // The matched record takes ownership of files from a consumed
            // draft, so a second tab can still submit the original name.
            if ($this->originalDraftId && $this->originalDraftId !== $targetId
                && $this->form->submissions()->whereKey($this->originalDraftId)
                    ->where('status', FormSubmission::STATUS_PARTIAL)
                    ->whereHas('storedFiles', fn ($query): \Illuminate\Database\Eloquent\Builder => $query->where('path_hash', $pathHash))->exists()) {
                return $file;
            }
            if ($target->storedFiles()->where('path_hash', $pathHash)->exists()
                || in_array($path, app(\App\Service\Forms\SubmissionFilePathService::class)->fromData($this->form, $target->data ?? []), true)) {
                return $file;
            }
        } elseif (!$this->draftCompletionId && !$this->form->enable_partial_submissions
            && !FormSubmissionFile::where('path_hash', $pathHash)->exists()
            && !FormSubmissionFileDeletion::where('path', $path)->exists()) {
            // Keep an unclaimed upload in place. Disabling autosave does not
            // release an earlier answer's ownership or cancel a queued deletion.
            return $file;
        }
        if (isset($this->prefilledFileCopies[$copyKey])) {
            return $this->prefilledFileCopies[$copyKey];
        }

        // Deleting either answer must not remove the other answer's upload.
        $parser = StorageFileNameParser::parse($file);
        // Older signed files predate the UUID suffix used by the parser.
        if (!$parser->uuid && pathinfo($file, PATHINFO_EXTENSION) !== '') {
            $parser->fileName = pathinfo($file, PATHINFO_FILENAME);
            $parser->extension = pathinfo($file, PATHINFO_EXTENSION);
        }
        // Sanitizing an international upload name can leave only "_<uuid>.ext".
        if ($parser->extension && !$parser->fileName) {
            $parser->fileName = 'file';
        }
        $parser->uuid = (string) Str::uuid();
        $copy = $parser->getMovedFileName();
        $this->copyFile($path, $copy);
        $this->prefilledFileCopies[$copyKey] = $copy;
        return $copy;
    }

    private function storeSignature(?string $value): ?string
    {
        // If $value looks like a filename (already processed, e.g. during skip or previous handling)
        if ($value && preg_match('/^[\/\w\-. ]+$/', $value)) {
            return $this->storeFile($value); // Re-run through storeFile for consistency / skip logic
        }
        // If $value is base64 data
        if ($value == null || !isset(explode(',', $value)[1])) {
            return null;
        }
        $fileName = 'sign_' . (string) Str::uuid() . '.png';
        $completeNewFilename = FileUploadPathService::getFileUploadPath($this->form->id, $fileName);
        if (!Storage::put($completeNewFilename, base64_decode(explode(',', $value)[1]))) {
            throw new \RuntimeException('File storage failed.');
        }
        $this->createdFiles[$completeNewFilename] = null;
        return $fileName;
    }

    private function copyFile(string $source, string $fileName): void
    {
        $path = FileUploadPathService::getFileUploadPath($this->form->id, $fileName);
        if (!Storage::copy($source, $path)) {
            throw new \RuntimeException('File storage failed.');
        }
        $this->createdFiles[$path] = null;
    }

    private static function rollBackFiles(array $files): void
    {
        foreach ($files as $path => $temporaryPath) {
            // Report cleanup failures without masking the SQL error or skipping later files.
            rescue(static fn (): null => retry(3, static function () use ($path, $temporaryPath): void {
                if ($temporaryPath !== null && FormSubmissionFile::where('path_hash', hash('sha256', $path))->exists()) {
                    return;
                }

                $restored = $temporaryPath !== null && !Storage::exists($temporaryPath)
                    ? Storage::move($path, $temporaryPath)
                    : Storage::delete($path);
                if (!$restored) {
                    throw new \RuntimeException("Could not roll back submission file {$path}.");
                }
            }, 100));
        }
    }

    /**
     * Adds prefill from hidden fields
     */
    private function addHiddenPrefills(array &$formData): void
    {
        collect($this->form->properties)->filter(function ($property): bool {
            return FormLogicPropertyResolver::isHidden($property, $this->submissionData, $this->form);
        })->each(function (array $property) use (&$formData): void {
            // If a value is already set, we don't do anything for this property
            if (array_key_exists($property['id'], $formData) && $formData[$property['id']] !== '' && $formData[$property['id']] !== [] && !is_null($formData[$property['id']])) {
                return;
            }

            // Handle ID Generation for text fields
            if ($property['type'] == 'text') {
                if (isset($property['generates_uuid']) && $property['generates_uuid']) {
                    $formData[$property['id']] = $this->workspaceHasIdGenerationAccess() ? Str::uuid()->toString() : 'Please upgrade your OpenForm subscription to use our ID generation features';
                    return;
                }

                if (isset($property['generates_auto_increment_id']) && $property['generates_auto_increment_id']) {
                    $formData[$property['id']] = $this->autoIncrementIdPlaceholder();
                    return; // ID generated, so we skip prefill logic for this field.
                }
            }

            // From here, it's prefill logic.
            if (!isset($property['prefill'])) {
                return;
            }
            if (in_array($property['type'], ['files']) || ($property['type'] == 'url' && isset($property['file_upload']) && $property['file_upload'])) {
                return;
            }

            if ($property['type'] === 'date' && isset($property['prefill_today']) && $property['prefill_today']) {
                $formData[$property['id']] = now()->format((isset($property['with_time']) && $property['with_time']) ? 'Y-m-d H:i' : 'Y-m-d');
            } else {
                $formData[$property['id']] = $property['prefill'];
            }
        });
    }

    /**
     * Get the processed form data including the submission ID
     */
    public function getProcessedData(): array
    {
        if ($this->formData === null) {
            $this->formData = $this->getFormData();
        }
        $data = $this->formData;
        $data['submission_id'] = $this->submissionId;
        return $data;
    }

    private function workspaceHasIdGenerationAccess(): bool
    {
        $workspace = $this->form->workspace;
        if (!$workspace) {
            return false;
        }

        return $workspace->hasFeature(Feature::ID_GENERATION);
    }

    private function autoIncrementIdPlaceholder(): string|\stdClass
    {
        if (!$this->workspaceHasIdGenerationAccess()) {
            return 'Please upgrade your OpenForm subscription to use our ID generation features';
        }

        return $this->autoIncrementMarker ??= new \stdClass();
    }
}
