<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ImplicitRule;
use Illuminate\Support\Facades\Http;

class ValidHCaptcha implements ImplicitRule
{
    public const string H_CAPTCHA_VERIFY_URL = 'https://hcaptcha.com/siteverify';

    private string $error = 'validation.invalid_captcha';

    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool|null
     */
    public function passes($attribute, $value): ?bool
    {
        if (empty($value)) {
            $this->error = 'validation.complete_captcha';

            return false;
        }

        return Http::asForm()->post(config('services.h_captcha.verify_url', self::H_CAPTCHA_VERIFY_URL), [
            'secret' => config('services.h_captcha.secret_key'),
            'response' => $value,
        ])->json('success');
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
