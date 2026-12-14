<?php

namespace App\Http\Controllers\Forms;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreFormRequest;
use App\Http\Requests\UpdateFormRequest;
use App\Http\Requests\UploadAssetRequest;
use App\Http\Resources\FormListResource;
use App\Http\Resources\FormResource;
use App\Models\Forms\Form;
use App\Models\Version;
use App\Models\Workspace;
use App\Notifications\Forms\MobileEditorEmail;
use App\Rules\CustomSlugRule;
use App\Service\Billing\Feature;
use App\Service\Forms\FormCleaner;
use App\Service\Forms\FormCreationService;
use App\Service\Forms\FormDataNormalizer;
use App\Service\Forms\FormListStatsLoader;
use App\Service\Forms\FormStructureValidator;
use App\Service\Forms\FormUpdateService;
use App\Service\Storage\FileUploadPathService;
use App\Service\Storage\StorageFileNameParser;
use App\Service\Storage\UploadSecurityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class FormController extends Controller
{
    public const ASSETS_UPLOAD_PATH = 'assets/forms';

    private FormCleaner $formCleaner;

    public function __construct(
        private readonly FormCreationService $formCreation,
        private readonly FormUpdateService $formUpdate,
        private readonly FormDataNormalizer $formDataNormalizer,
        private readonly FormStructureValidator $formStructureValidator,
    ) {
        $this->middleware('auth', ['except' => ['uploadAsset']]);
        $this->formCleaner = new FormCleaner();
    }

    public function index(Request $request, Workspace $workspace, FormListStatsLoader $statsLoader): AnonymousResourceCollection
    {
        $this->authorize('ownsWorkspace', $workspace);
        $this->authorize('viewAny', Form::class);

        $perPage = min(max($request->integer('per_page', 10), 1), 100);

        // Select only columns needed for FormListResource (excludes heavy 'properties' and 'removed_properties')
        $forms = $workspace->forms()
            ->select([
                'id',
                'slug',
                'title',
                'visibility',
                'tags',
                'closes_at',
                'max_submissions_count',
                'workspace_id',
                'custom_domain',
                'created_at',
                'updated_at',
            ])
            ->with(['workspace'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $statsLoader->load($forms->getCollection());

        return FormListResource::collection($forms);
    }

    public function show(Form $form): FormResource
    {
        $this->authorize('view', $form);

        if (request()->has('version_id') && $form->workspace->hasFeature('form_versioning')) {
            // Verify that the version belongs to this form to prevent unauthorized access
            $version = Version::where('versionable_id', $form->id)
                ->where('versionable_type', Form::class)
                ->findOrFail(request()->get('version_id'));
            // Version::getModel() instantiates the versionable_type constrained above.
            /** @var Form $versionedForm */
            $versionedForm = $version->getModel();
            abort_unless($versionedForm instanceof Form, 404);

            // Fill any attributes missing from the version snapshot with values from the live form
            $missingAttributes = array_diff_key($form->getAttributes(), $versionedForm->getAttributes());
            foreach ($missingAttributes as $key => $value) {
                $versionedForm->setAttribute($key, $value);
            }

            // Preserve already loaded relationships from the current form
            foreach ($form->getRelations() as $relationName => $relationValue) {
                $versionedForm->setRelation($relationName, $relationValue);
            }

            $form = $versionedForm;
        }

        return (new FormResource($form))->setCleanings(
            $this->formCleaner->processForm(request(), $form)->simulateCleaning($form->requireWorkspace())->getPerformedCleanings()
        );
    }

    /**
     * Return all user forms, used for zapier
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException
     */
    public function indexAll(): AnonymousResourceCollection
    {
        $forms = collect();
        foreach (Auth::user()->workspaces as $workspace) {
            $this->authorize('ownsWorkspace', $workspace);
            $this->authorize('viewAny', Form::class);

            $workspaceHasBrandingRemoval = $workspace->hasFeature(Feature::BRANDING_REMOVAL);
            $newForms = $workspace->forms()->get()->map(function (Form $form) use ($workspace, $workspaceHasBrandingRemoval) {
                $form->setAttribute('extra', (object) [
                    'loadedWorkspace' => $workspace,
                    'workspaceHasBrandingRemoval' => $workspaceHasBrandingRemoval,
                    'userIsOwner' => true,
                ]);

                return $form;
            });

            $forms = $forms->merge($newForms);
        }

        return FormResource::collection($forms);
    }

    public function store(StoreFormRequest $request): JsonResponse
    {
        $workspace = Workspace::findOrFail($request->get('workspace_id'));
        $this->authorize('ownsWorkspace', $workspace);
        $this->authorize('create', [Form::class, $workspace]);

        $created = $this->formCreation->create($request->validated(), $request->user(), $workspace);
        $form = $created['form'];

        if ($created['has_cleaned']) {
            $formStatus = $form->workspace->is_trialing ? 'Non-trial' : 'Pro';
            $message =  'Form successfully created, but the ' . $formStatus . ' features you used will be disabled when sharing your form:';
        } else {
            $message =  'Form created.';
        }

        return $this->success([
            'message' => $message . ($form->visibility == 'draft' ? ' But other people won\'t be able to see the form since it\'s currently in draft mode' : ''),
            'form' => (new FormResource($form))->setCleanings($created['cleanings']),
            'users_first_form' => $request->user()->forms()->withTrashed()->count() == 1,
        ]);
    }

    public function update(UpdateFormRequest $request, Form $form): JsonResponse
    {
        $this->authorize('update', $form);

        $updated = $this->formUpdate->update($form, $request->validated());
        $form = $updated['form'];

        if ($updated['has_cleaned']) {
            $requiredUpgrade = collect($updated['cleaning_keys'])
                ->flatten()
                ->map(fn (string $feature) => app(\App\Service\Billing\PlanAccessService::class)->getFormFeatureRequiredTier($feature))
                ->filter()
                ->sortBy(fn (string $tier) => \App\Service\Billing\PlanTier::ORDER[$tier] ?? 0)
                ->last();

            $requiredUpgrade ??= \App\Service\Billing\PlanTier::PRO;
            $formStatus = $form->workspace->is_trialing ? 'Non-trial' : $requiredUpgrade;
            $message = 'Form successfully updated, but the ' . $formStatus . ' features you used will be disabled when sharing your form.';
        } else {
            $message = 'Form updated.';
        }

        return $this->success([
            'message' => $message . ($form->visibility == 'draft' ? ' But other people won\'t be able to see the form since it\'s currently in draft mode' : ''),
            'form' => (new FormResource($form))->setCleanings($updated['cleanings']),
        ]);
    }

    public function validateDefinition(UpdateFormRequest $request, Form $form): JsonResponse
    {
        $this->authorize('update', $form);

        return $this->success([
            'valid' => true,
            'message' => 'The form definition is valid.',
        ]);
    }

    public function destroy(Form $form): JsonResponse
    {
        $this->authorize('delete', $form);

        $form->delete();

        return $this->success([
            'message' => 'Form was deleted.',
        ]);
    }

    public function duplicate(Form $form): JsonResponse
    {
        $this->authorize('update', $form);

        $normalizedStructure = $this->formDataNormalizer->normalize([
            'properties' => $form->properties ?? [],
            'computed_variables' => $form->computed_variables ?? [],
        ]);
        $this->formStructureValidator->validate($normalizedStructure, $form->workspace);

        $copyData = $this->formCleaner->processData([
            'properties' => $normalizedStructure['properties'],
            'custom_domain' => $form->custom_domain,
            'custom_code' => $form->custom_code,
        ], workspace: $form->workspace)->getData();

        // Create copy
        $formCopy = $form->replicate();
        $formCopy->properties = $copyData['properties'];
        $formCopy->custom_code = $copyData['custom_code'];
        $formCopy->computed_variables = $normalizedStructure['computed_variables'];
        // generate new slug before changing title
        if (Str::isUuid($formCopy->slug)) {
            $formCopy->slug = Str::uuid();
        } else { // it will generate a new slug
            $formCopy->slug = null;
            $formCopy->save();
        }
        $formCopy->title = 'Copy of ' . $formCopy->title;
        $formCopy->removed_properties = [];
        $formCopy->save();

        return $this->success([
            'message' => 'Form successfully duplicated. You are now editing the duplicated version of the form.',
            'new_form' => new FormResource($formCopy),
        ]);
    }

    public function regenerateLink(Request $request, Form $form, $option): JsonResponse
    {
        $this->authorize('update', $form);

        if ($option == 'custom') {
            abort_unless(config('app.self_hosted'), 403, 'Custom form URLs are only available on self-hosted instances.');

            $validated = $request->validate([
                'slug' => ['required', 'string', 'max:100', new CustomSlugRule($form)],
            ]);
            $form->slug = $validated['slug'];
        } elseif ($option == 'slug') {
            $form->generateSlug();
        } elseif ($option == 'uuid') {
            $form->slug = Str::uuid();
        }
        $form->save();

        return $this->success([
            'message' => 'Form url successfully updated. Your new form url now is: ' . $form->share_url . '.',
            'form' => new FormResource($form),
        ]);
    }

    /**
     * Upload a form asset
     */
    public function uploadAsset(UploadAssetRequest $request, UploadSecurityService $uploadSecurityService): JsonResponse
    {
        $fileNameParser = StorageFileNameParser::parse($request->url);
        $assetFileName = $fileNameParser->getMovedFileName();
        if (!$fileNameParser->uuid || !$assetFileName
            || !FileUploadPathService::isValidFileName($request->url)
            || !FileUploadPathService::isValidFileName($assetFileName)) {
            throw ValidationException::withMessages([
                'url' => ['Invalid file.'],
            ]);
        }

        // Make sure we retrieve the file in tmp storage, move it to persistent
        $fileName = FileUploadPathService::getTmpFileUploadPath($fileNameParser->uuid);
        if (!Storage::exists($fileName)) {
            throw ValidationException::withMessages([
                'url' => ['File not found.'],
            ]);
        }
        if (Storage::size($fileName) > UploadAssetRequest::FORM_ASSET_MAX_SIZE) {
            throw ValidationException::withMessages([
                'url' => ['File is too large.'],
            ]);
        }

        try {
            $inspection = $uploadSecurityService->inspectStoredFile($fileName, $request->url);
        } catch (\App\Exceptions\UploadSecurityException $exception) {
            throw ValidationException::withMessages([
                'url' => [$exception->getMessage()],
            ]);
        }

        $newPath = self::ASSETS_UPLOAD_PATH . '/' . $assetFileName;
        if ($inspection->isSvg) {
            if (!Storage::put($newPath, $inspection->sanitizedContents)) {
                throw new \RuntimeException('File storage failed.');
            }
            Storage::delete($fileName);
        } else {
            if (!Storage::move($fileName, $newPath)) {
                throw new \RuntimeException('File storage failed.');
            }
        }

        // Build the public URL from the configured app URL instead of relying on
        // route(), which derives the host from the incoming request. Behind
        // reverse proxies (Docker / nginx) the request host can be empty or
        // malformed, producing host-less URLs such as "http:/forms/assets/..."
        // that the browser cannot resolve (see #1293).
        // Keep the named route so the asset path stays in sync with api.php,
        // and only pin the scheme/host to the configured APP_URL.
        $relativeUrl = route('forms.assets.show', [$assetFileName], false);
        $assetUrl = rtrim((string) config('app.url'), '/') . $relativeUrl;

        return $this->success([
            'message' => 'File uploaded.',
            'url' => $assetUrl,
        ]);
    }

    /**
     * File uploads retrieval
     */
    public function viewFile(Form $form, $fileName): JsonResponse|RedirectResponse
    {
        $this->authorize('view', $form);

        $path = FileUploadPathService::getFileUploadPath($form->id, $fileName);
        if (!Storage::exists($path)) {
            return $this->error([
                'message' => 'File not found.',
            ]);
        }

        return redirect()->to(Storage::temporaryUrl($path, now()->addMinutes(5)));
    }

    /**
     * Updates a form's workspace
     */
    public function updateWorkspace(Form $form, Workspace $workspace): JsonResponse
    {
        $this->authorize('update', $form);
        $this->authorize('ownsWorkspace', $workspace);
        $this->authorize('create', [Form::class, $workspace]);

        $form->workspace_id = $workspace->id;
        $form->creator_id = auth()->user()->id;
        $form->save();

        return $this->success([
            'message' => 'Form workspace updated successfully.',
        ]);
    }

    public function mobileEditorEmail(Form $form): JsonResponse
    {
        $this->authorize('update', $form);

        $form->creator->notify(new MobileEditorEmail($form->slug));

        return $this->success([
            'message' => 'Email sent.',
        ]);
    }
}
