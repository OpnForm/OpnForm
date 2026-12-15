<?php

namespace App\Service\Forms\Analytics\IpLocation;

/**
 * Needs no token: https://internetdata.io/terms and https://internetdata.io/privacy
 */
readonly class InternetDataProvider implements IpLocationProvider
{
    public function __construct(
        private IpLocationHttpClient $http,
        private int $timeout,
    ) {
    }

    public function name(): string
    {
        return 'internetdata';
    }

    public function lookup(string $ip): ?IpLocation
    {
        $response = $this->http->timeout($this->timeout)
            ->get("https://api.internetdata.io/{$ip}")
            ->throw();

        return IpLocation::fromCountry($response->json('location.country'), $response->json('location.country_name'));
    }
}
