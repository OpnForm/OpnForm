<?php

namespace App\Service\Forms;

use App\Integrations\OAuth\OAuthProviderService;
use App\Models\Forms\Form;
use App\Models\Forms\FormSubmission;
use App\Models\OAuthProvider;
use App\Open\MentionParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;
use Stripe\PaymentIntent;
use Stripe\Stripe;

class FormPaymentService
{
    private const array ZERO_DECIMAL_CURRENCIES = ['JPY', 'KRW', 'VND'];

    public function paymentBlock(Form $form): ?array
    {
        return collect($form->properties)->firstWhere('type', 'payment');
    }

    /**
     * @param array<string, mixed> $block
     */
    public function findProvider(array $block): ?OAuthProvider
    {
        return OAuthProvider::find($block['stripe_account_id'] ?? null);
    }

    public function allowsProvider(Form $form, OAuthProvider $provider): bool
    {
        return $provider->provider === OAuthProviderService::Stripe
            && (bool) $provider->provider_user_id
            && (bool) $form->workspace?->hasProvider($provider->id);
    }

    /**
     * @param array<string, mixed> $block
     */
    public function amountInMinorUnits(array $block, array $submissionData): ?int
    {
        $fields = collect($submissionData)
            ->map(fn ($value, $key): array => ['id' => $key, 'value' => $value])
            ->values()
            ->all();
        $amount = (new MentionParser($block['amount'] ?? '', $fields))->parseAsText();

        if (!preg_match('/-?\d+(?:\.\d+)?/', str_replace(',', '', $amount), $matches)) {
            return null;
        }

        $factor = in_array(strtoupper($block['currency']), self::ZERO_DECIMAL_CURRENCIES, true) ? 1 : 100;
        $amount = round((float) $matches[0] * $factor);

        return $amount > 0 && $amount < PHP_INT_MAX ? (int) $amount : null;
    }

    public function retryToken(Form $form, string $account, string $intentId): string
    {
        return hash_hmac('sha256', "form-payment-retry:{$form->id}:{$account}:{$intentId}", config('app.key'));
    }

    /**
     * @return array{field: string, account: string, intent: string, may_claim: bool}|null
     */
    public function verify(Form $form, array $data, ?string $retryToken = null): ?array
    {
        $block = $this->paymentBlock($form);
        $field = $block['id'] ?? null;
        $intentId = $field === null ? null : ($data[$field] ?? null);

        // AnswerFormRequest enforces presence when the block is visible and required.
        if ($intentId === null || $intentId === '') {
            return null;
        }

        $invalid = ValidationException::withMessages([$field => 'The payment could not be verified. If you have already been charged, contact the form owner before paying again.']);
        $provider = $this->findProvider($block);
        $account = $provider?->provider_user_id;
        $currency = $block['currency'] ?? null;
        if (
            config('app.self_hosted') || !$provider || !is_string($currency)
            || !$this->allowsProvider($form, $provider)
        ) {
            throw $invalid;
        }

        $expectedAmount = $this->amountInMinorUnits($block, $data);

        try {
            Stripe::setApiKey(config('cashier.secret'));
            $intent = PaymentIntent::retrieve($intentId, ['stripe_account' => $account]);
            if (!$this->belongsToForm($intent, $form)) {
                throw $invalid;
            }
        } catch (InvalidRequestException $e) {
            if ($e->getStripeCode() === 'resource_missing') {
                throw $invalid;
            }
            report($e);
            abort(503, 'Payment verification is unavailable. Try submitting again without paying again.');
        } catch (ApiErrorException $e) {
            report($e);
            abort(503, 'Payment verification is unavailable. Try submitting again without paying again.');
        }

        if ($intent->status === 'processing') {
            throw ValidationException::withMessages([$field => 'Your payment is still processing. Try submitting again shortly.']);
        }

        if ($intent->amount_received === 0 && in_array($intent->status, ['requires_payment_method', 'requires_action', 'canceled'], true)) {
            $resume = $intent->status !== 'canceled';
            if ($resume && !$this->hasRetryToken($form, $account, $intentId, $retryToken)) {
                throw ValidationException::withMessages([
                    $field => 'The payment did not go through. Contact the form owner if you need help retrying.',
                ]);
            }

            $message = $intent->status === 'requires_action'
                ? 'Your payment still needs authentication. Return to the payment page to continue.'
                : 'This payment did not go through. You can try again on the payment page.';
            $failure = ValidationException::withMessages([$field => $message]);
            $failure->response = response()->json([
                'message' => $message,
                'errors' => $failure->errors(),
                'payment_retry' => ['field' => $field, 'intent' => $intentId, 'resume' => $resume],
            ], 422);

            throw $failure;
        }

        if ($intent->status !== 'succeeded') {
            throw $invalid;
        }

        if ($expectedAmount === null || $intent->amount_received !== $expectedAmount || $intent->currency !== strtolower($currency)) {
            throw ValidationException::withMessages([
                $field => 'Your payment succeeded, but it does not match the current price. Restore the options you paid for or contact the form owner before paying again.',
            ]);
        }

        return [
            'field' => $field,
            'account' => $account,
            'intent' => $intentId,
            'may_claim' => ($intent->metadata->opnform_checkout_token ?? null) !== 'required'
                || $this->hasRetryToken($form, $account, $intentId, $retryToken),
        ];
    }

    public function resumeIntent(Form $form, string $account, array $retry, ?int $amount, string $currency): PaymentIntent
    {
        $intent = $this->retrieveCheckout($form, $account, $retry);

        if (in_array($intent->status, ['succeeded', 'processing'], true)) {
            return $intent;
        }

        if ($intent->amount_received !== 0 || !in_array($intent->status, ['requires_payment_method', 'requires_action', 'canceled'], true)) {
            throw ValidationException::withMessages([
                'retry' => 'The payment could not be resumed. Contact the form owner if you need help retrying.',
            ]);
        }

        if ($intent->status !== 'canceled') {
            if ($amount === null) {
                throw ValidationException::withMessages([
                    'retry' => 'Check the options that determine the price before trying to pay again.',
                ]);
            }
            if ($intent->amount !== $amount || $intent->currency !== $currency) {
                // Retire the old quote on the card page before allowing a differently priced charge.
                return $intent->cancel([], ['stripe_account' => $account]);
            }
        }

        return $intent;
    }

    public function abandonCheckout(Form $form, string $account, array $retry): bool
    {
        $intent = $this->retrieveCheckout($form, $account, $retry);
        if ($intent->status === 'succeeded') {
            return $this->paymentClaims($account, $intent->id)->exists();
        }

        if ($intent->status === 'requires_payment_method' && $intent->amount_received === 0) {
            $intent = $intent->cancel([], ['stripe_account' => $account]);
        }

        return $intent->status === 'canceled' && $intent->amount_received === 0;
    }

    /**
     * @param array<string, mixed> $retry
     */
    private function retrieveCheckout(Form $form, string $account, array $retry): PaymentIntent
    {
        $invalid = ValidationException::withMessages([
            'retry' => 'The payment could not be resumed. Contact the form owner if you need help retrying.',
        ]);

        if (!$this->hasRetryToken($form, $account, $retry['intent'], $retry['token'])) {
            throw $invalid;
        }

        $intent = PaymentIntent::retrieve($retry['intent'], ['stripe_account' => $account]);
        if (!$this->belongsToForm($intent, $form)) {
            throw $invalid;
        }

        return $intent;
    }

    private function belongsToForm(PaymentIntent $intent, Form $form): bool
    {
        return (string) ($intent->metadata->form_id ?? '') === (string) $form->id
            && (string) ($intent->metadata->workspace_id ?? '') === (string) $form->workspace_id;
    }

    private function hasRetryToken(Form $form, string $account, string $intentId, ?string $token): bool
    {
        return $token !== null && hash_equals($this->retryToken($form, $account, $intentId), $token);
    }

    private function paymentClaims(string $account, string $intentId): \Illuminate\Database\Query\Builder
    {
        return DB::table('form_payment_claims')->where([
            'stripe_account_id' => $account,
            'payment_intent_id' => $intentId,
        ]);
    }

    public function receipt(Form $form, string $intentId, string $token): ?array
    {
        $claims = DB::table('form_payment_claims')->where('payment_intent_id', $intentId)
            ->get(['stripe_account_id', 'submission_public_id']);
        foreach ($claims as $claim) {
            if (!$this->hasRetryToken($form, $claim->stripe_account_id, $intentId, $token)) {
                continue;
            }

            $submission = $form->submissions()->where('public_id', $claim->submission_public_id)->first();
            $receiptKey = $this->receiptKey($claim->stripe_account_id, $intentId);
            return ['recovered' => true] + ($submission?->meta['payment_receipts'][$receiptKey] ?? [
                'completion_time' => null,
                'redirect' => false,
            ]);
        }

        return null;
    }

    public function receiptKey(string $account, string $intentId): string
    {
        return $account . ':' . $intentId;
    }

    /**
     * Claim the payment inside the transaction that finalizes the submission.
     * Keep the claim if the submission is later deleted.
     *
     * @param array{field: string, account: string, intent: string, may_claim: bool} $payment
     */
    public function claim(Form $form, FormSubmission $submission, array $payment, bool $isExplicitEdit): bool
    {
        $key = ['stripe_account_id' => $payment['account'], 'payment_intent_id' => $payment['intent']];
        $alreadyUsed = 'A response was already received for this payment.';

        if ($isExplicitEdit && DB::table('form_payment_claims')->where($key)->value('submission_public_id') === $submission->public_id) {
            return false;
        }

        if (!$payment['may_claim']) {
            throw ValidationException::withMessages([
                $payment['field'] => 'This payment belongs to a different checkout. Return to the original form session or contact the form owner.',
            ]);
        }

        if (!DB::table('form_payment_claims')->insertOrIgnore($key + ['submission_public_id' => $submission->public_id])) {
            throw ValidationException::withMessages([$payment['field'] => $alreadyUsed]);
        }

        // Completed submissions from before the payment check only recorded the ID in the answer.
        $paymentFields = collect($form->removed_properties)
            ->where('type', 'payment')
            ->pluck('id')
            ->prepend($payment['field'])
            ->filter()
            ->unique();
        $legacy = $form->submissions()
            ->where('status', FormSubmission::STATUS_COMPLETED)
            ->where(function ($query) use ($paymentFields, $payment): void {
                foreach ($paymentFields as $field) {
                    $query->orWhere('data->' . $field, $payment['intent']);
                }
            });
        if ($isExplicitEdit) {
            $legacy->whereKeyNot($submission->id);
        }
        if ($legacy->exists()) {
            throw ValidationException::withMessages([$payment['field'] => $alreadyUsed]);
        }

        return true;
    }
}
