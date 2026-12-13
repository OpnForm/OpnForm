<?php

namespace App\Support;

final class MemoryLimit
{
    public static function allows(int|float $bytes): bool
    {
        $limit = ini_parse_quantity(ini_get('memory_limit'));

        return $limit <= 0 || memory_get_usage(true) + $bytes <= $limit;
    }
}
