<?php

namespace App\Enterprise\Oidc\Requests;

use App\Enterprise\Oidc\Models\IdentityConnection;
use App\Enterprise\Oidc\RoleMapper;
use App\Enterprise\Oidc\Rules\ValidOidcDomain;
use App\Models\User;
use App\Service\CustomDomainOwnershipService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOidcConnectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Authorization handled at controller level
        return true;
    }

    public function rules(): array
    {
        $connection = $this->route('connection');
        $connectionId = $connection instanceof IdentityConnection ? $connection->id : null;
        $domain = $this->input('domain');
        $needsDnsCheck = is_string($domain) && strtolower(trim($domain)) !== strtolower(trim($connection->domain));

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9-]+$/',
                Rule::unique('identity_connections', 'slug')->ignore($connectionId),
            ],
            'domain' => [
                'sometimes',
                'required',
                'string',
                new ValidOidcDomain(),
                // A case correction changes the routing key but needs no new TXT record.
                Rule::when($needsDnsCheck, 'max:'.CustomDomainOwnershipService::MAX_DOMAIN_LENGTH),
                Rule::when($domain !== $connection->domain, Rule::unique('identity_connections', 'domain')->ignore($connectionId)),
            ],
            'issuer' => ['sometimes', 'required', 'url'],
            'client_id' => ['sometimes', 'required', 'string'],
            'client_secret' => ['sometimes', 'required', 'string'],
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
            'enabled' => ['sometimes', 'boolean'],
        ];
    }

    public function prepareForValidation(): void
    {
        // Editing other settings must not rewrite a legacy routing key.
        $domain = $this->input('domain');
        if (is_string($domain) && $domain !== $this->route('connection')->domain) {
            $this->merge(['domain' => strtolower(trim($domain))]);
        }

        $options = $this->input('options');
        if (is_array($options)) {
            $this->merge(['options' => RoleMapper::normalizeOptions($options)]);
        }
    }
}
