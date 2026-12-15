<?php

namespace App\Enterprise\Oidc;

use App\Models\User;
use App\Models\UserWorkspace;
use App\Models\Workspace;

class DomainJoiner
{
    /**
     * Find workspace that should auto-join a user based on email domain.
     *
     * Checks settings.oidc.allowed_domain (dedicated OIDC domain field).
     */
    public function findWorkspaceForDomain(string $email): ?Workspace
    {
        $domain = $this->extractDomain($email);
        if (!$domain) {
            return null;
        }

        return Workspace::whereJsonContains('settings->oidc->allowed_domain', $domain)
            ->first();
    }

    /**
     * Extract domain from email address.
     */
    protected function extractDomain(string $email): ?string
    {
        $parts = explode('@', strtolower(trim($email)));
        return count($parts) === 2 ? $parts[1] : null;
    }

    /**
     * Called inside the provisioning transaction. Serialize role changes with
     * WorkspaceUserController so concurrent logins cannot remove the last admin.
     */
    public function ensureWorkspaceMembership(User $user, Workspace $workspace, ?string $mappedRole = null): string
    {
        Workspace::whereKey($workspace->id)->lockForUpdate()->firstOrFail();
        // Use current reads for both pivots. MySQL's repeatable-read snapshot
        // may predate another administrator's committed role change.
        $currentRole = UserWorkspace::where('workspace_id', $workspace->id)
            ->where('user_id', $user->id)
            ->lockForUpdate()
            ->value('role');

        // An unmatched group must not give a read-only member write access.
        $role = $mappedRole ?? ($currentRole === User::ROLE_READONLY ? User::ROLE_READONLY : User::ROLE_USER);
        if ($currentRole === $role) {
            return $role;
        }

        if ($currentRole === User::ROLE_ADMIN) {
            $otherAdmin = UserWorkspace::where('workspace_id', $workspace->id)
                ->where('role', User::ROLE_ADMIN)
                ->where('user_id', '!=', $user->id)
                ->lockForUpdate()
                ->first();
            if (!$otherAdmin) {
                return User::ROLE_ADMIN;
            }
        }

        if ($currentRole === null) {
            $user->workspaces()->attach($workspace->id, ['role' => $role]);
        } else {
            $user->workspaces()->updateExistingPivot($workspace->id, ['role' => $role]);
        }

        $workspace->flushWithOwners();
        $user->flush();

        return $role;
    }
}
