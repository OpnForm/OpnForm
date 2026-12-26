<?php

declare(strict_types=1);

namespace App\Models\Traits;

use Closure;

interface CachableAttributes
{
    /**
     * Get an item from the cache, or execute the given Closure and store the result.
     */
    public function remember(string $key, ?int $ttl, Closure $callback): mixed;

    /**
     * Get an item from the cache, or execute the given Closure and store the result forever.
     */
    public function rememberForever(string $key, Closure $callback): mixed;

    /**
     * Remove an item from the cache.
     */
    public function forget(string $key): bool;

    /**
     * Remove all items from the cache.
     */
    public function flush(): bool;
}
