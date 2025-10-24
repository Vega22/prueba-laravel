<?php

namespace App\Jobs;

use App\Enum\PaymentStatus;
use App\Models\Transaction;
use App\Services\PaymentService;
use App\Services\TransactionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RetryFailedPaymentJob implements ShouldQueue
{
    use Queueable, InteractsWithQueue, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 2;

    /**
     * The maximum number of seconds the job can run.
     */
    public int $timeout = 120;

    /**
     * Delete the job if its models no longer exist.
     */
    public bool $deleteWhenMissingModels = true;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public readonly string $transactionUuid,
        public readonly string $reason = 'manual_retry',
        public readonly int $delay = 0
    ) {
        // Set queue for retry jobs
        $this->onQueue('retries');
        
        if ($delay > 0) {
            $this->delay($delay);
        }
    }

    /**
     * Execute the job.
     */
    public function handle(PaymentService $paymentService, TransactionService $transactionService): void
    {
        Log::info('Retry payment job started', [
            'transaction_uuid' => $this->transactionUuid,
            'reason' => $this->reason,
            'attempt' => $this->attempts(),
        ]);

        try {
            // Find the transaction
            $transaction = $transactionService->getTransactionByUuid($this->transactionUuid);
            
            if (!$transaction) {
                Log::error('Transaction not found for retry', [
                    'transaction_uuid' => $this->transactionUuid,
                ]);
                $this->fail(new \Exception("Transaction {$this->transactionUuid} not found"));
                return;
            }

            // Validate transaction can be retried
            if (!$this->canRetryTransaction($transaction)) {
                Log::warning('Transaction cannot be retried', [
                    'transaction_uuid' => $this->transactionUuid,
                    'status' => $transaction->status,
                    'created_at' => $transaction->created_at,
                ]);
                return;
            }

            // Check maximum retry attempts
            if ($this->hasExceededMaxRetries($transaction)) {
                Log::warning('Transaction has exceeded maximum retry attempts', [
                    'transaction_uuid' => $this->transactionUuid,
                    'reason' => $this->reason,
                ]);
                return;
            }

            // Reset transaction to pending
            $transactionService->updateTransactionStatus($transaction, PaymentStatus::PENDING);

            // Retry the payment
            $paymentResponse = $paymentService->retryPayment($this->transactionUuid);

            Log::info('Payment retry completed', [
                'transaction_uuid' => $this->transactionUuid,
                'success' => $paymentResponse->success,
                'status' => $paymentResponse->status,
                'response_time' => $paymentResponse->responseTime,
                'reason' => $this->reason,
            ]);

        } catch (\InvalidArgumentException $e) {
            // Don't retry for validation errors
            Log::warning('Retry payment job failed due to validation error', [
                'transaction_uuid' => $this->transactionUuid,
                'error' => $e->getMessage(),
                'reason' => $this->reason,
            ]);

            $this->fail($e);

        } catch (\Throwable $e) {
            Log::error('Retry payment job failed', [
                'transaction_uuid' => $this->transactionUuid,
                'attempt' => $this->attempts(),
                'error' => $e->getMessage(),
                'reason' => $this->reason,
                'trace' => $e->getTraceAsString(),
            ]);

            throw $e;
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('Retry payment job permanently failed', [
            'transaction_uuid' => $this->transactionUuid,
            'error' => $exception->getMessage(),
            'attempts' => $this->attempts(),
            'reason' => $this->reason,
        ]);

        // Mark transaction with retry failure information
        $this->markRetryAsFailed($exception);
    }

    /**
     * Calculate the number of seconds to wait before retrying the job.
     */
    public function backoff(): array
    {
        // Longer backoff for retries: 2 minutes, 5 minutes
        return [120, 300];
    }

    /**
     * Determine the time at which the job should timeout.
     */
    public function retryUntil(): \DateTime
    {
        return now()->addHours(1);
    }

    /**
     * Check if transaction can be retried.
     */
    private function canRetryTransaction(Transaction $transaction): bool
    {
        // Only failed transactions can be retried
        if ($transaction->status !== PaymentStatus::FAILED->value) {
            return false;
        }

        // Check if transaction is not too old (e.g., within 24 hours)
        $maxRetryAge = config('payments.transaction.max_retry_age_hours', 24);
        $createdAt = $transaction->created_at;
        
        return $createdAt->diffInHours(now()) < $maxRetryAge;
    }

    /**
     * Check if transaction has exceeded maximum retry attempts.
     */
    private function hasExceededMaxRetries(Transaction $transaction): bool
    {
        $maxRetries = config('payments.transaction.max_retry_attempts', 3);
        
        // Count previous retry attempts by checking gateway responses or other indicators
        $retryCount = $this->getRetryCount($transaction);
        
        return $retryCount >= $maxRetries;
    }

    /**
     * Get retry count for transaction.
     */
    private function getRetryCount(Transaction $transaction): int
    {
        // Count payment requests as proxy for retry attempts
        return $transaction->paymentRequests()
            ->where('created_at', '>', $transaction->created_at)
            ->count();
    }

    /**
     * Mark retry as failed with additional information.
     */
    private function markRetryAsFailed(\Throwable $exception): void
    {
        try {
            $transaction = Transaction::where('transaction_uuid', $this->transactionUuid)->first();
            
            if ($transaction) {
                $errorMessage = "Retry failed ({$this->reason}): {$exception->getMessage()}";
                
                $transaction->update([
                    'error_message' => $errorMessage,
                    'failed_at' => now(),
                ]);

                Log::info('Marked retry as failed', [
                    'transaction_uuid' => $this->transactionUuid,
                    'reason' => $this->reason,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Failed to mark retry as failed', [
                'transaction_uuid' => $this->transactionUuid,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Get the tags that should be assigned to the job.
     */
    public function tags(): array
    {
        return [
            'retry',
            'payment',
            'transaction:' . $this->transactionUuid,
            'reason:' . $this->reason,
        ];
    }

    /**
     * Create a retry job for multiple transactions.
     */
    public static function retryMultipleTransactions(array $transactionUuids, string $reason = 'batch_retry'): void
    {
        foreach ($transactionUuids as $index => $transactionUuid) {
            // Stagger the jobs to avoid overwhelming the system
            $delay = $index * 30; // 30 seconds between each retry
            
            static::dispatch($transactionUuid, $reason, $delay);
        }

        Log::info('Scheduled multiple payment retries', [
            'count' => count($transactionUuids),
            'reason' => $reason,
        ]);
    }

    /**
     * Create retry jobs for failed transactions older than specified minutes.
     */
    public static function retryOldFailedTransactions(int $olderThanMinutes = 60): void
    {
        $transactions = Transaction::where('status', PaymentStatus::FAILED->value)
            ->where('failed_at', '<', now()->subMinutes($olderThanMinutes))
            ->where('failed_at', '>', now()->subHours(24)) // Not older than 24 hours
            ->limit(50) // Process in batches
            ->get();

        $transactionUuids = $transactions->pluck('transaction_uuid')->toArray();
        
        if (!empty($transactionUuids)) {
            static::retryMultipleTransactions($transactionUuids, 'scheduled_retry');
        }

        Log::info('Scheduled retry for old failed transactions', [
            'count' => count($transactionUuids),
            'older_than_minutes' => $olderThanMinutes,
        ]);
    }
}
