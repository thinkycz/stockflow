<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\ParseBankStatementJob;
use App\Jobs\RunAssistantTurnJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Queue;
use Thinkycz\LaravelCore\Support\Config;

final class DiagnoseQueueCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'stockflow:queue:diagnose {--worker-timeout=} {--assistant-timeout=} {--production : Require production MySQL and reachable Redis queues}';

    /**
     * @var string
     */
    protected $description = 'Check configured Redis reservations against job and supervisor timeouts without dispatching work.';

    /**
     * Inspect effective configuration, with supervisor overrides supplied by the operator.
     */
    public function handle(): int
    {
        $config = Config::inject();
        if ($this->option('production') === true) {
            if ($config->assertString('app.env') !== 'production' ||
                $config->assertString('database.default') !== 'mysql' ||
                $config->assertString('queue.default') !== 'redis' ||
                $config->assertString('queue.connections.redis.queue') !== 'default' ||
                $config->assertString('queue.connections.redis.driver') !== 'redis' ||
                $config->assertString('queue.connections.assistant.driver') !== 'redis'
            ) {
                $this->error('Production requires MySQL and Redis for the default and assistant queues.');

                return self::FAILURE;
            }
            foreach (['redis', 'assistant'] as $connection) {
                $this->line($connection . ' queue depth ' . Queue::connection($connection)->size());
            }
        }
        $provider = $config->assertInt('ai.assistant.timeout_seconds');
        $valid = $provider > 0 && $provider < RunAssistantTurnJob::TIMEOUT;
        if (!$valid) {
            $this->error('Set AI_ASSISTANT_TIMEOUT_SECONDS below the assistant job timeout and above zero.');
        }
        foreach ([
            ['redis', 'worker-timeout', 'worker_timeout', ParseBankStatementJob::TIMEOUT],
            ['assistant', 'assistant-timeout', 'assistant_worker_timeout', RunAssistantTurnJob::TIMEOUT],
        ] as [$name,$option,$key,$job]) {
            $worker = \filter_var($this->option($option) ?? $config->assertInt('queue.' . $key), \FILTER_VALIDATE_INT);
            $reservation = $config->assertInt('queue.connections.' . $name . '.retry_after');
            $this->line($name . ' worker ' . (int) $worker . 's, job ' . $job . 's, reservation ' . $reservation . 's');
            if ($worker === false || $worker < 1 || $reservation < \max($worker, $job) + 30) {
                $valid = false;
                $this->error('Use a positive timeout and reserve ' . $name . ' for at least 30 seconds longer than both timeouts.');
            }
        }

        return $valid ? self::SUCCESS : self::FAILURE;
    }
}
