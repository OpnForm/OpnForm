<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'eu-west-2'),
    ],

    'github' => [
        'client_id' => env('GITHUB_CLIENT_ID'),
        'client_secret' => env('GITHUB_CLIENT_SECRET'),
    ],

    'h_captcha' => [
        'site_key' => env('H_CAPTCHA_SITE_KEY'),
        'secret_key' => env('H_CAPTCHA_SECRET_KEY'),
    ],

    'cap' => [
        // A self-hosted Cap server's endpoint for one site key: https://cap.example.com/<site key>/
        'api_endpoint' => env('CAP_API_ENDPOINT'),
        'secret_key' => env('CAP_SECRET_KEY'),
    ],

    're_captcha' => [
        'site_key' => env('RE_CAPTCHA_SITE_KEY'),
        'secret_key' => env('RE_CAPTCHA_SECRET_KEY'),
    ],

    'canny' => [
        'api_key' => env('CANNY_API_KEY'),
    ],

    'notion' => [
        'worker' => env('NOTION_WORKER', 'https://notion-forms-worker.notionforms.workers.dev/v1'),
    ],

    'openai' => [
        'api_key' => env('OPEN_AI_API_KEY'),
    ],

    'unsplash' => [
        'access_key' => env('UNSPLASH_ACCESS_KEY'),
        'secret_key' => env('UNSPLASH_SECRET_KEY'),
    ],

    'appsumo' => [
        'client_id' => env('APPSUMO_CLIENT_ID'),
        'client_secret' => env('APPSUMO_CLIENT_SECRET'),
        'api_key' => env('APPSUMO_API_KEY'),
    ],

    'crisp_website_id' => env('CRISP_WEBSITE_ID'),

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URL', front_url('/oauth/google/callback')),
        'fonts_api_key' => env('GOOGLE_FONTS_API_KEY'),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
    ],

    'zapier' => [
        'enabled' => env('ZAPIER_ENABLED', false),
    ],

    'stripe' => [
        'client_id' => env('STRIPE_CLIENT_ID'),
        'client_secret' => env('STRIPE_CLIENT_SECRET', env('STRIPE_SECRET')),
        'redirect' => env('STRIPE_REDIRECT_URL', front_url('/oauth/stripe/callback')),
        'export_lookback_days' => env('STRIPE_EXPORT_LOOKBACK_DAYS', 45),
    ],

    'ip_location' => [
        // ipinfo, internetdata or none; unset picks one in AppServiceProvider::ipLocationProvider()
        'provider' => env('IP_LOCATION_PROVIDER'),
        'cache_ttl_hours' => env('IP_LOCATION_CACHE_TTL_HOURS', env('IPINFO_CACHE_TTL_HOURS', 24)),
        'failure_cache_ttl_minutes' => env('IP_LOCATION_FAILURE_CACHE_TTL_MINUTES', 5),
        'request_timeout' => env('IP_LOCATION_REQUEST_TIMEOUT', env('IPINFO_REQUEST_TIMEOUT', 5)),
    ],

    'ipinfo' => [
        'token' => env('IPINFO_TOKEN'),
    ],

    'license' => [
        'endpoint' => env('LICENSE_API_ENDPOINT', 'https://api.opnform.com'),
        'checkout_success_url' => env('LICENSE_CHECKOUT_SUCCESS_URL', 'https://opnform.com/self-hosted/checkout/success'),
        'checkout_cancel_url' => env('LICENSE_CHECKOUT_CANCEL_URL', 'https://opnform.com/self-hosted/checkout/canceled'),
        'portal_return_url' => env('LICENSE_PORTAL_RETURN_URL', 'https://opnform.com/self-hosted/checkout/success'),
    ],
];
