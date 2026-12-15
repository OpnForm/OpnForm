<?php

namespace App\Http\Controllers;

use App\Http\Requests\Workspace\CustomDomainRequest;
use App\Http\Requests\Workspace\CustomCodeSettingsRequest;
use App\Http\Requests\Workspace\EmailSettingsRequest;
use App\Http\Requests\Workspace\ExternalFileLinkSettingsRequest;
use App\Http\Resources\WorkspaceResource;
use App\Models\User;
use App\Models\UserWorkspace;
use App\Models\Workspace;
use App\Service\Billing\Feature;
use App\Service\CustomDomainOwnershipService;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WorkspaceController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Workspace::class);

        // Eager load users with pivot roles to prevent N+1 queries in WorkspaceResource
        // Make this query identical to UserController to avoid duplicate database work
        $user = Auth::user();
        if ($user instanceof \App\Models\User) {
            $user->load([
                'workspaces' => function (BelongsToMany $query): void {
                    $query->withPivot('role')->with([
                        'users' => function (BelongsToMany $subQuery): void {
                            $subQuery->withPivot('role');
                        }
                    ]);
                }
            ]);
        }

        $workspaces = $user->workspaces;

        return WorkspaceResource::collection($workspaces);
    }

    public function saveCustomDomain(CustomDomainRequest $request, CustomDomainOwnershipService $ownership): WorkspaceResource
    {
        $this->authorize('adminAction', $request->workspace);
        $request->workspace->requireFeature('custom_domain');

        $existing = array_map(fn ($domain): string => strtolower(trim($domain)), $request->workspace->custom_domains ?? []);
        foreach (array_diff($request->customDomains, $existing) as $domain) {
            if (! $ownership->verify($request->workspace->id, $domain)) {
                throw ValidationException::withMessages([
                    'custom_domains' => "Add the TXT verification record for {$domain} to your DNS, wait for propagation, then save again.",
                ]);
            }
        }

        $request->workspace->custom_domains = $request->customDomains;
        $request->workspace->save();

        return new WorkspaceResource($request->workspace);
    }

    public function customDomainVerification(Request $request, Workspace $workspace, CustomDomainOwnershipService $ownership): JsonResponse
    {
        $this->authorize('adminAction', $workspace);
        $workspace->requireFeature('custom_domain');
        if (is_string($request->query('domain'))) {
            $request->merge(['domain' => strtolower(trim($request->query('domain')))]);
        }
        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:'.CustomDomainOwnershipService::MAX_DOMAIN_LENGTH, 'regex:'.CustomDomainOwnershipService::DOMAIN_REGEX],
        ]);

        return response()->json($ownership->challenge($workspace->id, $validated['domain']));
    }

    public function saveEmailSettings(EmailSettingsRequest $request): WorkspaceResource
    {
        $this->authorize('adminAction', $request->workspace);
        $request->workspace->requireFeature('custom_smtp');

        $request->workspace->update(['settings' => array_merge($request->workspace->settings, ['email_settings' => $request->validated()])]);

        return new WorkspaceResource($request->workspace);
    }

    public function saveCustomCodeSettings(CustomCodeSettingsRequest $request): WorkspaceResource
    {
        $this->authorize('adminAction', $request->workspace);
        $request->workspace->requireFeature(Feature::CUSTOM_CODE);

        $validated = $request->validated();
        $request->workspace->update([
            'settings' => array_merge($request->workspace->settings ?? [], [
                'custom_code' => $validated['custom_code'] ?? null,
                'custom_css' => $validated['custom_css'] ?? null,
            ]),
        ]);

        return new WorkspaceResource($request->workspace);
    }

    public function saveExternalFileLinkSettings(ExternalFileLinkSettingsRequest $request): WorkspaceResource
    {
        $this->authorize('adminAction', $request->workspace);

        $settings = $request->workspace->settings ?? [];
        $settings['external_file_links'] = [
            'expires_in_hours' => $request->validated('expires_in_hours'),
        ];

        $request->workspace->update(['settings' => $settings]);

        return new WorkspaceResource($request->workspace);
    }

    public function delete(Workspace $workspace): JsonResponse
    {
        $this->authorize('delete', $workspace);

        $id = $workspace->id;
        $workspace->delete();

        return $this->success([
            'message' => 'Workspace successfully deleted.',
            'workspace_id' => $id,
        ]);
    }

    public function create(Request $request): JsonResponse
    {
        $this->authorize('create', Workspace::class);

        $user   = $request->user();

        $this->validate($request, [
            'name' => 'required',
        ]);

        // Create workspace
        $workspace = Workspace::create([
            'name' => $request->name,
            'icon' => ($request->emoji) ? $request->emoji : '',
        ]);

        // Add relation with user. Use the pivot model so workspace entitlement listeners run.
        UserWorkspace::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'role' => User::ROLE_ADMIN,
        ]);

        $workspace->refresh();

        return $this->success([
            'message' => 'Workspace created.',
            'workspace_id' => $workspace->id,
            'workspace' => new WorkspaceResource($workspace),
        ]);
    }

    public function update(Request $request, Workspace $workspace): JsonResponse
    {
        $this->authorize('update', $workspace);

        $this->validate($request, [
            'name' => 'required',
        ]);

        $workspace->update([
            'name' => $request->name,
            'icon' => $request->emoji ?? '',
        ]);

        return $this->success([
            'message' => 'Workspace updated.',
            'workspace' => new WorkspaceResource($workspace),
        ]);
    }
}
