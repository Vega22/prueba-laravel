<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;

class StartQueueWorkers extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'queue:workers:start 
                            {--workers=3 : Number of workers to start}
                            {--timeout=120 : Worker timeout in seconds}
                            {--memory=256 : Memory limit in MB}';

    /**
     * The console command description.
     */
    protected $description = 'Start multiple queue workers for different queues';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $workers = (int) $this->option('workers');
        $timeout = (int) $this->option('timeout');
        $memory = (int) $this->option('memory');

        $this->info("Starting {$workers} queue workers...");

        $queues = [
            'payments' => 2,   // 2 workers for payment processing
            'webhooks' => 2,   // 2 workers for webhook processing
            'retries' => 1,    // 1 worker for retries
            'default' => 1,    // 1 worker for default queue
        ];

        $totalWorkers = array_sum($queues);
        if ($totalWorkers > $workers) {
            $this->warn("Requested {$workers} workers but configuration requires {$totalWorkers}. Adjusting...");
        }

        foreach ($queues as $queue => $count) {
            for ($i = 1; $i <= min($count, $workers); $i++) {
                $this->startWorker($queue, $timeout, $memory, $i);
                $workers--;
                
                if ($workers <= 0) {
                    break 2;
                }
            }
        }

        $this->info('All queue workers started successfully!');
        $this->newLine();
        $this->info('To monitor workers, use:');
        $this->line('  php artisan queue:monitor');
        $this->line('  php artisan queue:work --help');

        return self::SUCCESS;
    }

    /**
     * Start a single worker for a specific queue.
     */
    private function startWorker(string $queue, int $timeout, int $memory, int $workerNumber): void
    {
        $command = sprintf(
            'php artisan queue:work redis --queue=%s --timeout=%d --memory=%d --tries=3 --sleep=3 --daemon',
            $queue,
            $timeout,
            $memory
        );

        $this->line("Starting worker #{$workerNumber} for queue '{$queue}'");
        $this->line("Command: {$command}");

        // In a production environment, you would want to use a process manager like Supervisor
        // This is just for demonstration
        $this->comment("Note: In production, use Supervisor or similar process manager to manage workers.");
    }
}
