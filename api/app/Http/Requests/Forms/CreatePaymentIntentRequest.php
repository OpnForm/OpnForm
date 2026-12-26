<?php

declare(strict_types=1);

namespace App\Http\Requests\Forms;

use Illuminate\Foundation\Http\FormRequest;

class CreatePaymentIntentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Public endpoint
    }

    public function rules(): array
    {
        return [
            'submission_data' => ['sometimes', 'array'],
            'submission_data.*' => ['nullable'],
            'checkout_token_supported' => ['sometimes', 'boolean'],
            'retry' => ['sometimes', 'required', 'array:intent,token,abandon,receipt'],
            'retry.intent' => ['required_with:retry', 'string', 'regex:/\Api_[A-Za-z0-9]{1,252}\z/'],
            'retry.token' => ['required_with:retry', 'string', 'size:64'],
            'retry.abandon' => ['sometimes', 'boolean'],
            'retry.receipt' => ['sometimes', 'boolean'],
        ];
    }
}
