<?php

namespace App\Http\Controllers\Settings;

use App\Enterprise\Oidc\Models\IdentityConnection;
use App\Enterprise\Oidc\Requests\StoreOidcConnectionRequest;
use App\Enterprise\Oidc\Requests\UpdateOidcConnectionRequest;
use App\Enterprise\Oidc\RoleMapper;
use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Service\CustomDomainOwnershipService;
use App\Service\Telemetry\TelemetryEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OidcConnectionController extends Controller
{
    public function __construct(private readonly CustomDomainOwnershipService $ownership)
    {
    }

    /**
     * List OIDC connections for a workspace.
     */
    public function index(Workspace $workspace): JsonResponse
    {
        $this->authorize('viewAny', [IdentityConnection::class, $workspace]);

        // Show workspace-scoped and global connections
        // Eager load workspace relationship to prevent N+1 queries
        $connections = IdentityConnection::with('workspace')
            ->where(function ($q) use ($workspace): void {
                $q->where('workspace_id', $workspace->id)
                    ->orWhereNull('workspace_id');
            })
            ->get()
            ->map(function ($connection): array {
                return $this->formatConnection($connection);
            });

        return response()->json($connections);
    }

    /**
     * Store a new OIDC connection.
     */
    public function store(StoreOidcConnectionRequest $request, Workspace $workspace): JsonResponse
    {
        $this->authorize('create', [IdentityConnection::class, $workspace]);

        $data = $request->validated();

        // Enforce single OIDC connection per workspace
        $existing = IdentityConnection::where('workspace_id', $workspace->id)
            ->where('type', IdentityConnection::TYPE_OIDC)
            ->first();

        if ($existing) {
            abort(422, 'This workspace already has an OIDC connection. Please update or delete the existing one.');
        }

        $data['workspace_id'] = $workspace->id;

        // Generate redirect URL if not provided
        if (empty($data['redirect_path'])) {
            $data['redirect_path'] = front_url("/auth/{$data['slug']}/callback");
        }

        $connection = $this->saveNewDomain($workspace, $data);
        Cache::forget('feature_flags');

        telemetry(TelemetryEvent::SSO_CREATED);

        return response()->json($this->formatConnection($connection), 201);
    }

    /**
     * Show a specific OIDC connection.
     */
    public function show(Workspace $workspace, IdentityConnection $connection): JsonResponse
    {
        $this->ensureConnectionBelongsToWorkspace($workspace, $connection);
        $this->authorize('view', $connection);

        return response()->json($this->formatConnection($connection));
    }

    /**
     * Update an OIDC connection.
     */
    public function update(UpdateOidcConnectionRequest $request, Workspace $workspace, IdentityConnection $connection): JsonResponse
    {
        $this->ensureConnectionBelongsToWorkspace($workspace, $connection);
        $this->authorize('update', $connection);

        $data = $request->validated();

        // Don't update client_secret if not provided
        if (!isset($data['client_secret'])) {
            unset($data['client_secret']);
        }

        // Merge options if provided (to preserve other options)
        if (isset($data['options']) && is_array($data['options'])) {
            $existingOptions = $connection->options ?? [];
            $data['options'] = array_merge($existingOptions, $data['options']);
        }

        if (isset($data['domain']) && $data['domain'] !== $connection->domain) {
            $connection = $this->saveNewDomain($workspace, $data, $connection);
        } else {
            $connection->update($data);
        }
        Cache::forget('feature_flags');

        return response()->json($this->formatConnection($connection));
    }

    public function domainVerification(Workspace $workspace, IdentityConnection $connection): JsonResponse
    {
        $this->ensureConnectionBelongsToWorkspace($workspace, $connection);
        $this->authorize('update', $connection);

        return response()->json([
            'domain_verified_at' => $connection->domain_verified_at,
            'challenge' => $this->ownership->challenge($workspace->id, $connection->domain),
        ]);
    }

    public function verifyDomain(Workspace $workspace, IdentityConnection $connection): JsonResponse
    {
        $this->ensureConnectionBelongsToWorkspace($workspace, $connection);
        $this->authorize('update', $connection);

        if (! $this->isDomainVerified($workspace->id, $connection->domain)) {
            return response()->json([
                'message' => trans('auth.oidc_txt_missing'),
            ], 422);
        }

        $connection = $this->updateDomain($connection, ['domain_verified_at' => now()]);
        Cache::forget('feature_flags');

        return response()->json($this->formatConnection($connection));
    }

    private function isDomainVerified(int $workspaceId, string $domain): bool
    {
        if (config('app.self_hosted') === true && in_array(strtolower(trim($domain)), config('oidc.trusted_domains', []), true)) {
            return true;
        }

        return $this->ownership->verify($workspaceId, $domain);
    }

    private function saveNewDomain(Workspace $workspace, array $data, ?IdentityConnection $connection = null): IdentityConnection
    {
        $domain = $data['domain'];
        if (! $connection || strtolower(trim($connection->domain)) !== $domain) {
            $data['domain_verified_at'] = $this->isDomainVerified($workspace->id, $domain) ? now() : null;
        }

        // Another workspace may have saved the domain while DNS was resolving.
        $saved = Cache::lock('oidc-domain:'.hash('sha256', $domain), 15)->get(function () use ($connection, $data, $domain): ?IdentityConnection {
            $other = IdentityConnection::onWriteConnection()->whereRaw('LOWER(TRIM(domain)) = ?', [$domain]);
            if ($connection) {
                $other->whereKeyNot($connection->id);
            }
            if ($other->exists()) {
                return null;
            }

            return $connection ? $this->updateDomain($connection, $data) : IdentityConnection::create($data);
        });

        if (! $saved) {
            throw ValidationException::withMessages(['domain' => trans('validation.unique', ['attribute' => 'domain'])]);
        }

        return $saved;
    }

    private function updateDomain(IdentityConnection $connection, array $data): IdentityConnection
    {
        // Keep DNS lookups outside the lock and only apply their result to the domain we checked.
        return DB::transaction(function () use ($connection, $data): IdentityConnection {
            $current = IdentityConnection::lockForUpdate()->findOrFail($connection->id);
            abort_if($current->domain !== $connection->domain, 409, trans('auth.oidc_domain_changed'));
            $current->update($data);

            return $current;
        });
    }

    /**
     * Delete an OIDC connection.
     */
    public function destroy(Workspace $workspace, IdentityConnection $connection): JsonResponse
    {
        $this->ensureConnectionBelongsToWorkspace($workspace, $connection);
        $this->authorize('delete', $connection);

        $connection->delete();
        Cache::forget('feature_flags');

        return response()->json([], 204);
    }

    /**
     * Format connection for API response (hide sensitive data).
     */
    protected function formatConnection(IdentityConnection $connection): array
    {
        return [
            'id' => $connection->id,
            'workspace_id' => $connection->workspace_id,
            'name' => $connection->name,
            'slug' => $connection->slug,
            'domain' => $connection->domain,
            'domain_verified_at' => $connection->domain_verified_at,
            'type' => $connection->type,
            'issuer' => $connection->issuer,
            'client_id' => $connection->client_id,
            // Never expose client_secret
            'scopes' => $connection->scopes,
            'options' => $connection->options === null ? null : RoleMapper::normalizeOptions($connection->options),
            'redirect_url' => $connection->redirect_url,
            'enabled' => $connection->enabled,
            'created_at' => $connection->created_at,
            'updated_at' => $connection->updated_at,
        ];
    }

    protected function ensureConnectionBelongsToWorkspace(Workspace $workspace, IdentityConnection $connection): void
    {
        if ($connection->workspace_id !== null && $connection->workspace_id !== $workspace->id) {
            abort(404);
        }
    }
}
