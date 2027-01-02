<?php

use App\Jobs\Form\StoreFormSubmissionJob;
use App\Models\Forms\Form;
use Illuminate\Queue\Console\WorkCommand;
use Illuminate\Queue\Worker;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;

it('uses the producer queue configuration for the hosted supervisor worker', function (string $queue, int $index): void {
    config(['queue.connections.redis.queue' => $queue]);
    $expected = $index === 0 ? $queue.',form-view-country' : 'submissions';
    $worker = Mockery::mock(Worker::class);
    $worker->shouldReceive('setName')->once()->andReturnSelf();
    $worker->shouldReceive('setCache')->once()->andReturnSelf();
    $worker->shouldReceive('daemon')->once()->with('redis', $expected, Mockery::any())->andReturn(0);

    $configuration = file_get_contents(base_path('../deploy/scaleway/supervisor-jobs.conf'));
    preg_match_all('/^command=php \/app\/artisan queue:work (.+)$/m', $configuration, $matches);
    $arguments = strtr($matches[1][$index], [
        '%(ENV_WORKER_TRIES)s' => '3',
        '%(ENV_REDIS_QUEUE)s' => $queue,
        '%(ENV_SUBMISSION_QUEUE)s' => 'submissions',
    ]);
    $command = new WorkCommand($worker, Cache::store());
    $command->setLaravel(app());
    $console = new Application();
    $console->setAutoExit(false);
    $console->add($command);

    expect($console->run(new StringInput('queue:work '.$arguments), new BufferedOutput()))->toBe(0);
})->with(['default', 'custom-fixture'])->with([0, 1]);

it('routes submission storage only when a dedicated queue is configured', function (?string $queue): void {
    config(['queue.submission_queue' => $queue]);

    expect((new StoreFormSubmissionJob(new Form(), []))->queue)->toBe($queue);
})->with([null, 'submissions']);
