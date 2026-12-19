<?php

namespace App\Service\Admin;

use App\Http\Requests\UserBlockRequest;
use App\Jobs\Template\GenerateTemplateJob;
use App\Models\Forms\Form;
use App\Models\User;
use App\Service\UserActionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Laravel\Cashier\Cashier;
use Illuminate\Http\JsonResponse;

class AdminOperations
{
    use AdminResponses;
    public const string ADMIN_LOG_PREFIX = '[admin_action] ';


    public function createTemplate(Request $request): JsonResponse
    {
        $request->validate([
            'template_prompt' => 'required|string|max:4000'
        ]);

        $receiptId = $request->attributes->get('admin_api_action_id');
        $job = new GenerateTemplateJob($request->template_prompt, $receiptId);
        if ($receiptId) {
            abort_if(in_array(config('queue.connections.'.config('queue.default').'.driver'), ['sync', 'null'], true), 503, 'A background queue is required for templates.');
            dispatch($job);
            return response()->json(['accepted' => true], 202);
        }
        $job->handle();

        return $this->success([
            'template_slug' => $job->generatedTemplate->slug ?? null
        ]);
    }

    public function fetchUser($identifier): JsonResponse
    {
        $user = null;
        if (is_numeric($identifier)) {
            $user = User::find($identifier);
        } elseif (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $user = User::whereEmail($identifier)->first();
        } else {
            // Find by form slug
            $form = Form::whereSlug($identifier)->first();
            if ($form) {
                $user = $form->creator;
            }
        }

        if (!$user) {
            return $this->error([
                'message' => 'User not found.'
            ]);
        }
        if ($user->admin) {
            return $this->error([
                'message' => 'You cannot fetch an admin.'
            ]);
        }

        // Get two-factor authentication status
        $user->setAttribute('two_factor_enabled', $user->hasTwoFactorEnabled());

        $workspaces = $user->workspaces()
            ->withCount('forms')
            ->get()
            ->map(function ($workspace): array {
                $plan = $workspace->is_trialing ? 'trialing' : $workspace->plan_tier;
                return [
                    'id' => $workspace->id,
                    'name' => $workspace->name,
                    'plan' => $plan,
                    'forms_count' => $workspace->forms_count
                ];
            });
        return $this->success([
            'user' => request()->is('external/admin/*') ? $user->only(['id', 'email', 'name', 'blocked_at', 'two_factor_enabled']) : $user->makeVisible('meta'),
            'workspaces' => $workspaces
        ]);
    }

    public function blockUser(UserBlockRequest $request, UserActionService $userActionService): JsonResponse
    {
        $user = User::findOrFail($request->input('user_id'));

        if ($user->admin) {
            return $this->error([
                'message' => 'You cannot block an admin.'
            ]);
        }

        $user = $userActionService->block(
            $user,
            $request->input('reason'),
            request()->user()->id
        );

        return $this->success([
            "message" => "User has been blocked.",
            "user" => $user->makeVisible('meta'),
        ]);
    }

    public function unblockUser(UserBlockRequest $request, UserActionService $userActionService): JsonResponse
    {
        $user = User::findOrFail($request->input('user_id'));

        $user = $userActionService->unblock(
            $user,
            $request->input('reason'),
            request()->user()->id
        );

        return $this->success([
            "message" => "User has been unblocked.",
            "user" => $user->makeVisible('meta'),
        ]);
    }

    public function applyDiscount(Request $request): JsonResponse
    {
        $request->validate([
            'user_id' => 'required|integer|exists:users,id'
        ]);
        $user = User::findOrFail($request->input("user_id"));

        $activeSubscriptions = $user->subscriptions()->where(function ($q): void {
            $q->where('stripe_status', 'trialing')
                ->orWhere('stripe_status', 'active');
        })->get();

        if ($activeSubscriptions->count() != 1) {
            return $this->error([
                "message" => "The user has more than one active subscriptions or doesn't have one."
            ]);
        }

        $couponId = config('pricing.discount_coupon_id');
        if (is_null($couponId)) {
            return $this->error([
                "message" => "Coupon id not defined."
            ]);
        }

        $subscription = $activeSubscriptions->first();
        $updated = Cashier::stripe()->subscriptions->update($subscription->stripe_id, [
            'discounts' => [['coupon' => $couponId]],
            'expand' => ['discounts'],
        ]);
        if ($request->attributes->has('admin_api_action_id')) {
            abort_unless(collect($updated->discounts)->contains(fn ($discount): bool => ($discount->coupon->id ?? null) === $couponId), 409, 'Discount not confirmed.');
        }

        self::log('Applying NGO/Student discount to sub', [
            'user_id' => $user->id,
            'subcription_id' => $subscription->id,
            'coupon_id' => $couponId,
            'subscription_stripe_id' => $subscription->stripe_id,
        ]);

        return $this->success([
            "message" => "40% Discount applied for the next 12 months."
        ]);
    }

    public function extendTrial(Request $request): JsonResponse
    {
        $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'number_of_day' => 'required_without:trial_ends_at|integer|min:1|max:14',
            'trial_ends_at' => 'sometimes|date|after:now|before_or_equal:'.now()->addDays(14)->toIso8601String()
        ]);
        $user = User::findOrFail($request->input("user_id"));

        $subscription = $user->subscriptions()
            ->where('stripe_status', 'trialing')
            ->orderBy('id')->firstOrFail();

        $trialEndDate = $request->filled('trial_ends_at')
            ? \Carbon\Carbon::parse($request->input('trial_ends_at'))
            : now()->addDays($request->input('number_of_day'));
        $subscription->extendTrial($trialEndDate);
        if ($request->attributes->has('admin_api_action_id')) {
            abort_unless($subscription->asStripeSubscription()->trial_end === $trialEndDate->timestamp, 409, 'Trial end not confirmed.');
        }

        self::log('Trial extended', [
            'user_id' => $user->id,
            'subcription_id' => $subscription->id,
            'nb_days' => $request->input('number_of_day'),
            'subscription_stripe_id' => $subscription->stripe_id,
        ]);

        return $this->success([
            "message" => "Subscription trial extend until the " . $trialEndDate->format('d/m/Y')
        ]);
    }

    public function cancelSubscription(Request $request): JsonResponse
    {
        $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'subscription_id' => 'required',
            'cancellation_reason' => 'required'
        ]);
        $user = User::findOrFail($request->input("user_id"));
        $subscription = $user->subscriptions()->find($request->input("subscription_id"));

        if (! $subscription) {
            return $this->error([
                "message" => "Subscription not found."
            ], 404);
        }

        if (!in_array($subscription->stripe_status, ['active', 'trialing'])) {
            return $this->error([
                "message" => "The subscription is not active or trialing."
            ]);
        }

        // Cancel the subscription
        $subscription->cancel();
        if ($request->attributes->has('admin_api_action_id')) {
            $remote = $subscription->asStripeSubscription();
            abort_unless($remote->cancel_at_period_end || $remote->status === 'canceled', 409, 'Cancellation not confirmed.');
        }

        self::log('Cancel Subscription', [
            'user_id' => $user->id,
            'cancel_reason' => $request->input('cancellation_reason'),
            'subcription_id' => $subscription->id,
            'subscription_stripe_id' => $subscription->stripe_id
        ]);

        return $this->success([
            "message" => "The subscription cancellation has been successfully completed."
        ]);
    }

    public function sendPasswordResetEmail(Request $request): JsonResponse
    {
        $user = User::findOrFail($request->user_id);

        $status = Password::sendResetLink(['email' => $user->email]);

        if ($status !== Password::RESET_LINK_SENT) {
            return $this->error([
                'message' => "Password reset email failed to send"
            ]);
        }

        self::log('Sent password reset email', [
            'user_id' => $user->id,
        ]);

        return $this->success([
            'message' => "Password reset email has been sent to the user's email address"
        ]);
    }

    public function refundPayment(Request $request): JsonResponse
    {
        $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'invoice_id' => 'required',
            'refund_reason' => 'required|string'
        ]);

        $user = User::findOrFail($request->input('user_id'));
        $latestInvoice = $user->invoices()->first()?->asStripeInvoice();

        if (!$latestInvoice) {
            return $this->error(['message' => 'No invoices found for this user.'], 404);
        }

        if ($latestInvoice->id !== $request->input('invoice_id')) {
            return $this->error(['message' => 'You can only refund the last invoice.'], 422);
        }

        // Get the Stripe invoice to find the payment
        $payment = app(AdminStripe::class)->refundablePayment($user, $latestInvoice);

        abort_unless($payment['amount_paid'] > $payment['amount_refunded'], 422, 'The charge has already been refunded.');
        if ($request->attributes->has('admin_api_action_id')) {
            abort_unless($request->integer('expected_amount') === $payment['amount_paid'] - $payment['amount_refunded']
                && $request->input('expected_currency') === $payment['currency'], 409, 'Approved refund amount or currency changed.');
        }
        try {
            $refund = Cashier::stripe()->refunds->create([
                'charge' => $payment['charge_id'],
                'amount' => $payment['amount_paid'] - $payment['amount_refunded'],
                'reason' => 'requested_by_customer',
                'metadata' => [
                    'refund_reason' => $request->input('refund_reason'),
                    'moderator_id' => (string) request()->user()->id,
                    'user_id' => (string) $user->id
                ]
            ], $request->attributes->get('admin_api_action_id')
                ? ['idempotency_key' => 'admin-api:'.$request->attributes->get('admin_api_action_id')]
                : []);

            if ($request->attributes->has('admin_api_action_id')) {
                \App\Models\AdminApiAction::whereKey($request->attributes->get('admin_api_action_id'))->update(['result' => ['refund_id' => $refund->id, 'charge_id' => $payment['charge_id']]]);
                abort_unless($refund->status === 'succeeded' && $refund->amount === $request->integer('expected_amount') && $refund->currency === $request->input('expected_currency'), 409, 'Refund is not confirmed; reconcile before retrying.');
            }
            self::log('Refund Payment', [
                'user_id' => $user->id,
                'invoice_id' => $latestInvoice->id,
                'stripe_refund_id' => $refund->id,
                'refund_reason' => $request->input('refund_reason'),
            ]);
        } catch (\Exception $e) {
            self::log('Refund Error', [
                'user_id' => $user->id,
                'error_type' => $e::class,
            ]);
            return $this->error(['message' => 'An error occurred while processing the refund.'], 500);
        }

        return $this->success([
            'message' => "The payment has been successfully refunded.",
            'refund_id' => $refund->id,
            'charge_id' => $payment['charge_id']
        ]);
    }

    public function disableTwoFactorAuthentication(Request $request): JsonResponse
    {
        $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'reason' => 'required'
        ]);

        $user = User::findOrFail($request->input('user_id'));

        if ($user->admin) {
            return $this->error([
                'message' => 'You cannot disable 2FA for an admin.'
            ]);
        }

        if (!$user->hasTwoFactorEnabled()) {
            return $this->error([
                'message' => "Two-factor authentication is not enabled."
            ]);
        }

        // Disable 2FA
        $user->disableTwoFactorAuth();

        self::log('Disable Two-Factor Authentication ', [
            'user_id' => $user->id,
            'user_email' => $user->email,
            'reason' => $request->input('reason')
        ]);

        $user->setAttribute('two_factor_enabled', false);

        return $this->success([
            'message' => "Two-factor authentication has been disabled successfully.",
            'user' => $user->makeVisible('meta')
        ]);
    }

    public function clearUserCache(Request $request): JsonResponse
    {
        $request->validate([
            'user_id' => 'required|integer|exists:users,id'
        ]);

        $user = User::findOrFail($request->input('user_id'));
        $user->flushCache();

        self::log('Clear user cache', [
            'user_id' => $user->id,
        ]);

        return $this->success([
            'message' => 'User cache cleared.',
        ]);
    }

    public static function log($message, $data = []): void
    {
        $moderator = request()->user();

        // Always include moderator information
        $baseData = [
            'moderator' => $moderator->email . ' (' . $moderator->id . ')',
        ];

        // Add action button for admin panel if user_id or target_id is present
        if (isset($data['user_id'])) {
            $baseData['actions'] = [
                'Open Admin' => front_url('/settings/admin?user_id=' . $data['user_id'])
            ];
        } elseif (isset($data['target_id'])) {
            $baseData['actions'] = [
                'Open Admin' => front_url('/settings/admin?user_id=' . $data['target_id'])
            ];
        }

        // Merge with provided data (provided data takes precedence)
        $logData = array_merge($baseData, $data);

        Log::warning(self::ADMIN_LOG_PREFIX . $message, $data);
        Log::channel('slack_admin')->warning($message, $logData);
    }
}
