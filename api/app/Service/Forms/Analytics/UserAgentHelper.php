<?php

namespace App\Service\Forms\Analytics;

use Illuminate\Http\Request;

class UserAgentHelper
{
    private ?BrowserDetection $browser = null;
    private ?Request $request = null;
    private readonly string $userAgent;

    public function __construct(Request $request)
    {
        $this->browser = new BrowserDetection();
        $this->request = $request;
        $this->userAgent = $request->userAgent() ?? '';
    }

    public function getMetadata(): array
    {
        // Get browser metadata
        $result = $this->browser->getAll($this->userAgent);

        // Return metadata
        return [
            'ip' => $this->getHashedIp(),
            'source' => ucfirst($this->getTrafficSource()),
            'device' => $result['device_type'],
            'browser' => $result['browser_name'],
            'os' => $result['os_name'],
            // Filled in later by ResolveFormViewCountry
            'country' => 'Unknown'
        ];
    }

    // Get Traffic Source from Referer
    public function getTrafficSource(): string
    {
        $referer = $this->request->header('Referer');
        $origin = $this->request->header('Origin');
        if (!$referer) {
            return 'Direct';
        }

        // Guard against null/empty origin to avoid errors in str_starts_with
        if (is_string($origin) && $origin !== '' && str_starts_with($referer, $origin)) {
            return 'Direct';
        }

        $host = parse_url($referer, PHP_URL_HOST);
        if (!$host) {
            return 'Unknown';
        }

        // Match common sources
        $patterns = [
            'google' => '/google\./i',
            'facebook' => '/facebook\.|fb\./i',
            'twitter' => '/twitter\.|t\.co/i',
            'linkedin' => '/linkedin\./i',
            'instagram' => '/instagram\.|ig\./i',
            'youtube' => '/youtube\./i',
            'bing' => '/bing\./i',
            'yahoo' => '/yahoo\./i',
        ];

        foreach ($patterns as $source => $pattern) {
            if (preg_match($pattern, $host)) {
                return ucfirst($source);
            }
        }

        // If no match found, return the domain as the source
        return preg_replace('/^www\./', '', $host);
    }

    // Get hashed IP with daily rotating salt for privacy
    private function getHashedIp(): string
    {
        $ip = $this->request->ip();
        $dailySalt = date('Y-m-d'); // Rotates daily
        return hash('sha256', $ip . $dailySalt);
    }
}
