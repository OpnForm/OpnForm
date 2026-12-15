<?php

use Illuminate\Testing\Fluent\AssertableJson;
use Illuminate\Support\Str;
use App\Events\Forms\FormSubmitted;
use App\Jobs\Form\StoreFormSubmissionJob;
use App\Models\Forms\FormSubmission;
use App\Models\OAuthProvider;
use App\Service\Forms\FormPaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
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

describe('finalizing payment submissions', function (): void {
    beforeEach(function (): void {
        $this->paymentField = (string) Str::uuid();
        $this->form->update(['properties' => [[
            'id' => $this->paymentField,
            'name' => 'Payment',
            'type' => 'payment',
            'required' => true,
            'stripe_account_id' => $this->stripeAccount->id,
            'amount' => 20,
            'currency' => 'USD',
        ]]]);
    });

    afterEach(function (): void {
        ApiRequestor::setHttpClient(new CurlClient());
    });

    it('validates the payment field without consulting Stripe during page validation', function (): void {
        $http = Mockery::mock(ClientInterface::class);
        $http->shouldNotReceive('request');
        ApiRequestor::setHttpClient($http);

        $this->postJson(route('forms.answer', $this->form->slug), [$this->paymentField => 'pi_TestPayment'], [
            'Precognition' => 'true',
            'Precognition-Validate-Only' => $this->paymentField,
        ])->assertNoContent();

        expect($this->form->submissions()->count())->toBe(0);
    });

    it('finalizes the response once Stripe confirms the payment already made on the form', function (): void {
        config(['plans.form_features.redirect_url' => 'free']);
        $textField = (string) Str::uuid();
        $this->form->update([
            'properties' => [...$this->form->properties, ['id' => $textField, 'name' => 'Reference', 'type' => 'text']],
            'redirect_url' => 'https://example.com/<span mention mention-field-id="' . $textField . '"></span>',
        ]);
        $status = 'processing';
        $http = Mockery::mock(ClientInterface::class);
        $http->shouldReceive('request')->times(4)
            ->andReturnUsing(function ($method, $url, $headers) use (&$status): array {
                expect(strtolower($method))->toBe('get')
                    ->and($headers)->toContain('Stripe-Account: ' . $this->stripeAccount->provider_user_id);

                return [json_encode([
                    'id' => 'pi_TestPayment',
                    'object' => 'payment_intent',
                    'status' => $status,
                    'amount_received' => $status === 'succeeded' ? 2000 : 0,
                    'currency' => 'usd',
                    'metadata' => [
                        'form_id' => (string) $this->form->id,
                        'workspace_id' => (string) $this->form->workspace_id,
                        'opnform_checkout_token' => 'required',
                    ],
                ]), 200, []];
            });
        ApiRequestor::setHttpClient($http);

        $data = [
            $this->paymentField => 'pi_TestPayment',
            $textField => 'original-reference',
            'completion_time' => 42,
            'stripe_payment_retry_token' => app(FormPaymentService::class)
                ->retryToken($this->form, $this->stripeAccount->provider_user_id, 'pi_TestPayment'),
        ];
        $this->postJson(route('forms.answer', $this->form->slug), $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($this->paymentField);
        expect($this->form->submissions()->count())->toBe(0);

        $status = 'succeeded';
        $this->postJson(route('forms.answer', $this->form->slug), $data)
            ->assertSuccessful()
            ->assertJsonPath('redirect_url', 'https://example.com/original-reference');

        $submission = $this->form->submissions()->sole();
        expect($submission->status)->toBe('completed');
        $this->assertDatabaseHas('form_payment_claims', [
            'stripe_account_id' => $this->stripeAccount->provider_user_id,
            'payment_intent_id' => 'pi_TestPayment',
            'submission_public_id' => $submission->public_id,
        ]);

        $this->postJson(route('forms.answer', $this->form->slug), $data)
            ->assertUnprocessable()
            ->assertJsonMissingPath('submission_id');

        $this->postJson(route('forms.stripe-connect.create-intent', $this->form->slug), [
            'retry' => ['intent' => 'pi_TestPayment', 'token' => $data['stripe_payment_retry_token'], 'abandon' => true],
        ])->assertSuccessful()->assertJsonPath('checkout_released', true);

        $submission->update(['data' => array_replace($submission->data, [$textField => 'new-reference']), 'completion_time' => 100]);
        $this->form->update(['visibility' => 'closed', 'redirect_url' => 'https://example.com/new-redirect']);
        $this->postJson(route('forms.answer', $this->form->slug), $data)->assertForbidden();

        $receiptRequest = [
            'intent' => 'pi_TestPayment',
            'token' => $data['stripe_payment_retry_token'],
            'receipt' => true,
        ];
        $this->postJson(route('forms.stripe-connect.create-intent', $this->form->slug), ['retry' => $receiptRequest])
            ->assertSuccessful()
            ->assertJsonPath('receipt.recovered', true)
            ->assertJsonPath('receipt.redirect_url', 'https://example.com/original-reference')
            ->assertJsonPath('receipt.completion_time', 42)
            ->assertJsonMissingPath('receipt.submission_id')
            ->assertJsonMissingPath('receipt.pdf_download_url')
            ->assertJsonMissingPath('receipt.data');

        expect($this->form->submissions()->count())->toBe(1);
    });

    it('reports an unsuccessful payment on submit and reopens the same intent on the card page', function (string $statusAtRetry): void {
        $service = app(FormPaymentService::class);
        $account = $this->stripeAccount->provider_user_id;
        $intentId = 'pi_TestPayment';
        $token = $service->retryToken($this->form, $account, $intentId);
        $intent = [
            'id' => $intentId,
            'object' => 'payment_intent',
            'status' => 'requires_payment_method',
            'amount' => 2000,
            'amount_received' => 0,
            'currency' => 'usd',
            'client_secret' => 'test_intent_secret',
            'metadata' => [
                'form_id' => (string) $this->form->id,
                'workspace_id' => (string) $this->form->workspace_id,
            ],
        ];

        $nextIntent = array_replace($intent, [
            'status' => $statusAtRetry,
            'amount_received' => $statusAtRetry === 'succeeded' ? 2000 : 0,
        ]);
        $http = Mockery::mock(ClientInterface::class);
        $http->shouldReceive('request')
            ->withArgs(fn ($method, $url): bool => strtolower($method) === 'get' && str_ends_with($url, '/' . $intentId))
            ->times(3)
            ->andReturn(
                [json_encode($intent), 200, []],
                [json_encode($intent), 200, []],
                [json_encode($nextIntent), 200, []]
            );
        ApiRequestor::setHttpClient($http);

        $data = [$this->paymentField => $intentId];
        $this->postJson(route('forms.answer', $this->form->slug), $data)
            ->assertUnprocessable()
            ->assertJsonMissingPath('payment_retry');

        $this->postJson(route('forms.answer', $this->form->slug), $data + ['stripe_payment_retry_token' => $token])
            ->assertUnprocessable()
            ->assertJsonPath('payment_retry.field', $this->paymentField)
            ->assertJsonPath('payment_retry.intent', $intentId)
            ->assertJsonPath('payment_retry.resume', true);
        expect($this->form->submissions()->count())->toBe(0);

        $this->postJson(route('forms.stripe-connect.create-intent', $this->form->slug), [
            'retry' => ['intent' => $intentId, 'token' => $token],
        ])
            ->assertSuccessful()
            ->assertJsonPath('intent.id', $intentId)
            ->assertJsonPath('intent.status', $statusAtRetry)
            ->assertJsonPath('intent.amount', 2000)
            ->assertJsonPath('intent.currency', 'usd')
            ->assertJsonPath('intent.secret', in_array($statusAtRetry, ['requires_payment_method', 'requires_action'], true) ? 'test_intent_secret' : null);
    })->with(['requires_payment_method', 'requires_action', 'succeeded', 'processing', 'canceled']);

    it('retires an uncharged quote on the card page after its price changes', function (bool $abandon): void {
        $service = app(FormPaymentService::class);
        $intentId = 'pi_PreviousQuote';
        $token = $service->retryToken($this->form, $this->stripeAccount->provider_user_id, $intentId);
        $intent = [
            'id' => $intentId,
            'object' => 'payment_intent',
            'status' => 'requires_payment_method',
            'amount' => 1500,
            'amount_received' => 0,
            'currency' => 'usd',
            'metadata' => [
                'form_id' => (string) $this->form->id,
                'workspace_id' => (string) $this->form->workspace_id,
            ],
        ];

        $http = Mockery::mock(ClientInterface::class);
        $http->shouldReceive('request')
            ->withArgs(fn ($method, $url): bool => strtolower($method) === 'get' && str_ends_with($url, '/' . $intentId))
            ->once()->andReturn([json_encode($intent), 200, []]);
        $http->shouldReceive('request')
            ->withArgs(fn ($method, $url): bool => strtolower($method) === 'post' && str_ends_with($url, '/' . $intentId . '/cancel'))
            ->once()->andReturn([json_encode(array_replace($intent, ['status' => 'canceled'])), 200, []]);
        ApiRequestor::setHttpClient($http);

        $response = $this->postJson(route('forms.stripe-connect.create-intent', $this->form->slug), [
            'retry' => ['intent' => $intentId, 'token' => $token, 'abandon' => $abandon],
        ])->assertSuccessful();

        if ($abandon) {
            $response->assertJsonPath('checkout_released', true)->assertJsonMissingPath('intent');
        } else {
            $response->assertJsonPath('intent.id', $intentId)
                ->assertJsonPath('intent.status', 'canceled')
                ->assertJsonPath('intent.secret', null);
        }
    })->with(['price changed' => false, 'explicitly abandoned' => true]);

    it('keeps a verified payment bound to its original response', function (): void {
        $service = app(FormPaymentService::class);
        $original = new FormSubmission(['public_id' => (string) Str::uuid()]);
        $different = new FormSubmission(['public_id' => (string) Str::uuid()]);
        $payment = [
            'field' => $this->paymentField,
            'account' => $this->stripeAccount->provider_user_id,
            'intent' => 'pi_TestPayment',
            'may_claim' => true,
        ];

        $unverifiedCheckout = array_replace($payment, ['may_claim' => false]);
        expect(fn (): bool => DB::transaction(fn (): bool => $service->claim($this->form, $different, $unverifiedCheckout, false)))
            ->toThrow(ValidationException::class, 'This payment belongs to a different checkout.');
        $this->assertDatabaseCount('form_payment_claims', 0);

        DB::transaction(fn (): bool => $service->claim($this->form, $original, $payment, false));
        DB::transaction(fn (): bool => $service->claim($this->form, $original, $unverifiedCheckout, true));
        expect(fn (): bool => DB::transaction(fn (): bool => $service->claim($this->form, $different, $payment, false)))
            ->toThrow(ValidationException::class, 'A response was already received for this payment.');
        $this->assertDatabaseCount('form_payment_claims', 1);
    });

    it('claims a paid draft once even when another completion has the same retired hash', function (): void {
        Event::fake([FormSubmitted::class]);
        $draft = $this->form->submissions()->create([
            'public_id' => (string) Str::uuid(),
            'status' => FormSubmission::STATUS_PARTIAL,
        ]);
        $answer = ['submission_id' => $draft->id, $this->paymentField => 'pi_PaidDraft'];
        $payment = [
            'field' => $this->paymentField,
            'account' => $this->stripeAccount->provider_user_id,
            'intent' => 'pi_PaidDraft',
            'may_claim' => true,
        ];
        $first = new StoreFormSubmissionJob($this->form, $answer, $payment);
        $second = new StoreFormSubmissionJob($this->form, $answer, $payment);
        $first->markDraftCompletion();
        $second->markDraftCompletion();
        $first->handle();
        expect(function () use ($second): void {
            $second->handle();
        })->toThrow(ValidationException::class, 'A response was already received');

        $this->assertDatabaseCount('form_payment_claims', 1);
        $this->assertDatabaseHas('form_payment_claims', ['submission_public_id' => $draft->public_id]);
        expect($this->form->submissions()->sole()->data[$this->paymentField])->toBe('pi_PaidDraft');
        Event::assertDispatchedTimes(FormSubmitted::class, 1);
    });

    it('does not publish another submission event for a delayed completion of the same paid draft', function (): void {
        Event::fake([FormSubmitted::class]);
        $draft = $this->form->submissions()->create([
            'public_id' => (string) Str::uuid(),
            'status' => FormSubmission::STATUS_PARTIAL,
        ]);
        $answer = ['submission_id' => $draft->id, $this->paymentField => 'pi_TestPayment'];
        $payment = [
            'field' => $this->paymentField,
            'account' => $this->stripeAccount->provider_user_id,
            'intent' => 'pi_TestPayment',
            'may_claim' => true,
        ];
        $first = new StoreFormSubmissionJob($this->form, $answer, $payment);
        $delayed = new StoreFormSubmissionJob($this->form, $answer, $payment);
        $delayedWithoutPayment = new StoreFormSubmissionJob($this->form, ['submission_id' => $draft->id]);

        $first->handle();
        expect(function () use ($delayed): void {
            $delayed->handle();
        })->toThrow(ValidationException::class, 'This response was already received.');
        $delayedWithoutPayment->handle();

        expect($draft->fresh()->data[$this->paymentField])->toBe('pi_TestPayment');
        Event::assertDispatchedTimes(FormSubmitted::class, 1);
    });

    it('keeps payments recorded on removed fields associated with their historical response', function (): void {
        $removedField = (string) Str::uuid();
        $this->form->update(['removed_properties' => [['type' => 'payment', 'id' => $removedField]]]);
        $this->form->submissions()->create([
            'public_id' => (string) Str::uuid(),
            'status' => FormSubmission::STATUS_COMPLETED,
            'data' => [$removedField => 'pi_HistoricalPayment'],
        ]);

        $service = app(FormPaymentService::class);
        $different = new FormSubmission(['public_id' => (string) Str::uuid()]);
        $payment = [
            'field' => $this->paymentField,
            'account' => $this->stripeAccount->provider_user_id,
            'intent' => 'pi_HistoricalPayment',
            'may_claim' => true,
        ];

        expect(fn (): bool => DB::transaction(fn (): bool => $service->claim($this->form, $different, $payment, false)))
            ->toThrow(ValidationException::class, 'A response was already received for this payment.');
        $this->assertDatabaseCount('form_payment_claims', 0);
    });

    it('leaves optional payments optional', function (): void {
        $properties = $this->form->properties;
        $properties[0]['required'] = false;
        $this->form->update(['properties' => $properties]);

        $http = Mockery::mock(ClientInterface::class);
        $http->shouldNotReceive('request');
        ApiRequestor::setHttpClient($http);

        $this->postJson(route('forms.answer', $this->form->slug))->assertSuccessful();
        expect($this->form->submissions()->count())->toBe(1);
        $this->assertDatabaseCount('form_payment_claims', 0);
    });
});
