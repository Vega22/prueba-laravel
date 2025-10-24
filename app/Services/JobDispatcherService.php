<?php

namespace App\Services;

use App\DTOs\CreateTransactionDTO;
use App\Enum\PaymentGateway;
use App\Jobs\ProcessPaymentJob;
use App\Jobs\ProcessWebhookJob;
use App\Jobs\RetryFailedPaymentJob;
use App\Models\Transaction;
use Illuminate\Support\Facades\Log;

class JobDispatcherService
{
    /**
     * Dispatch a payment processing job.
     */
    public function dispatchPaymentJob(string $transactionUuid, int $delay = 0): void
    {
        ProcessPaymentJob::dispatch($transactionUuid, $delay)
            ->onQueue(config('payments.jobs.payment_queue', 'payments'));

        Log::info('Payment job dispatched', [
            'transaction_uuid' => $transactionUuid,
            'delay' => $delay,
            'queue' => config('payments.jobs.payment_queue', 'payments'),
        ]);
    }

    /**
     * Dispatch a webhook processing job.
     */
    public function dispatchWebhookJob(
        PaymentGateway $gateway,
        array $payload,
        array $headers = [],
        ?string $signature = null,
        int $delay = 0
    ): void {
        ProcessWebhookJob::dispatch($gateway, $payload, $headers, $signature, $delay)
            ->onQueue(config('payments.jobs.webhook_queue', 'webhooks'));

        Log::info('Webhook job dispatched', [
            'gateway' => $gateway->value,
            'delay' => $delay,
            'queue' => config('payments.jobs.webhook_queue', 'webhooks'),
            'has_signature' => !empty($signature),
        ]);
    }

    /**
     * Dispatch a retry payment job.
     */
    public function dispatchRetryJob(
        string $transactionUuid,
        string $reason = 'manual_retry',
        int $delay = 0
    ): void {
        RetryFailedPaymentJob::dispatch($transactionUuid, $reason, $delay)
            ->onQueue(config('payments.jobs.retry_queue', 'retries'));

        Log::info('Retry job dispatched', [
            'transaction_uuid' => $transactionUuid,
            'reason' => $reason,
            'delay' => $delay,
            'queue' => config('payments.jobs.retry_queue', 'retries'),
        ]);
    }

    /**
     * Dispatch payment job with async processing for specific gateways.
     */
    public function dispatchAsyncPaymentIfNeeded(CreateTransactionDTO $dto, Transaction $transaction): bool
    {
        // Only dispatch async job for asynchronous gateways
        if ($dto->gateway->isAsynchronous()) {
            $this->dispatchPaymentJob($transaction->transaction_uuid);
            return true;
        }

        return false;
    }

    /**
     * Dispatch multiple retry jobs with staggered delays.
     */
    public function dispatchBatchRetryJobs(array $transactionUuids, string $reason = 'batch_retry'): void
    {
        foreach ($transactionUuids as $index => $transactionUuid) {
            $delay = $index * 30; // 30 seconds between each job
            $this->dispatchRetryJob($transactionUuid, $reason, $delay);
        }

        Log::info('Batch retry jobs dispatched', [
            'count' => count($transactionUuids),
            'reason' => $reason,
        ]);
    }

    /**
     * Dispatch scheduled jobs for failed transactions.
     */
    public function dispatchScheduledRetries(int $olderThanMinutes = 60): int
    {
        $transactions = Transaction::where('status', 'failed')
            ->where('failed_at', '<', now()->subMinutes($olderThanMinutes))
            ->where('failed_at', '>', now()->subHours(24))
            ->limit(50)
            ->get();

        $count = 0;
        foreach ($transactions as $index => $transaction) {
            // Check if transaction is eligible for retry
            if ($this->isEligibleForRetry($transaction)) {
                $delay = $index * 60; // 1 minute between each retry
                $this->dispatchRetryJob(
                    $transaction->transaction_uuid,
                    'scheduled_retry',
                    $delay
                );
                $count++;
            }
        }

        Log::info('Scheduled retry jobs dispatched', [
            'count' => $count,
            'older_than_minutes' => $olderThanMinutes,
        ]);

        return $count;
    }

    /**
     * Check if transaction is eligible for retry.
     */
    private function isEligibleForRetry(Transaction $transaction): bool
    {
        $maxRetries = config('payments.transaction.max_retry_attempts', 3);
        $retryCount = $transaction->paymentRequests()->count();

        return $retryCount < $maxRetries;
    }

    /**
     * Get job statistics.
     */
    public function getJobStats(): array
    {
        // This would require additional tracking or integration with Laravel Horizon
        // For now, return basic structure
        return [
            'queues' => [
                'payments' => $this->getQueueStats('payments'),
                'webhooks' => $this->getQueueStats('webhooks'),
                'retries' => $this->getQueueStats('retries'),
            ],
            'failed_jobs_count' => $this->getFailedJobsCount(),
        ];
    }

    /**
     * Get statistics for a specific queue.
     */
    private function getQueueStats(string $queueName): array
    {
        // Basic implementation - could be enhanced with Redis integration
        return [
            'queue' => $queueName,
            'pending' => 0, // Would need Redis integration to get actual count
            'processing' => 0,
            'completed_today' => 0,
        ];
    }

    /**
     * Get count of failed jobs.
     */
    private function getFailedJobsCount(): int
    {
        try {
            return \DB::table('failed_jobs')->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Clear failed jobs for a specific queue or job type.
     */
    public function clearFailedJobs(?string $queue = null, ?string $jobType = null): int
    {
        $query = \DB::table('failed_jobs');

        if ($queue) {
            $query->where('queue', $queue);
        }

        if ($jobType) {
            $query->where('payload', 'like', "%{$jobType}%");
        }

        $count = $query->count();
        $query->delete();

        Log::info('Failed jobs cleared', [
            'count' => $count,
            'queue' => $queue,
            'job_type' => $jobType,
        ]);

        return $count;
    }
}