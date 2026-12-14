<?php

use App\Models\Integration\FormIntegration;
use App\Service\Integrations\RedisWebhookFailureStreak;
use Illuminate\Cache\RedisStore;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Redis\Factory;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Redis\Connections\PredisConnection;
use Illuminate\Support\Facades\Cache;

it('sends one Redis key and the failure arguments in driver order', function (string $driver): void {
    $this->freezeTime();
    config(['cache.default' => 'redis']);
    $connection = Mockery::mock($driver)->makePartial();
    $redis = Mockery::mock(Factory::class);
    $redis->shouldReceive('connection')->once()->andReturn($connection);
    $store = new RedisStore($redis, 'test:');
    Cache::shouldReceive('store')->with('volatile')->once()->andReturn(new Repository($store));

    $integration = new FormIntegration();
    $integration->id = 42;
    $args = ['test:integration-failure-streak:42:initial', '405', (string) now()->timestamp, '900', '3'];
    $connection->shouldReceive('command')->once()->withArgs(function ($command, $params) use ($driver, $args): bool {
        return $command === 'eval' && str_contains($params[0], 'KEYS[1]')
            && array_slice($params, 1) === ($driver === PhpRedisConnection::class ? [$args, 1] : [1, ...$args]);
    })->andReturn(3);

    expect((new RedisWebhookFailureStreak())->reachedLimit($integration, 405, 900, 3))->toBeTrue();
})->with(['phpredis' => [PhpRedisConnection::class], 'predis' => [PredisConnection::class]]);
