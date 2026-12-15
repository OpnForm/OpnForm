<?php

use App\Events\Billing\SubscriptionUpdated;
use App\Jobs\Billing\RemoveWorkspaceGuests;
use App\Listeners\Billing\RemoveWorkspaceGuestsIfNeeded;
use App\Models\Billing\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

it('only queues guest removal for an invalid subscription with an existing user', function (): void {
    Queue::fake();
    $subscription = new Subscription(['stripe_status' => 'unpaid']);
    $subscription->setRelation('user', null);
    $listener = new RemoveWorkspaceGuestsIfNeeded();
    $listener->handle(new SubscriptionUpdated($subscription));
    Queue::assertNothingPushed();

    $user = User::factory()->make();
    $subscription->setRelation('user', $user);
    $subscription->stripe_status = 'active';
    $listener->handle(new SubscriptionUpdated($subscription));
    Queue::assertNothingPushed();

    $subscription->stripe_status = 'unpaid';
    $listener->handle(new SubscriptionUpdated($subscription));
    Queue::assertPushed(RemoveWorkspaceGuests::class, fn ($job): bool => $job->user === $user);
});
