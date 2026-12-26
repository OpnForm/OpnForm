<?php

namespace App\Service;

use App\Exceptions\WorkspaceInviteException;
use App\Models\User;
use App\Models\UserInvite;
use App\Models\Workspace;
use App\Service\License\SelfHostedSeatLimitService;
use Illuminate\Support\Facades\DB;

class WorkspaceInviteService
{
    /**
     * Get workspace and role based on provided data
     *
     * @param array<string, mixed> $data Must contain 'email' and optionally 'invite_token'
     * @return array [Workspace $workspace, string $role]
     * @throws WorkspaceInviteException
     */
    public function getWorkspaceAndRole(array $data): array
    {
        if (!array_key_exists('invite_token', $data) || empty($data['invite_token'])) {
            return [
                Workspace::create([
                    'name' => 'My Workspace',
                    'icon' => '🧪',
                ]),
                User::ROLE_ADMIN
            ];
        }

        $userInvite = UserInvite::where('email', $data['email'])
            ->where('token', $data['invite_token'])
            ->first();

        if (!$userInvite) {
            throw new WorkspaceInviteException(WorkspaceInviteException::INVALID);
        }

        // Use transaction for consistency, atomic update handles race conditions
        return DB::transaction(function () use ($userInvite): array {
            // Re-check expiration inside transaction (status check handled by atomic update)
            if ($userInvite->hasExpired()) {
                throw new WorkspaceInviteException(WorkspaceInviteException::EXPIRED);
            }

            app(SelfHostedSeatLimitService::class)->assertCanAcceptInvite($userInvite);

            // markAsAccepted() uses atomic conditional update to prevent races
            $userInvite->markAsAccepted();

            return [
                $userInvite->workspace,
                $userInvite->role,
            ];
        });
    }
}
