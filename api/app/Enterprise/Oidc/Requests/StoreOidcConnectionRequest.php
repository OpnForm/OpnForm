<?php

namespace App\Enterprise\Oidc\Requests;

use App\Enterprise\Oidc\RoleMapper;
use App\Enterprise\Oidc\Rules\ValidOidcDomain;
use App\Models\User;
use App\Service\CustomDomainOwnershipService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOidcConnectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Authorization handled at controller level
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9-]+$/',
                Rule::unique('identity_connections', 'slug'),
            ],
            'domain' => [
                'required',
                'string',
                'max:'.CustomDomainOwnershipService::MAX_DOMAIN_LENGTH,
                new ValidOidcDomain(),
                Rule::unique('identity_connections', 'domain'),
            ],
            'issuer' => ['required', 'url'],
            'client_id' => ['required', 'string'],
            'client_secret' => ['required', 'string'],
            'scopes' => ['nullable', 'array'],
            'scopes.*' => ['string'],
            'options' => ['nullable', 'array'],
            'options.require_state' => ['nullable', 'boolean'],
            'options.field_mappings' => ['nullable', 'array'],
            'options.field_mappings.email' => ['nullable', 'string', 'max:255'],
            'options.field_mappings.name' => ['nullable', 'string', 'max:255'],
            'options.group_role_mappings' => ['nullable', 'array'],
            'options.group_role_mappings.*.idp_group' => ['required_with:options.group_role_mappings', 'string', 'max:255'],
            'options.group_role_mappings.*.role' => ['required_with:options.group_role_mappings', 'string', Rule::in(User::ROLES)],
            'redirect_path' => ['nullable', 'url', 'max:255'],
            'enabled' => ['boolean'],
        ];
    }

    public function prepareForValidation(): void
    {
        if (is_string($this->input('domain'))) {
            $this->merge(['domain' => strtolower(trim($this->input('domain')))]);
        }

        // Set default scopes if not provided
        if (!$this->has('scopes')) {
            $this->merge([
                'scopes' => config('oidc.default_scopes'),
            ]);
        }

        // Set default enabled to true
        if (!$this->has('enabled')) {
            $this->merge(['enabled' => true]);
        }

        $options = $this->input('options') ?? [];
        if (is_array($options)) {
            $this->merge(['options' => RoleMapper::normalizeOptions($options + ['require_state' => true])]);
        }
    }
}
