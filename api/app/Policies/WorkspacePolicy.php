<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Workspace;
use App\Models\UserWorkspace;
use App\Service\Billing\PlanAccessService;
use App\Service\UserHelper;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Auth\Access\Response;

class WorkspacePolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     *
     * @return bool
     */
    public function viewAny(User $user): bool
    {
        // Check if authenticated via Sanctum token
        if ($token = $user->currentAccessToken()) {
            return $token->can('workspaces-read');
        }

        return true;
    }

    /**
     * Determine whether the user can view the model.
     *
     * @return bool
     */
    public function view(User $user, Workspace $workspace): bool
    {
        if ($token = $user->currentAccessToken()) {
            $canAccess = $token->can('workspaces-read');

            return $canAccess && $user->ownsWorkspace($workspace);
        }

        return $user->ownsWorkspace($workspace);
    }

    /**
     * Determine whether the user can create models.
     *
     * @return bool|Response
     */
    public function create(User $user): bool|Response
    {
        $userTier = app(PlanAccessService::class)->getUserTier($user);
        $workspaceLimit = config("plans.limits.workspace_count.{$userTier}");
        $currentCount = $user->workspaces()->count();

        // null limit = unlimited
        if ($workspaceLimit !== null && $currentCount >= $workspaceLimit) {
            $tierName = app(PlanAccessService::class)->getTierDisplayName($userTier);

            return Response::deny("You have reached the workspace limit for {$tierName} plan. Upgrade to create additional workspaces.");
        }

        if ($token = $user->currentAccessToken()) {
            return $token->can('workspaces-write');
        }

        return true;
    }

    /**
     * Determine whether the user can update the model.
     *
     * @return bool|Response
     */
    public function update(User $user, Workspace $workspace): bool|Response
    {
        if (!$user->ownsWorkspace($workspace) || $workspace->isReadonlyUser($user)) {
            return Response::deny('You cannot update this workspace.');
        }

        if ($token = $user->currentAccessToken()) {
            return $token->can('workspaces-write');
        }

        return true;
    }

    /**
     * Determine whether the user can delete the model.
     *
     * @return bool|Response
     */
    public function delete(User $user, Workspace $workspace): bool|Response
    {
        if (!$this->adminAction($user, $workspace)) {
            return Response::deny('You need to be an admin of this workspace to do this.');
        }

        if ($user->workspaces()->count() <= 1) {
            return Response::deny('You cannot delete your last workspace. Delete your account instead.');
        }

        return true;
    }

    /**
     * Determine whether the user can restore the model.
     *
     * @return bool
     */
    public function restore(User $user, Workspace $workspace): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     *
     * @return bool
     */
    public function forceDelete(User $user, Workspace $workspace): bool
    {
        return false;
    }

    public function inviteUser(User $user, Workspace $workspace): bool|Response
    {
        if (!$this->adminAction($user, $workspace)) {
            return Response::deny('You need to be an admin of this workspace to do this.');
        }

        if (!$workspace->hasFeature('invite_user')) {
            return Response::deny('A Pro plan is required to invite users.');
        }

        // In case of special license, check license limit
        $billingOwner = $workspace->billingOwners()->first();
        if ($billingOwner && ($license = $billingOwner->activeLicense())) {
            $userActiveMembers = (new UserHelper($billingOwner))->getActiveMembersCount();
            if ($userActiveMembers >= $license->max_users_limit_count) {
                return Response::deny('You have reached the maximum number of users allowed with your license.');
            }
        }

        // If using Sanctum token, require write ability first
        if ($token = $user->currentAccessToken()) {
            if (! $token->can('workspaces-write')) {
                return Response::deny('Token lacks workspaces:write ability.');
            }
        }

        return true;
    }

    /**
     * Determine whether the user is an admin in the workspace.
     *
     * @return bool
     */
    public function adminAction(User $user, Workspace $workspace): bool
    {
        // Sanctum token must include write ability
        if ($token = $user->currentAccessToken()) {
            if (! $token->can('workspaces-write')) {
                return false;
            }
        }

        $userWorkspace = UserWorkspace::where('user_id', $user->id)
            ->where('workspace_id', $workspace->id)
            ->first();
        return $userWorkspace && $userWorkspace->role === 'admin';
    }

    public function ownsWorkspace(User $user, Workspace $workspace): bool
    {
        return $user->ownsWorkspace($workspace);
    }

}
