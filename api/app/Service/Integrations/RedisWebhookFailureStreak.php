<?php

namespace App\Service\Integrations;

use App\Models\Integration\FormIntegration;
use Illuminate\Cache\RedisStore;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class RedisWebhookFailureStreak
{
    private const string UPDATE_STREAK = <<<'LUA'
        local key = KEYS[1]
        local code = ARGV[1]
        if code == '' then
            redis.call('DEL', key)
            return 0
        end

        local now = tonumber(ARGV[2])
        local window = tonumber(ARGV[3])
        local limit = tonumber(ARGV[4])
        local failures = {}
        local raw = redis.call('GET', key)
        if raw then
            local previous = cjson.decode(raw)
            if previous.code == code then
                for _, timestamp in ipairs(previous.failures) do
                    if timestamp >= now - window then
                        table.insert(failures, timestamp)
                    end
                end
            end
        end

        table.insert(failures, now)
        if #failures > limit then
            table.remove(failures, 1)
        end
        redis.call('SET', key, cjson.encode({code = code, failures = failures}), 'EX', window + 1)
        return #failures
        LUA;

    /**
     * A null result requests the SQL fallback.
     */
    public function reachedLimit(FormIntegration $integration, ?int $code, int $window, int $limit): ?bool
    {
        if (config('cache.stores.' . config('cache.default') . '.driver') !== 'redis') {
            return null;
        }

        try {
            $store = Cache::store('volatile')->getStore();
            if (!$store instanceof RedisStore) {
                throw new \RuntimeException('The volatile cache must use Redis.');
            }

            $connection = $store->connection();
            $version = $integration->failure_streak['version'] ?? 'initial';
            $key = $store->getPrefix() . "integration-failure-streak:{$integration->id}:{$version}";
            $arguments = [
                $key,
                $code === null ? '' : (string) $code,
                (string) now()->getTimestamp(),
                (string) $window,
                (string) $limit,
            ];

            // Laravel adapts the argument order for PhpRedis. Predis takes the raw Redis command.
            $count = $connection instanceof PhpRedisConnection
                ? $connection->eval(self::UPDATE_STREAK, 1, ...$arguments)
                : $connection->command('eval', [self::UPDATE_STREAK, 1, ...$arguments]);

            if (!is_int($count)) {
                throw new \RuntimeException('Redis did not return a failure count.');
            }

            return $count >= $limit;
        } catch (Throwable $exception) {
            Log::warning('Could not update webhook failure streak in Redis', [
                'integration_id' => $integration->id,
                'exception_type' => $exception::class,
            ]);

            return false;
        }
    }
}
