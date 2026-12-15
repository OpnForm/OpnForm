<?php

namespace App\Jobs\Form;

use App\Events\Forms\FormSubmitted;
use App\Service\Storage\FileUploadPathService;
use App\Models\Forms\Form;
use App\Models\Forms\FormSubmission;
use App\Service\Forms\FormPaymentService;
use App\Service\Billing\Feature;
use App\Service\Forms\FormAutoIncrementSequence;
use App\Service\Forms\FormLogicPropertyResolver;
use App\Service\Forms\SubmissionFilePathService;
use App\Service\Forms\SubmissionUploadFields;
use App\Service\Forms\FormSubmissionProcessor;
use App\Service\Forms\SubmissionAttribution;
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

    private const string AUTO_INCREMENT_ID_PLACEHOLDER = '__opnform_auto_increment_id__';

    public ?int $submissionId = null;

    /**
     * Allows a completed response to be updated by an authorized edit.
     */
    public bool $allowCompletedUpdate = false;

    public bool $editedByOwner = false;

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

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        $this->extractMetadata();
        $finalizingDraft = !$this->isPartial && $this->submissionId !== null && !$this->allowCompletedUpdate;
        if (!isset($this->verifiedPayment) && !$finalizingDraft) {
            $this->prepareFormData();
        }
        if (!$this->storeSubmission()) {
            return;
        }
        $this->formData['submission_id'] = $this->submissionId;
        if (!$this->isPartial) {
            $event = new FormSubmitted($this->form, $this->formData, $this->storedMeta);
            $event->submittedAt = $this->submittedAt;
            $event->completedAt = $this->completedAt;
            $event->isResubmission = $this->isResubmission;
            event($event);
        }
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
    private function resolveRecordToUpdate(array $submissionData): ?int
    {
        if (!$this->form->workspace?->hasFeature(Feature::EDITABLE_SUBMISSIONS) || !isset($this->form->database_fields_update) || $this->submissionId) {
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

        $query = $this->form->submissions();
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
        $record = $query->first();

        if ($record) {
            return $record->id;
        }
        return null;
    }

    private function prepareFormData(): void
    {
        $this->formData = $this->getFormData();
        $this->addHiddenPrefills($this->formData);
    }

    private function storeSubmission(): bool
    {
        return DB::transaction(function (): bool {
            $requestedSubmissionId = $this->submissionId;
            if ($recordToUpdate = $this->resolveRecordToUpdate($this->submissionData)) {
                $this->submissionId = $recordToUpdate;
            }

            if ($this->submissionId) {
                $submission = $this->form->submissions()->lockForUpdate()->findOrFail($this->submissionId);

                if (!$this->allowCompletedUpdate && $submission->status === FormSubmission::STATUS_COMPLETED) {
                    if ($this->isPartial) {
                        return false;
                    }

                    if ($requestedSubmissionId !== null) {
                        if (isset($this->verifiedPayment)) {
                            throw ValidationException::withMessages([
                                $this->verifiedPayment['field'] => 'This response was already received. Contact the form owner if you need help with your payment.',
                            ]);
                        }

                        $this->formData = $submission->data ?? [];

                        return false;
                    }
                }
            } else {
                $submission = new FormSubmission();
                $submission->form_id = $this->form->id;
            }

            if (!$this->submissionId) {
                $submission->public_id = Str::uuid()->toString();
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
                    && $requestedSubmissionId !== null && $submission->id === $requestedSubmissionId
                );
                if ($claimed) {
                    $receiptKey = $payments->receiptKey($this->verifiedPayment['account'], $this->verifiedPayment['intent']);
                }
            }

            if ($this->formData === null) {
                $this->prepareFormData();
            }

            $formData = &$this->formData;
            $isNewSubmission = !$submission->exists;
            $this->isResubmission = $submission->status === FormSubmission::STATUS_COMPLETED;

            if ($this->isPartial) {
                foreach ($formData as $fieldId => $value) {
                    if ($value === self::AUTO_INCREMENT_ID_PLACEHOLDER) {
                        unset($formData[$fieldId]);
                    }
                }
            } elseif (in_array(self::AUTO_INCREMENT_ID_PLACEHOLDER, $formData, true)) {
                $existingData = $submission->exists ? ($submission->data ?? []) : [];
                $isCompletedEdit = $submission->exists && $submission->status === FormSubmission::STATUS_COMPLETED;
                $generatedAutoIncrementId = null;

                foreach ($formData as $fieldId => $value) {
                    if ($value !== self::AUTO_INCREMENT_ID_PLACEHOLDER) {
                        continue;
                    }

                    if (array_key_exists($fieldId, $existingData)) {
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

            $submission->data = $formData;
            $submission->completion_time = $this->completionTime;
            $submission->status = $this->isPartial
                ? FormSubmission::STATUS_PARTIAL
                : FormSubmission::STATUS_COMPLETED;

            // The editor omits historical answers that no longer fit an upload.
            // A signature input can also echo the name of a single attachment.
            if ($submission->exists && $this->isClientProvidedSubmissionId) {
                $previous = $submission->getOriginal('data') ?? [];
                $storedAnswers = $submission->data ?? [];
                $echoedSignatures = [];
                $resolved = null;
                foreach ($this->form->properties as $field) {
                    $id = $field['id'] ?? null;
                    $type = $field['type'] ?? null;
                    $isUrlUpload = $type === 'url' && !empty($field['file_upload']);
                    if ($isUrlUpload) {
                        $type = 'files';
                    }
                    if ($id === null || !isset($previous[$id]) || !in_array($type, ['files', 'signature'], true)) {
                        continue;
                    }
                    $provided = array_key_exists($id, $this->submissionData);
                    if ($provided && $type !== 'signature') {
                        continue;
                    }
                    $original = $previous[$id];
                    $resolved ??= app(SubmissionUploadFields::class)->resolveWithUploads(
                        $this->form,
                        $previous,
                        $submission->getOriginal('status') === FormSubmission::STATUS_PARTIAL,
                        $submission
                    );
                    [$previousTypes, $references] = $resolved;
                    if ($provided) {
                        $incoming = $this->submissionData[$id];
                        // Compare exactly what the editor received, even when a
                        // missing legacy file was filtered from the original list.
                        $items = $references[$id] ?? [];
                        $stored = count($items) === 1 ? $items[0] : null;
                        if (is_string($incoming) && $incoming !== '' && is_string($stored)
                            && ($stored === $incoming || SubmissionFilePathService::storedName($this->form, $stored) === $incoming)) {
                            $storedAnswers[$id] = $original;
                            $echoedSignatures[$id] = $original;
                        }
                        continue;
                    }
                    // The editor omits answers that the resource did not expose as uploads.
                    if (!in_array($previousTypes[$id] ?? null, ['files', 'signature'], true)
                        || ($type === 'signature' && is_array($original))) {
                        $storedAnswers[$id] = $original;
                    }
                }
                $submission->data = $storedAnswers;
                // An authenticated editor can retain omitted attachments. A
                // respondent can only echo a signature they actually supplied.
                $eventAnswers = $this->editedByOwner ? $storedAnswers : $echoedSignatures;
                if ($eventAnswers) {
                    [, $eventFiles] = app(SubmissionUploadFields::class)->resolveWithUploads(
                        $this->form,
                        $eventAnswers,
                        $this->isPartial,
                        $submission
                    );
                    foreach ($eventFiles as $id => $items) {
                        $formData[$id] = is_array($eventAnswers[$id]) ? $items : $eventAnswers[$id];
                    }
                }
            }

            $existingMeta = $submission->meta ?? [];
            $metaChanged = false;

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

            if ($metaChanged) {
                $submission->meta = $existingMeta;
            }

            $submission->save();
            $this->submissionId = $submission->id;
            $this->storedMeta = $existingMeta;
            unset($this->storedMeta['payment_receipts']);
            $this->completedAt = $submission->submitted_at?->toIso8601ZuluString();

            return true;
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

    private function hasStoredUpload(?string $canonicalStoredName): bool
    {
        if (!$canonicalStoredName) {
            return false;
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
                if ($this->prefilledFileCopies === []) {
                    $existingSubmissionId = $this->submissionId ?? $this->resolveRecordToUpdate($this->submissionData);
                    if ($existingSubmissionId) {
                        $existingSubmission = $this->form->submissions()->findOrFail($existingSubmissionId);
                        $this->prefilledFileCopies = $existingSubmission->meta['prefilled_files'] ?? [];
                    }
                }
                $copyKey = hash('sha256', json_encode([$field['id'], $assetName]));
                $existingCopy = $this->prefilledFileCopies[$copyKey] ?? null;
                if ($existingCopy && Storage::exists(FileUploadPathService::getFileUploadPath($this->form->id, $existingCopy))) {
                    return $existingCopy;
                }
                $parser = StorageFileNameParser::parse($assetName);
                $parser->uuid = (string) Str::uuid();
                $newFileName = $parser->getMovedFileName();
                if (!Storage::copy('assets/forms/' . $assetName, FileUploadPathService::getFileUploadPath($this->form->id, $newFileName))) {
                    throw new \RuntimeException('File storage failed.');
                }
                $this->prefilledFileCopies[$copyKey] = $newFileName;
                return $newFileName;
            }
            return FileUploadPathService::resolveSubmissionFileUrl($value, $this->form->id);
        }

        $storedName = StorageFileNameParser::parse($value)->getMovedFileName();
        if ($field && $this->isClientProvidedSubmissionId && $storedName !== $value) {
            $fieldId = $field['id'];
            $names = once(function () use ($fieldId): array {
                $previous = once(fn (): array => $this->form->submissions()->findOrFail($this->submissionId)->data ?? []);
                return app(SubmissionUploadFields::class)->retainedNames($this->form, $previous, $fieldId);
            });
            if (isset($names[$value])) {
                return $value;
            }
        }

        $shouldSkip = $this->hasStoredUpload($storedName);

        if ($shouldSkip) {
            // File (based on canonical name derived from $value) already exists in permanent storage.
            // Return its canonical name.
            $parser = StorageFileNameParser::parse($value);
            return $parser->getMovedFileName() ?? $value; // Fallback to $value if canonical somehow fails (defensive)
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
        return $movedFileName;
    }

    private function storeSignature(?string $value): ?string
    {
        // If $value looks like a filename (already processed, e.g. during skip or previous handling)
        if ($value && !str_starts_with($value, 'data:') && !str_contains($value, '/')
            && StorageFileNameParser::parse($value)->uuid) {
            return $this->storeFile($value); // Re-run through storeFile for consistency / skip logic
        }
        // A legacy filename can itself contain a comma.
        if (!$value || !preg_match('~^data:image/[\w.+-]+(?:;[\w.+-]+=[^;,\r\n]+)*;base64,~i', $value, $header)) {
            return null;
        }
        $image = base64_decode(substr($value, strlen($header[0])), true);
        if ($image === false || $image === '') {
            return null;
        }
        $fileName = 'sign_' . (string) Str::uuid() . '.png';
        $completeNewFilename = FileUploadPathService::getFileUploadPath($this->form->id, $fileName);
        if (!Storage::put($completeNewFilename, $image)) {
            throw new \RuntimeException('File storage failed.');
        }
        return $fileName;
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

    private function autoIncrementIdPlaceholder(): string
    {
        if (!$this->workspaceHasIdGenerationAccess()) {
            return 'Please upgrade your OpenForm subscription to use our ID generation features';
        }

        return self::AUTO_INCREMENT_ID_PLACEHOLDER;
    }
}
