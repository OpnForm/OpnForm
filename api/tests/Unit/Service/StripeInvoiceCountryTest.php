<?php

use App\Console\Commands\Tax\GenerateTaxExport;
use App\Services\Tax\StripeExportDatasetService;
use Stripe\Invoice;

it('keeps the country fallbacks for legacy Stripe invoice shapes', function (array $fields, string $datasetCountry, string $reportCountry) {
    $invoice = Invoice::constructFrom($fields + [
        'id' => 'in_test',
        'created' => 1700000000,
        'charge' => ['balance_transaction' => ['amount' => 1000, 'fee' => 20]],
    ]);

    $service = new StripeExportDatasetService();
    $country = (new ReflectionMethod($service, 'resolveCountry'))->invoke($service, $invoice);
    $command = new GenerateTaxExport();
    $report = (new ReflectionMethod($command, 'formatInvoice'))->invoke($command, $invoice);

    expect($country)->toBe([$datasetCountry, $datasetCountry === 'FR'])
        ->and($report['cust_country'])->toBe($reportCountry)
        ->and($report['_defaulted_to_fr'])->toBe($reportCountry === 'FR');
})->with([
    'automatic tax location' => [['automatic_tax' => ['tax_location' => ['country' => 'IT']]], 'IT', 'IT'],
    'tax rate details' => [['total_taxes' => [['tax_rate_details' => ['country' => 'DE']]]], 'DE', 'FR'],
    'no location' => [['automatic_tax' => ['enabled' => false]], 'FR', 'FR'],
]);
