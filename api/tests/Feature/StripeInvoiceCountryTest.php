<?php

use App\Services\Tax\StripeExportDatasetService;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

it('preserves the country and distinguishes the French fallback in Stripe exports', function (array $fields, string $country, bool $defaulted): void {
    $invoice = $fields + [
        'object' => 'invoice', 'id' => 'in_test', 'status' => 'paid',
        'created' => 1700000000, 'currency' => 'eur', 'total' => 1000,
    ];
    $client = Mockery::mock(ClientInterface::class);
    $client->shouldReceive('request')->twice()->andReturnUsing(function ($method, $url) use ($invoice): array {
        $data = match (parse_url($url, PHP_URL_PATH)) {
            '/v1/charges' => [],
            '/v1/invoices' => [$invoice],
        };

        return [json_encode(['object' => 'list', 'data' => $data, 'has_more' => false]), 200, []];
    });

    $previous = ApiRequestor::httpClient();
    ApiRequestor::setHttpClient($client);
    try {
        $service = new StripeExportDatasetService();
        $dataset = $service->collect('2023-11-01', '2023-11-30');
    } finally {
        ApiRequestor::setHttpClient($previous);
    }

    expect($dataset['rows'])->toHaveCount(1)
        ->and($dataset['stats']['defaulted_to_fr_count'])->toBe((int) $defaulted)
        ->and($dataset['rows'][0]['_defaulted_to_fr'])->toBe($defaulted)
        ->and($service->toTaxExportRow($dataset['rows'][0])['cust_country'])->toBe($country);
})->with([
    'automatic tax location' => [['automatic_tax' => ['tax_location' => ['country' => 'IT']]], 'IT', false],
    'tax rate details' => [['total_taxes' => [['tax_rate_details' => ['country' => 'DE']]]], 'DE', false],
    'French address' => [['customer_address' => ['country' => 'FR']], 'FR', false],
    'no location' => [['automatic_tax' => ['enabled' => false]], 'FR', true],
]);
