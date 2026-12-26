<?php

declare(strict_types=1);

namespace App\Service\Billing;

final class PlanTier
{
    public const string FREE = 'free';
    public const string PRO = 'pro';
    public const string BUSINESS = 'business';
    public const string ENTERPRISE = 'enterprise';
    public const string SELF_HOSTED = 'self_hosted';

    public const array ORDER = [
        self::FREE => 0,
        self::PRO => 1,
        self::BUSINESS => 2,
        self::ENTERPRISE => 3,
        self::SELF_HOSTED => 4,
    ];

    public static function all(): array
    {
        return array_keys(self::ORDER);
    }
}
