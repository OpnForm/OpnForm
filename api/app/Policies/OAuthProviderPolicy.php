<?php

namespace App\Policies;

use App\Integrations\OAuth\OAuthProviderService;
use App\Models\Integration\FormIntegration;
use App\Models\OAuthProvider;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Auth\Access\Response;

class OAuthProviderPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     *
     * @return bool
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the model.
     *
     * @return bool
     */
    public function view(User $user, OAuthProvider $provider): bool
    {
        return $provider->user()->is($user);
    }

    /**
     * Determine whether the user can create models.
     *
     * @return bool
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update the model.
     *
     * @return bool
     */
    public function update(User $user, OAuthProvider $provider): bool
    {
        return $provider->user()->is($user);
    }

    /**
     * Determine whether the user can delete the model.
     *
     * @return bool|Response
     */
    public function delete(User $user, OAuthProvider $provider): bool|Response
    {
        $integrations = FormIntegration::where('oauth_id', $provider->id)->get();
        if ($integrations->count() > 0) {
            return $this->denyWithStatus(400, 'This connection cannot be removed because there is already an integration using it.');
        }

        if ($provider->provider->value === OAuthProviderService::Stripe->value) {
            $formsUsingStripe = $user->forms()
                ->get()
                ->filter(function ($form) use ($provider): bool {
                    return collect($form->properties)
                        ->some(fn ($prop): bool => ($prop['stripe_account_id'] ?? null) === $provider->id);
                })
                ->isNotEmpty();
            if ($formsUsingStripe) {
                return $this->denyWithStatus(400, 'This Stripe connection cannot be removed because it is being used in a form payment field.');
            }
        }

        // Check if this is the user's primary OAuth provider and they don't have a password
        if (
            isset($user->meta['signup_provider']) &&
            isset($user->meta['signup_provider_user_id']) &&
            str_starts_with($user->meta['signup_provider'], $provider->provider->value) &&
            $user->meta['signup_provider_user_id'] === $provider->provider_user_id &&
            is_null($user->password)
        ) {
            return $this->denyWithStatus(400, 'You cannot remove your primary sign-in method. Please create a password first in your account settings.');
        }

        return $provider->user()->is($user);
    }

    /**
     * Determine whether the user can restore the model.
     *
     * @return bool
     */
    public function restore(User $user, OAuthProvider $provider): bool
    {
        return $provider->user()->is($user);
    }

    /**
     * Determine whether the user can permanently delete the model.
     *
     * @return bool
     */
    public function forceDelete(User $user, OAuthProvider $provider): bool
    {
        return $provider->user()->is($user);
    }
}
