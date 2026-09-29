<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\SchedulerService;

class BotCronCommand extends Command
{
    protected $signature = 'bot:cron {--force : Force execution ignoring mailing time} {--dry-run : Run in simulation mode without sending messages}';
    protected $description = 'Run IBMK schedule bot mailing and update checks';

    public function handle(SchedulerService $scheduler): int
    {
        $force = (bool)$this->option('force');
        $dryRun = (bool)$this->option('dry-run');

        if ($dryRun) {
            config(['bot.dry_run' => true]);
        }

        $result = $scheduler->runCron($force);

        $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return empty($result['success']) ? Command::FAILURE : Command::SUCCESS;
    }
}
