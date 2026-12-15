<?php

namespace App\Console\Commands\Tax;

use App\Services\Tax\StripeExportDatasetService;
use App\Services\Tax\StripeExportDatasetStore;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * This command generates an XML file for DES (Déclaration Européenne de Services) reporting
 * to French customs authorities. It processes Stripe invoices within a given date range
 * and creates an XML file following the official DES schema.
 *
 * The XML file includes:
 * - Company VAT number
 * - Declaration period (month/year)
 * - Declaration type (DES)
 * - Flow type (INTRODUCTION)
 * - Line items for each EU customer with:
 *   - Line number
 *   - Value
 *   - Partner VAT number
 *   - Country code
 *
 * Usage:
 * php artisan stripe:generate-des-xml --vat=FR12345678900 --start-date=2024-01-01 --end-date=2024-01-31
 *
 * Options:
 * --start-date : Start date in YYYY-MM-DD format (defaults to first day of previous month)
 * --end-date   : End date in YYYY-MM-DD format (defaults to last day of start date's month)
 * --full-month : Use the full month of the start date
 * --vat        : Company VAT number (required, must start with FR)
 */

class GenerateDesXmlExport extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'stripe:generate-des-xml
                            {--start-date= : Start date (YYYY-MM-DD)}
                            {--end-date= : End date (YYYY-MM-DD)}
                            {--dataset= : Reuse a built dataset id}
                            {--full-month : Use the full month of the start date}
                            {--vat= : French VAT number (must start with FR)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate DES XML file for French customs';

    public function handle(StripeExportDatasetService $collector, StripeExportDatasetStore $store): int
    {
        // Validate required options
        $vatNumber = $this->option('vat');
        if (!$vatNumber) {
            $this->error('VAT number is required');
            return Command::FAILURE;
        }

        // Validate VAT number format
        if (!preg_match('/^FR[0-9A-Z]{11}$/', $vatNumber)) {
            $this->error('Invalid French VAT number format. Must start with FR followed by 11 characters.');
            return Command::FAILURE;
        }

        // Get dates
        $startDate = $this->option('start-date');
        $endDate = $this->option('end-date');

        // If no start date, use first day of previous month
        if (!$startDate) {
            $startDate = Carbon::now()->subMonth()->startOfMonth()->format('Y-m-d');
            if (!$this->confirm("No start date specified. Use {$startDate}?", true)) {
                return Command::FAILURE;
            }
        } elseif (!Carbon::createFromFormat('Y-m-d', $startDate)) {
            $this->error('Invalid start date format. Use YYYY-MM-DD.');
            return Command::FAILURE;
        }

        // If no end date, use end of the month from start date
        if (!$endDate) {
            $endDate = Carbon::parse($startDate)->endOfMonth()->format('Y-m-d');
            $this->info("Using end date: {$endDate}");
        } elseif (!Carbon::createFromFormat('Y-m-d', $endDate)) {
            $this->error('Invalid end date format. Use YYYY-MM-DD.');
            return Command::FAILURE;
        }

        $this->info('Start date: ' . $startDate);
        $this->info('End date: ' . $endDate);

        $datasetId = $this->option('dataset');
        if ($datasetId) {
            $rows = $store->loadRows($datasetId);
        } else {
            $rows = $collector->collect($startDate, $endDate)['rows'];
        }

        $invoices = array_values(array_filter(array_map(function (array $row): ?array {
            if (!($row['des_eligible'] ?? false)) {
                return null;
            }

            return [
                'country_code' => $row['des_country_code'],
                'vat_number' => $row['des_vat_number'],
                'amount_eur' => $row['des_amount_eur'],
                'created_at' => $row['accounting_ts'] ?? $row['created_ts'],
            ];
        }, $rows)));

        // Generate XML
        $xml = $this->generateXml($invoices);

        // Save XML file with .xml extension
        $period = Carbon::parse($startDate)->format('Ym');
        $filename = "DES_{$period}.xml";
        file_put_contents(storage_path("app/{$filename}"), $xml->asXML());

        $this->info("XML file generated: " . storage_path("app/{$filename}"));

        return Command::SUCCESS;
    }

    private function generateXml(array $invoices): \SimpleXMLElement
    {
        $this->info('Generating XML file...');
        $bar = $this->output->createProgressBar(3);

        // Create XML without namespace (as per example)
        $xml = new \SimpleXMLElement('<?xml version="1.0" encoding="UTF-8"?><fichier_des></fichier_des>');

        // Group invoices by month first, then by VAT number
        $invoicesByMonth = [];
        foreach ($invoices as $invoice) {
            $month = Carbon::createFromTimestamp($invoice['created_at'])->format('Y-m');
            if (!isset($invoicesByMonth[$month])) {
                $invoicesByMonth[$month] = [];
            }

            $key = $invoice['vat_number']; // Use full VAT number as key since it includes country code
            if (!isset($invoicesByMonth[$month][$key])) {
                $invoicesByMonth[$month][$key] = [
                    'country_code' => $invoice['country_code'],
                    'vat_number' => $invoice['vat_number'],
                    'amount_eur' => 0,
                ];
            }
            $invoicesByMonth[$month][$key]['amount_eur'] += $invoice['amount_eur'];
        }

        $bar->advance();

        // Sort months chronologically
        ksort($invoicesByMonth);

        // Create a declaration for each month
        foreach ($invoicesByMonth as $month => $groupedInvoices) {
            $monthDate = Carbon::createFromFormat('Y-m', $month);

            // Add declaration header for this month
            $declaration = $xml->addChild('declaration_des');
            $declaration->addChild('num_des', '00001');
            $declaration->addChild('num_tvaFr', $this->option('vat'));
            $declaration->addChild('mois_des', $monthDate->format('m'));
            $declaration->addChild('an_des', $monthDate->format('Y'));

            // Add line items for this month
            $lineNumber = 1;
            foreach ($groupedInvoices as $line) {
                $item = $declaration->addChild('ligne_des');
                $item->addChild('numlin_des', sprintf('%06d', $lineNumber++)); // 6 digits as per example
                $item->addChild('valeur', (string) round($line['amount_eur'])); // Round to nearest euro as per DES requirements
                $item->addChild('partner_des', $line['vat_number']); // Use full VAT number from Stripe
            }
        }

        $bar->advance();
        $bar->finish();
        $this->line('');

        // Format XML with proper indentation
        $dom = new \DOMDocument('1.0');
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = true;
        $dom->loadXML($xml->asXML());

        return new \SimpleXMLElement($dom->saveXML());
    }
}
