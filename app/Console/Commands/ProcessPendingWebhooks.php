<?php

namespace App\Console\Commands;

use App\Jobs\ProcessWebhookJob;
use App\Services\WebhookService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ProcessPendingWebhooks extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'webhooks:process-pending 
                            {--limit=50 : Maximum number of webhooks to process}
                            {--force : Force processing even if recently processed}';

    /**
     * The console command description.
     */
    protected $description = 'Process pending webhooks that failed to process initially';

    /**
     * Execute the console command.
     */
    public function handle(WebhookService $webhookService): int
    {
        $limit = (int) $this->option('limit');
        $force = $this->option('force');

        $this->info("Processing pending webhooks (limit: {$limit})...");

        try {
            $pendingWebhooks = $webhookService->getPendingWebhooks($limit);

            if ($pendingWebhooks->isEmpty()) {
                $this->info('No pending webhooks found.');
                return self::SUCCESS;
            }

            $this->info("Found {$pendingWebhooks->count()} pending webhooks.");

            $processed = 0;
            $skipped = 0;
            $failed = 0;

            foreach ($pendingWebhooks as $webhook) {
                try {
                    // Check if webhook should be retried
                    if (!$force && !$webhook->canRetry()) {
                        $this->warn("Skipping webhook {$webhook->webhook_uuid} - max retries exceeded");
                        $skipped++;
                        continue;
                    }

                    // Dispatch job to retry webhook
                    ProcessWebhookJob::dispatch(
                        \App\Enum\PaymentGateway::from($webhook->gateway),
                        $webhook->payload,
                        $webhook->headers ?? [],
                        $webhook->signature
                    )->delay(now()->addSeconds($processed * 5)); // Stagger jobs

                    $this->line("Queued webhook {$webhook->webhook_uuid} for processing");
                    $processed++;

                } catch (\Throwable $e) {
                    $this->error("Failed to queue webhook {$webhook->webhook_uuid}: {$e->getMessage()}");
                    $failed++;
                }
            }

            // Summary
            $this->newLine();
            $this->info("Processing summary:");
            $this->line("  Queued for processing: {$processed}");
            $this->line("  Skipped: {$skipped}");
            $this->line("  Failed to queue: {$failed}");

            if ($processed > 0) {
                $this->info("Successfully queued {$processed} webhooks for processing.");
            }

            Log::info('Pending webhooks processing completed', [
                'processed' => $processed,
                'skipped' => $skipped,
                'failed' => $failed,
                'limit' => $limit,
                'force' => $force,
            ]);

            return self::SUCCESS;

        } catch (\Throwable $e) {
            $this->error("Error processing pending webhooks: {$e->getMessage()}");
            
            Log::error('Pending webhooks processing failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return self::FAILURE;
        }
    }
}
