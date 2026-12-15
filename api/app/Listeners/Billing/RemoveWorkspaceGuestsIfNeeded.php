<?php

namespace App\Listeners\Billing;

use App\Events\Billing\SubscriptionUpdated;
use App\Jobs\Billing\RemoveWorkspaceGuests;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;

class RemoveWorkspaceGuestsIfNeeded implements ShouldQueue
{
    /**
     * Create the event listener.
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     */
    public function handle(SubscriptionUpdated $event): void
    {
        $subscription = $event->subscription;
        if ($subscription->valid()) {
            return;
        }

        // The customer may have been deleted while the listener was queued.
        $user = $subscription->user;
        if ($user instanceof User) {
            RemoveWorkspaceGuests::dispatch($user);
        }
    }
}
