<?php

namespace App\Service\Forms\Analytics\IpLocation;

readonly class IpinfoProvider implements IpLocationProvider
{
    public function __construct(
        private IpLocationHttpClient $http,
        private string $token,
        private int $timeout,
    ) {
    }

    public function name(): string
    {
        return 'ipinfo';
    }

    public function lookup(string $ip): ?IpLocation
    {
        $response = $this->http->timeout($this->timeout)
            ->get("https://api.ipinfo.io/lite/{$ip}", ['token' => $this->token])
            ->throw();

        return IpLocation::fromCountry($response->json('country_code'), $response->json('country'));
    }
}
