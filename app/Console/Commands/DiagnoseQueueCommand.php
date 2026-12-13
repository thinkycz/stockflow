<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\ParseBankStatementJob;
use App\Jobs\RunAssistantTurnJob;
use Illuminate\Console\Command;
use Thinkycz\LaravelCore\Support\Config;

final class DiagnoseQueueCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'stockflow:queue:diagnose {--worker-timeout=} {--assistant-timeout=}';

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
