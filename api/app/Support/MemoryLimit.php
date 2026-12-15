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

        if ($limit <= 0 || memory_get_usage(true) + $bytes <= $limit) {
            return true;
        }

        // A long-lived worker can still hold views from a previous notification.
        // Only pay for collection when the next allocation would otherwise fail.
        gc_collect_cycles();
        gc_mem_caches();

        return memory_get_usage(true) + $bytes <= $limit;
    }
}
