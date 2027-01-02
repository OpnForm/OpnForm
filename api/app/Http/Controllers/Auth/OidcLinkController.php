<?php

namespace App\Http\Controllers\Auth;

use App\Enterprise\Oidc\Models\IdentityConnection;
use App\Enterprise\Oidc\Models\UserIdentity;
use App\Enterprise\Oidc\OidcLinkService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\OidcAccountLinked;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OidcLinkController extends Controller
{
    public function link(Request $request, OidcLinkService $linkService): JsonResponse
    {
        $validated = $request->validate([
            'link_token' => ['required', 'string'],
        ]);

        return DB::transaction(fn (): JsonResponse => $this->completeLink($request->user(), $validated['link_token'], $linkService));
    }

    private function completeLink(User $user, string $token, OidcLinkService $linkService): JsonResponse
    {
        $payload = $linkService->getLinkToken($token);

        if (!$payload) {
            return response()->json([
                'message' => 'This link request has expired. Please try again.',
                'error' => 'oidc_link_expired',
            ], 410);
        }

        $email = strtolower($user->email);

        if ($email !== strtolower($payload['email'])) {
            return response()->json([
                'message' => 'This link request does not match your account.',
                'error' => 'oidc_link_email_mismatch',
            ], 403);
        }

        // Keep the domain verified until the new identity has been saved.
        $connection = IdentityConnection::lockForUpdate()->find($payload['connection_id']);
        if (! $connection?->domain_verified_at) {
            return response()->json([
                'error' => 'oidc_domain_verification_required',
                'message' => trans('auth.oidc_domain_verification_required'),
            ], 403);
        }

        $existingIdentity = UserIdentity::where('connection_id', $payload['connection_id'])
            ->where('subject', $payload['subject'])
            ->first();

        if ($existingIdentity && $existingIdentity->user_id !== $user->id) {
            return response()->json([
                'message' => 'This SSO identity is already linked to another user.',
                'error' => 'oidc_link_already_linked',
            ], 409);
        }

        $payload = $linkService->consumeLinkToken($token);

        if (!$payload) {
            return response()->json([
                'message' => 'This link request has expired. Please try again.',
                'error' => 'oidc_link_expired',
            ], 410);
        }

        $identity = UserIdentity::updateOrCreate(
            [
                'connection_id' => $payload['connection_id'],
                'subject' => $payload['subject'],
            ],
            [
                'user_id' => $user->id,
                'email' => $email,
                'claims' => $payload['claims'] ?? [],
            ]
        );

        if ($identity->wasRecentlyCreated) {
            $notification = new OidcAccountLinked($connection->domain);
            DB::afterCommit(function () use ($user, $notification): void {
                try {
                    $user->notify($notification);
                } catch (\Throwable $error) {
                    // A synchronous mail or queue failure cannot undo the completed link.
                    report($error);
                }
            });
        }

        return response()->json([
            'linked' => true,
        ]);
    }
}
