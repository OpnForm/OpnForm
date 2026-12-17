<?php

namespace App\Models\Billing;

use App\Events\Billing\SubscriptionCreated;
use App\Events\Billing\SubscriptionUpdated;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Laravel\Cashier\Subscription as CashierSubscription;

/**
 * @property-read User|null $user
 */
class Subscription extends CashierSubscription
{
    use HasFactory;

    protected $dispatchesEvents = [
        'created' => SubscriptionCreated::class,
        'updated' => SubscriptionUpdated::class,
    ];

    public static function booted(): void
    {
        static::saved(function (Subscription $sub): void {
            $sub->user->flushCache();
        });
        static::deleted(function (Subscription $sub): void {
            $sub->user->flushCache();
        });
    }
}
