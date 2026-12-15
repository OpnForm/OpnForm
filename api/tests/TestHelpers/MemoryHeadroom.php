<?php

namespace Tests\TestHelpers;

use Closure;

/** Exercise memory limits independently of allocations left by other tests in this worker. */
final class MemoryHeadroom
{
    public static function with(int $mebibytes, Closure $callback): mixed
    {
        $previous = self::set($mebibytes);
        try {
            return $callback();
        } finally {
            self::restore($previous);
        }
    }

    public static function set(int $mebibytes): string
    {
        gc_collect_cycles();
        gc_mem_caches();
        return ini_set('memory_limit', (string) (memory_get_usage(true) + $mebibytes * 1024 * 1024));
    }

    public static function restore(string $previous): void
    {
        // Release large MIME buffers before restoring a smaller worker limit.
        gc_collect_cycles();
        gc_mem_caches();
        ini_set('memory_limit', $previous);
    }
}
