<?php

namespace App\Support;

final class PublicSiteLocale
{
    private const array PREFIXES = ['en' => '', 'fr' => 'fr', 'es' => 'es', 'de' => 'de', 'pt-BR' => 'pt', 'it' => 'it', 'nl' => 'nl'];

    public static function language(string $language): string
    {
        return isset(self::PREFIXES[$language]) ? $language : 'en';
    }

    public static function path(string $path, string $language): string
    {
        $prefix = self::PREFIXES[self::language($language)];

        return $prefix === '' ? $path : '/'.$prefix.'/'.ltrim($path, '/');
    }

    public static function licenseReturnUrl(string $url, string $language): string
    {
        $host = parse_url($url, PHP_URL_HOST);
        $frontendHost = parse_url(front_url(), PHP_URL_HOST);
        if (!$host || !in_array(strtolower($host), ['opnform.com', 'www.opnform.com', strtolower($frontendHost ?: '')], true)) {
            return $url;
        }

        // Preserve query strings, fragments and Stripe's raw session placeholder.
        return preg_replace_callback(
            '~^(https?://[^/?#]+)(/self-hosted/checkout/(?:success|canceled)/?)(?=[?#]|$)~i',
            fn ($match): string => $match[1].self::path($match[2], $language),
            $url,
        ) ?? $url;
    }
}
