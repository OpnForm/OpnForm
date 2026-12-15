<?php

namespace App\Http\Controllers\Webhook;

use App\Models\LicenseKey;
use App\Models\User;
use App\Notifications\Subscription\FailedPaymentNotification;
use App\Service\BillingHelper;
use App\Service\License\LicenseKeyService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Http\Controllers\WebhookController;
use Stripe\Subscription as StripeSubscription;
use Symfony\Component\HttpFoundation\Response;

class StripeController extends WebhookController
{
    public function handleCustomerSubscriptionCreated(array $payload): Response
    {
        return parent::handleCustomerSubscriptionCreated($payload);
    }

    /**
     * Handle checkout.session.completed for self-hosted license purchases.
     */
    protected function handleCheckoutSessionCompleted(array $payload): Response
    {
        $session = $payload['data']['object'];
        $metadata = $session['metadata'] ?? [];

        if (($metadata['type'] ?? '') !== 'self_hosted_license') {
            return $this->successMethod();
        }

        $service = app(LicenseKeyService::class);

        try {
            $expiresAt = null;
            if (empty($session['subscription']) || empty($session['customer'])) {
                throw new \RuntimeException('Self-hosted checkout session is missing customer or subscription.');
            }

            \Stripe\Stripe::setApiKey(config('cashier.secret'));
            $subscription = \Stripe\Subscription::retrieve($session['subscription']);
            $periodEnd = $subscription->current_period_end ?? null;
            if ($periodEnd !== null) {
                $expiresAt = Carbon::createFromTimestamp($periodEnd);
            }

            $licenseKey = $service->generateKeyForSession(
                stripeSessionId: $session['id'],
                stripeCustomerId: $session['customer'],
                stripeSubscriptionId: $session['subscription'],
                expiresAt: $expiresAt,
            );

            $language = $metadata['locale'] ?? null;
            $service->sendLicenseKeyEmail($licenseKey, $session['id'], is_string($language) ? $language : 'en');

            Log::info('Self-hosted license key generated and emailed', [
                'session_id' => $session['id'],
                'license_key_id' => $licenseKey->id,
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to process self-hosted license checkout', [
                'session_id' => $session['id'],
                'error' => $e->getMessage(),
            ]);

            return response('Failed to process self-hosted license checkout.', 500);
        }

        return $this->successMethod();
    }

    /**
     * Override to add a sleep, and to detect plan upgrades.
     * Also handles self-hosted license subscription updates.
     *
     * @return Response|null
     */
    protected function handleCustomerSubscriptionUpdated(array $payload): ?Response
    {
        sleep(1);

        $this->updateSelfHostedLicenseFromSubscription($payload);

        $user = $this->getUserByStripeId($payload['data']['object']['customer']);
        if ($user instanceof User) {
            $data = $payload['data']['object'];

            // We keep one local row per Stripe subscription id. If duplicates exist for the same
            // logical plan, application checks always resolve entitlement from the newest active/trialing row.
            $subscription = $user->subscriptions()->firstOrNew(['stripe_id' => $data['id']]);

            if (
                isset($data['status']) &&
                $data['status'] === StripeSubscription::STATUS_INCOMPLETE_EXPIRED
            ) {
                $subscription->items()->delete();
                $subscription->delete();

                return null;
            }

            $mainItem = $this->getMainSubscriptionLineItem($data['items']['data']);
            $isSinglePrice = count($data['items']['data']) === 1;

            // Price...
            $subscription->stripe_price = $mainItem['price']['id'] ?? ($isSinglePrice ? $data['items']['data'][0]['price']['id'] ?? null : null);

            // Type - previously (Name)
            $subscription->type = $this->getSubscriptionName($mainItem['price']['product'] ?? null)
                ?? $subscription->type
                ?? $data['metadata']['type']
                ?? $data['metadata']['name']
                ?? $this->newSubscriptionType($payload);

            // Quantity...
            $subscription->quantity = $isSinglePrice && isset($mainItem['quantity']) ? $mainItem['quantity'] : null;

            // Trial ending date...
            if (isset($data['trial_end'])) {
                $trialEnd = Carbon::createFromTimestamp($data['trial_end']);

                if (! $subscription->trial_ends_at || $subscription->trial_ends_at->ne($trialEnd)) {
                    $subscription->trial_ends_at = $trialEnd;
                }
            }

            // Cancellation date...
            if (isset($data['cancel_at_period_end'])) {
                if ($data['cancel_at_period_end']) {
                    $subscription->ends_at = $subscription->onTrial()
                        ? $subscription->trial_ends_at
                        : Carbon::createFromTimestamp($data['current_period_end']);
                } elseif (isset($data['cancel_at'])) {
                    $subscription->ends_at = Carbon::createFromTimestamp($data['cancel_at']);
                } else {
                    $subscription->ends_at = null;
                }
            }

            // Status...
            if (isset($data['status'])) {
                $subscription->stripe_status = $data['status'];
            }

            $subscription->save();

            // Update subscription items...
            if (isset($data['items'])) {
                $prices = [];

                foreach ($data['items']['data'] as $item) {
                    $prices[] = $item['price']['id'];

                    $subscription->items()->updateOrCreate([
                        'stripe_id' => $item['id'],
                    ], [
                        'stripe_product' => $item['price']['product'],
                        'stripe_price' => $item['price']['id'],
                        'quantity' => $item['quantity'] ?? null,
                    ]);
                }

                // Delete items that aren't attached to the subscription anymore...
                $subscription->items()->whereNotIn('stripe_price', $prices)->delete();
            }
        }

        return $this->successMethod();
    }

    protected function handleChargeFailed(array $payload): Response
    {
        $user = $this->getUserByStripeId($payload['data']['object']['customer']);
        if ($user instanceof User) {
            $user->notify(new FailedPaymentNotification());
        }

        return $this->successMethod();
    }

    private function getMainSubscriptionLineItem(array $items): array
    {
        return collect($items)->first(function ($item): bool {
            return $this->getSubscriptionName($item['price']['product'] ?? null) !== null;
        }) ?? ($items[0] ?? []);
    }

    protected function handleCustomerSubscriptionDeleted(array $payload): Response
    {
        $data = $payload['data']['object'];

        if (!empty($data['id'])) {
            app(LicenseKeyService::class)->handleSubscriptionDeleted($data['id']);
        }

        return parent::handleCustomerSubscriptionDeleted($payload);
    }

    private function updateSelfHostedLicenseFromSubscription(array $payload): void
    {
        $data = $payload['data']['object'];
        $subscriptionId = $data['id'] ?? null;
        if (!$subscriptionId) {
            return;
        }

        $status = match ($data['status'] ?? '') {
            'active', 'trialing' => LicenseKey::STATUS_ACTIVE,
            'canceled', 'unpaid', 'incomplete_expired' => LicenseKey::STATUS_EXPIRED,
            default => null,
        };

        if (!$status) {
            return;
        }

        $expiresAt = isset($data['current_period_end'])
            ? Carbon::createFromTimestamp($data['current_period_end'])
            : null;

        app(LicenseKeyService::class)->handleSubscriptionUpdated($subscriptionId, $status, $expiresAt);
    }

    private function getSubscriptionName(?string $stripeProductId): ?string
    {
        return BillingHelper::getSubscriptionNameByProductId($stripeProductId);
    }
}
