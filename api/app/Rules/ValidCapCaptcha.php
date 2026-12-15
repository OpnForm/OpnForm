<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ImplicitRule;
use Illuminate\Support\Facades\Http;

/**
 * A token from Cap (https://capjs.js.org), checked with the self-hosted Cap server it came from:
 * POST <endpoint>siteverify with the site key's secret. Each token passes once.
 */
class ValidCapCaptcha implements ImplicitRule
{
    private $error = 'validation.invalid_captcha';

    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value): bool
    {
        if (empty($value) || !is_string($value)) {
            $this->error = 'validation.complete_captcha';

            return false;
        }

        $endpoint = rtrim((string) config('services.cap.api_endpoint'), '/') . '/';

        return Http::asJson()->timeout(10)->post($endpoint . 'siteverify', [
            'secret' => config('services.cap.secret_key'),
            'response' => $value,
        ])->json('success') === true;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!$this->passes($attribute, $value)) {
            $fail($this->message());
        }
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message(): string
    {
        return trans($this->error);
    }
}
