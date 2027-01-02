<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Service\Branding\InstanceBranding;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateInstanceBrandingRequest extends FormRequest
{
    public function authorize(InstanceBranding $branding): bool
    {
        return $this->user()->admin && $branding->available();
    }

    public function rules(): array
    {
        $url = ['nullable', 'string', 'url:http,https', 'max:2048'];
        $rules = [
            'name' => ['nullable', 'string', 'max:80', 'not_regex:/[[:cntrl:]]/'],
            'logo_url' => $url,
            'favicon_url' => $url,
            'support_url' => $url,
        ];

        foreach (InstanceBranding::DEFAULTS as $field => $default) {
            if (is_bool($default)) {
                $rules[$field] = ['boolean:strict'];
            }
        }

        return $rules;
    }
}
