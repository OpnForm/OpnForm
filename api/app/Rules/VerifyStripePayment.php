<?php

namespace App\Rules;

use App\Models\Forms\Form;
use App\Service\Forms\FormPaymentService;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;

final class VerifyStripePayment
{
    public const string RETRY_TOKEN_FIELD = 'stripe_payment_retry_token';

    private ?array $verifiedPayment = null;

    public function __construct(private readonly Form $form, private readonly FormPaymentService $payments)
    {
    }

    public function __invoke(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $data = $validator->validated();
        $retryToken = Arr::pull($data, self::RETRY_TOKEN_FIELD);
        $this->verifiedPayment = $this->payments->verify($this->form, $data, $retryToken);
    }

    /**
     * @return array{field: string, account: string, intent: string, may_claim: bool}|null
     */
    public function verifiedPayment(): ?array
    {
        return $this->verifiedPayment;
    }
}
