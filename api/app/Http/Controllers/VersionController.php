<?php

namespace App\Http\Controllers;

use App\Http\Resources\VersionResource;
use App\Models\Forms\Form;
use App\Models\Forms\FormSubmission;
use App\Models\Version;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VersionController extends Controller
{
    protected $modelAliases = [
        'form' => Form::class,
        'submission' => FormSubmission::class,
    ];

    protected function getModelClass(string $alias): string
    {
        if (!isset($this->modelAliases[$alias])) {
            abort(400, 'Invalid model alias');
        }
        return $this->modelAliases[$alias];
    }

    public function index(Request $request, string $modelType, int $id): AnonymousResourceCollection
    {
        $modelClass = $this->getModelClass($modelType);

        $model = $modelClass::findOrFail($id);

        $this->authorize('view', $model);

        abort_unless(method_exists($model, 'versions'), 400, 'Model is not versionable');

        // Limit versions to prevent N+1 issues when calling diff() in the filter loop
        $versions = $model->versions()
            ->with('user')
            ->latest('created_at')
            ->take(50)
            ->get()
            ->filter(function ($version): bool {
                $diff = $version->diff();
                return !empty($diff) && count($diff) > 0;
            })
            ->values();

        return VersionResource::collection($versions);
    }

    public function restore(Request $request, int $versionId): JsonResponse
    {
        $version = Version::findOrFail($versionId);

        // Get the actual model from the database to verify ownership (prevents IDOR)
        $modelClass = $version->versionable_type;
        if (!class_exists($modelClass)) {
            abort(404, 'Version not found');
        }
        $model = $modelClass::findOrFail($version->versionable_id);

        $workspace = $model->workspace ?? ($model->form->workspace ?? null);
        abort_unless($workspace, 404, 'Workspace not found');
        $workspace->requireFeature('form_versioning');

        $this->authorize('update', $model);

        $version->revert();

        return $this->success([
            'message' => 'Version restored successfully.',
        ]);
    }
}
