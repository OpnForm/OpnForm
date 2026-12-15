<?php

use App\Models\User;
use App\Service\Admin\AdminStripe;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

it('matches only identified payments on fully expanded Stripe invoices', function (array $payment, bool $hasMore, ?int $refundable): void {
    $user = User::factory()->create(['stripe_id' => 'cus_test']);
    $invoice = [
        'object' => 'invoice', 'id' => 'in_test', 'customer' => 'cus_test', 'status' => 'paid',
        'amount_paid' => 500, 'currency' => 'usd', 'created' => 1700000000,
        'payments' => ['object' => 'list', 'has_more' => $hasMore, 'data' => [
            ['object' => 'invoice_payment', 'payment' => $payment],
        ]],
    ];
    $charge = [
        'object' => 'charge', 'id' => 'ch_test', 'payment_intent' => $payment['payment_intent'] ?? null,
        'amount' => 500, 'amount_refunded' => 100, 'refunded' => false,
    ];
    $client = Mockery::mock(ClientInterface::class);
    $client->shouldReceive('request')->twice()->andReturnUsing(function ($method, $url) use ($invoice, $charge): array {
        $row = match (parse_url($url, PHP_URL_PATH)) {
            '/v1/invoices' => $invoice,
            '/v1/charges' => $charge,
        };

        return [json_encode(['object' => 'list', 'data' => [$row], 'has_more' => false]), 200, []];
    });

    $previous = ApiRequestor::httpClient();
    ApiRequestor::setHttpClient($client);
    try {
        $rows = app(AdminStripe::class)->paymentRows($user);
        expect($rows)->toHaveCount(1)
            ->and($rows[0])->toMatchArray([
                'id' => 'in_test', 'amount_paid' => 500, 'currency' => 'usd', 'status' => 'paid',
                'refundable_amount' => $refundable, 'refund_status_known' => $refundable !== null,
            ]);
    } finally {
        ApiRequestor::setHttpClient($previous);
    }
})->with([
    'charge' => [['type' => 'charge', 'charge' => 'ch_test'], false, 400],
    'payment intent' => [['type' => 'payment_intent', 'payment_intent' => 'pi_test'], false, 400],
    'incomplete list' => [['type' => 'charge', 'charge' => 'ch_test'], true, null],
    'missing intent' => [['type' => 'payment_intent'], false, null],
]);
