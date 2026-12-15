<?php

namespace App\Policies;

use App\Models\Forms\Form;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\HandlesAuthorization;

class FormPolicy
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
            return $token->can('forms-read');
        }

        return true;
    }

    /**
     * Determine whether the user can view the model.
     *
     * @return bool
     */
    public function view(User $user, Form $form): bool
    {
        return $this->viewAny($user) && $user->ownsForm($form);
    }

    /**
     * Determine whether the user can create models.
     *
     * @return bool
     */
    public function create(User $user, Workspace $workspace): bool
    {
        $userIsNotReadonly = !$workspace->isReadonlyUser($user);
        // If using Sanctum token, ensure the token has write ability
        if ($token = $user->currentAccessToken()) {
            return $token->can('forms-write') && $userIsNotReadonly;
        }

        return $userIsNotReadonly;
    }

    /**
     * Determine whether the user can access the form as a writable workspace member.
     */
    private function canAccessWritableForm(User $user, Form $form): bool
    {
        return $user->ownsForm($form) && !$form->workspace->isReadonlyUser($user);
    }

    /**
     * Determine whether the user can perform write operations on the model.
     */
    private function canPerformWriteOperation(User $user, Form $form): bool
    {
        // If using Sanctum token, ensure the token has write ability
        if ($token = $user->currentAccessToken()) {
            return $token->can('forms-write') && $this->canAccessWritableForm($user, $form);
        }

        return $this->canAccessWritableForm($user, $form);
    }

    /**
     * Determine whether the user can update the model.
     *
     * @return bool
     */
    public function update(User $user, Form $form): bool
    {
        return $this->canPerformWriteOperation($user, $form);
    }

    /**
     * Determine whether the user can delete the model.
     *
     * @return bool
     */
    public function delete(User $user, Form $form): bool
    {
        return $this->canPerformWriteOperation($user, $form);
    }

    /**
     * Determine whether the user can restore the model.
     *
     * @return bool
     */
    public function restore(User $user, Form $form): bool
    {
        return $this->canPerformWriteOperation($user, $form);
    }

    /**
     * Determine whether the user can manage integrations on the model.
     * For Sanctum tokens, requires the manage-integrations ability.
     * For other auth methods, allows if user has write permission.
     *
     * @return bool
     */
    public function manageIntegrations(User $user, Form $form): bool
    {
        if (!$this->canAccessWritableForm($user, $form)) {
            return false;
        }

        // If using Sanctum token, ensure it has manage-integrations ability
        if ($token = $user->currentAccessToken()) {
            return $token->can('manage-integrations');
        }

        // For non-Sanctum auth (JWT/session), allow if they can write
        return true;
    }

    /**
     * Determine whether the user can permanently delete the model.
     *
     * @return bool
     */
    public function forceDelete(User $user, Form $form): bool
    {
        return $this->canPerformWriteOperation($user, $form);
    }

    /**
     * Determine whether a user can answer/submit to the form.
     * This method checks if the form is open for public submissions.
     *
     * @return bool
     */
    public function answer(?User $user, Form $form): bool
    {
        return !$form->is_closed
            && !$form->max_number_of_submissions_reached
            && $form->visibility === 'public';
    }
}
