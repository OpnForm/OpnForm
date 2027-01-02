<?php

declare(strict_types=1);

namespace App\Service\Billing\Data;

readonly class BillingState
{
    public function __construct(
        public ?int $workspaceId,
        public string $tier,
        public bool $isPaid,
        public ?string $interval = null,
        public ?string $stripeSubscriptionId = null,
        public ?string $stripePriceId = null,
        public ?string $subscriptionType = null,
        public bool $isGrandfathered = false,
        public bool $hasLicense = false,
        public bool $hasOverrides = false,
    ) {
    }
}
