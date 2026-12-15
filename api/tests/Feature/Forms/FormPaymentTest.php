<?php

use Illuminate\Testing\Fluent\AssertableJson;
use App\Models\OAuthProvider;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\HttpClient\CurlClient;

beforeEach(function (): void {
    $user = $this->actingAsUser();
    $workspace = $this->createUserWorkspace($user);

    // Create OAuth provider for Stripe
    $this->stripeAccount = OAuthProvider::factory()->for($user)->create([
        'provider' => 'stripe',
        'provider_user_id' => 'acct_1LhEwZCragdZygxE'
    ]);

    // Create form with payment block
    $this->form = $this->createForm($user, $workspace);
    $this->form->properties = array_merge($this->form->properties, [
        [
            'type' => 'payment',
            'stripe_account_id' => $this->stripeAccount->id,
            'amount' => 99.99,
            'currency' => 'USD'
        ]
    ]);
    $this->form->update();
});

it('can get stripe account for form', function (): void {
    $this->getJson(route('forms.stripe-connect.get-account', $this->form->slug))
        ->assertSuccessful()
        ->assertJson(function (AssertableJson $json): AssertableJson {
            return $json->has('stripeAccount')
                ->where('stripeAccount', fn ($id): bool => str_starts_with($id, 'acct_'))
                ->etc();
        });
});

it('cannot create payment intent for non-public form', function (): void {
    // Update form visibility to private
    $this->form->update(['visibility' => 'private']);

    $this->postJson(route('forms.stripe-connect.create-intent', $this->form->slug))
        ->assertStatus(404)
        ->assertJson([
            'message' => 'Form not found.'
        ]);
});

it('cannot create payment intent for form without payment block', function (): void {
    // Remove payment block entirely
    $properties = collect($this->form->properties)
        ->reject(fn ($block): bool => $block['type'] === 'payment')
        ->values()
        ->all();

    $this->form->update(['properties' => $properties]);

    $this->postJson(route('forms.stripe-connect.create-intent', $this->form->slug))
        ->assertStatus(400)
        ->assertJson([
            'type' => 'error',
            'message' => 'Form does not have a payment block. If you just added a payment block, please save the form and try again.'
        ]);
});

it('cannot create payment intent with invalid stripe account', function (): void {
    // Update payment block with non-existent stripe account
    $properties = collect($this->form->properties)->map(function ($block): array {
        if ($block['type'] === 'payment') {
            $block['stripe_account_id'] = 999999;
        }
        return $block;
    })->all();

    $this->form->update(['properties' => $properties]);

    $this->postJson(route('forms.stripe-connect.create-intent', $this->form->slug))
        ->assertStatus(400)
        ->assertJson([
            'message' => 'Failed to find Stripe account'
        ]);
});

describe('payment amount in the smallest currency unit', function (): void {
    afterEach(function (): void {
        ApiRequestor::setHttpClient(new CurlClient());
    });

    it('sends the exact amount to Stripe', function ($amount, $currency, $expected): void {
        $properties = collect($this->form->properties)->map(function ($block) use ($amount, $currency): array {
            return $block['type'] === 'payment'
                ? array_merge($block, ['amount' => $amount, 'currency' => $currency])
                : $block;
        })->all();
        $this->form->update(['properties' => $properties]);

        config(['cashier.secret' => 'sk_test_123']);
        $sentParams = null;
        $http = Mockery::mock(ClientInterface::class);
        $http->shouldReceive('request')->once()
            ->andReturnUsing(function ($method, $url, $headers, $params) use (&$sentParams): array {
                $sentParams = $params;

                return ['{"id": "pi_123", "object": "payment_intent", "client_secret": "secret"}', 200, []];
            });
        ApiRequestor::setHttpClient($http);

        $this->postJson(route('forms.stripe-connect.create-intent', $this->form->slug))
            ->assertSuccessful()
            ->assertJsonPath('intent.id', 'pi_123');
        expect($sentParams['amount'])->toBe($expected)
            ->and($sentParams['metadata']['form_id'])->toBe((string) $this->form->id)
            ->and($sentParams['metadata']['workspace_id'])->toBe((string) $this->form->workspace_id);
    })->with([
        'cents' => [19.99, 'USD', 1999],
        'cents of a small amount' => [8.2, 'EUR', 820],
        'whole amount' => [50, 'USD', 5000],
        'currency without minor unit' => [1500, 'JPY', 1500],
    ]);
});

describe('payment amount with mentions', function (): void {
    it('can parse amount from mention field reference', function (): void {
        // Get the number field ID from form properties
        $numberField = collect($this->form->properties)->firstWhere('type', 'number');

        // Update payment block with mention-based amount
        $mentionHtml = '<span mention="true" mention-field-id="' . $numberField['id'] . '">Number</span>';
        $properties = collect($this->form->properties)->map(function ($block) use ($mentionHtml): array {
            if ($block['type'] === 'payment') {
                $block['amount'] = $mentionHtml;
            }
            return $block;
        })->all();

        $this->form->update(['properties' => $properties]);

        // Submit with submission data containing the referenced field value
        // Note: This will fail at Stripe API level (no real credentials), but validates parsing works
        $response = $this->postJson(route('forms.stripe-connect.create-intent', $this->form->slug), [
            'submission_data' => [
                $numberField['id'] => 50.00
            ]
        ]);

        // Should not get "Invalid payment amount" error - parsing worked
        $response->assertStatus(400);
        expect($response->json('message'))->not->toBe('Invalid payment amount. Please ensure the amount field has a valid value.');
    });

    it('returns error when mention resolves to invalid amount', function (): void {
        // Get a text field ID from form properties
        $textField = collect($this->form->properties)->firstWhere('type', 'text');

        // Update payment block with mention-based amount
        $mentionHtml = '<span mention="true" mention-field-id="' . $textField['id'] . '">Text</span>';
        $properties = collect($this->form->properties)->map(function ($block) use ($mentionHtml): array {
            if ($block['type'] === 'payment') {
                $block['amount'] = $mentionHtml;
            }
            return $block;
        })->all();

        $this->form->update(['properties' => $properties]);

        // Submit with submission data containing non-numeric value
        $this->postJson(route('forms.stripe-connect.create-intent', $this->form->slug), [
            'submission_data' => [
                $textField['id'] => 'not a number'
            ]
        ])
            ->assertStatus(400)
            ->assertJson([
                'message' => 'Invalid payment amount. Please ensure the amount field has a valid value.'
            ]);
    });

    it('returns error when mention field is empty', function (): void {
        // Get the number field ID from form properties
        $numberField = collect($this->form->properties)->firstWhere('type', 'number');

        // Update payment block with mention-based amount
        $mentionHtml = '<span mention="true" mention-field-id="' . $numberField['id'] . '">Number</span>';
        $properties = collect($this->form->properties)->map(function ($block) use ($mentionHtml): array {
            if ($block['type'] === 'payment') {
                $block['amount'] = $mentionHtml;
            }
            return $block;
        })->all();

        $this->form->update(['properties' => $properties]);

        // Submit without the referenced field in submission data
        $this->postJson(route('forms.stripe-connect.create-intent', $this->form->slug), [
            'submission_data' => []
        ])
            ->assertStatus(400)
            ->assertJson([
                'message' => 'Invalid payment amount. Please ensure the amount field has a valid value.'
            ]);
    });

    it('can parse amount with currency symbols and commas', function (): void {
        $numberField = collect($this->form->properties)->firstWhere('type', 'number');

        $mentionHtml = '<span mention="true" mention-field-id="' . $numberField['id'] . '">Number</span>';
        $properties = collect($this->form->properties)->map(function ($block) use ($mentionHtml): array {
            if ($block['type'] === 'payment') {
                $block['amount'] = $mentionHtml;
            }
            return $block;
        })->all();

        $this->form->update(['properties' => $properties]);

        $response = $this->postJson(route('forms.stripe-connect.create-intent', $this->form->slug), [
            'submission_data' => [
                $numberField['id'] => '$1,234.50'
            ]
        ]);

        $response->assertStatus(400);
        expect($response->json('message'))->not->toBe('Invalid payment amount. Please ensure the amount field has a valid value.');
    });

    it('returns error when mention resolves to negative amount', function (): void {
        $numberField = collect($this->form->properties)->firstWhere('type', 'number');

        $mentionHtml = '<span mention="true" mention-field-id="' . $numberField['id'] . '">Number</span>';
        $properties = collect($this->form->properties)->map(function ($block) use ($mentionHtml): array {
            if ($block['type'] === 'payment') {
                $block['amount'] = $mentionHtml;
            }
            return $block;
        })->all();

        $this->form->update(['properties' => $properties]);

        $this->postJson(route('forms.stripe-connect.create-intent', $this->form->slug), [
            'submission_data' => [
                $numberField['id'] => -10
            ]
        ])
            ->assertStatus(400)
            ->assertJson([
                'message' => 'Invalid payment amount. Please ensure the amount field has a valid value.'
            ]);
    });
});
