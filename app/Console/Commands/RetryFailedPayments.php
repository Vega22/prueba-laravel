<?php

namespace App\Console\Commands;

use App\Jobs\RetryFailedPaymentJob;
use App\Services\TransactionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RetryFailedPayments extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'payments:retry-failed 
                            {--older-than=60 : Retry payments failed more than X minutes ago}
                            {--limit=50 : Maximum number of payments to retry}
                            {--transaction= : Retry specific transaction by UUID}
                            {--force : Force retry even if max attempts reached}';

    /**
     * The console command description.
     */
    protected $description = 'Retry failed payment transactions';

    /**
     * Execute the console command.
     */
    public function handle(TransactionService $transactionService): int
    {
        $olderThan = (int) $this->option('older-than');
        $limit = (int) $this->option('limit');
        $transactionUuid = $this->option('transaction');
        $force = $this->option('force');

        try {
            if ($transactionUuid) {
                return $this->retrySpecificTransaction($transactionUuid, $force);
            }

            return $this->retryFailedTransactions($transactionService, $olderThan, $limit, $force);

        } catch (\Throwable $e) {
            $this->error("Error retrying failed payments: {$e->getMessage()}");
            
            Log::error('Failed payments retry command failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return self::FAILURE;
        }
    }

    /**
     * Retry a specific transaction.
     */
    private function retrySpecificTransaction(string $transactionUuid, bool $force): int
    {
        $this->info("Retrying specific transaction: {$transactionUuid}");

        try {
            RetryFailedPaymentJob::dispatch($transactionUuid, 'manual_command_retry');
            
            $this->info("Successfully queued transaction {$transactionUuid} for retry.");
            
            Log::info('Manual transaction retry queued', [
                'transaction_uuid' => $transactionUuid,
                'force' => $force,
            ]);

            return self::SUCCESS;

        } catch (\Throwable $e) {
            $this->error("Failed to queue transaction for retry: {$e->getMessage()}");
            return self::FAILURE;
        }
    }

    /**
     * Retry multiple failed transactions.
     */
    private function retryFailedTransactions(
        TransactionService $transactionService,
        int $olderThan,
        int $limit,
        bool $force
    ): int {
        $this->info("Finding failed transactions older than {$olderThan} minutes (limit: {$limit})...");

        $failedTransactions = $transactionService->getPendingTransactionsOlderThan($olderThan);
        
        // Filter to only failed transactions
        $failedTransactions = $failedTransactions->filter(function ($transaction) {
            return $transaction->status === 'failed';
        });

        if ($failedTransactions->isEmpty()) {
            $this->info('No failed transactions found matching criteria.');
            return self::SUCCESS;
        }

        // Limit results
        $failedTransactions = $failedTransactions->take($limit);

        $this->info("Found {$failedTransactions->count()} failed transactions to retry.");

        if (!$this->confirm('Do you want to proceed with retrying these transactions?')) {
            $this->info('Operation cancelled.');
            return self::SUCCESS;
        }

        $processed = 0;
        $failed = 0;

        foreach ($failedTransactions as $transaction) {
            try {
                // Check retry eligibility
                if (!$force && !$this->canRetryTransaction($transaction)) {
                    $this->warn("Skipping transaction {$transaction->transaction_uuid} - not eligible for retry");
                    continue;
                }

                // Queue retry job with staggered delay
                RetryFailedPaymentJob::dispatch(
                    $transaction->transaction_uuid,
                    'scheduled_command_retry',
                    $processed * 30 // 30 seconds between each retry
                );

                $this->line("Queued transaction {$transaction->transaction_uuid} for retry");
                $processed++;

            } catch (\Throwable $e) {
                $this->error("Failed to queue transaction {$transaction->transaction_uuid}: {$e->getMessage()}");
                $failed++;
            }
        }

        // Summary
        $this->newLine();
        $this->info("Retry summary:");
        $this->line("  Queued for retry: {$processed}");
        $this->line("  Failed to queue: {$failed}");

        if ($processed > 0) {
            $this->info("Successfully queued {$processed} transactions for retry.");
        }

        Log::info('Failed payments retry completed', [
            'processed' => $processed,
            'failed' => $failed,
            'older_than' => $olderThan,
            'limit' => $limit,
            'force' => $force,
        ]);

        return self::SUCCESS;
    }

    /**
     * Check if transaction can be retried.
     */
    private function canRetryTransaction($transaction): bool
    {
        // Check if transaction is not too old (within 24 hours)
        $maxAge = 24; // hours
        if ($transaction->created_at->diffInHours(now()) > $maxAge) {
            return false;
        }

        // Check retry count
        $maxRetries = config('payments.transaction.max_retry_attempts', 3);
        $retryCount = $transaction->paymentRequests()->count();
        
        return $retryCount < $maxRetries;
    }
}
