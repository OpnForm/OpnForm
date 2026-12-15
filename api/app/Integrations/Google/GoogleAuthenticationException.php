<?php

namespace App\Integrations\Google;

use RuntimeException;

class GoogleAuthenticationException extends RuntimeException
{
    public const string RECONNECT = 'Please reconnect your Google account.';

    public function __construct(public readonly bool $requiresReconnect)
    {
        parent::__construct($requiresReconnect
            ? self::RECONNECT
            : 'Could not refresh Google access. Please try again later.');
    }
}
