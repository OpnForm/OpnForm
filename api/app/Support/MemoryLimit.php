<?php

namespace App\Support;

final class MemoryLimit
{
    /**
     * The same allocation can fit after the worker releases a previous message.
     *
     * @phpstan-impure
     */
    public static function allows(int|float $bytes): bool
    {
        $limit = ini_parse_quantity(ini_get('memory_limit'));

        return $limit <= 0 || memory_get_usage(true) + $bytes <= $limit;
    }
}
