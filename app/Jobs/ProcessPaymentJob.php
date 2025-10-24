<?php

namespace App\Jobs;

use App\DTOs\CreateTransactionDTO;
use App\DTOs\PaymentResponseDTO;
use App\Models\Transaction;
use App\Services\PaymentService;
use App\Services\TransactionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessPaymentJob implements ShouldQueue
{
    use Queueable, InteractsWithQueue, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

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
        public readonly int $delay = 0
    ) {
        // Set queue based on gateway type for load balancing
        $this->onQueue('payments');
        
        if ($delay > 0) {
            $this->delay($delay);
        }
    }

    /**
     * Execute the job.
     */
    public function handle(PaymentService $paymentService, TransactionService $transactionService): void
    {
        Log::info('Processing payment job started', [
            'transaction_uuid' => $this->transactionUuid,
            'attempt' => $this->attempts(),
        ]);

        try {
            // Find the transaction
            $transaction = $transactionService->getTransactionByUuid($this->transactionUuid);
            
            if (!$transaction) {
                Log::error('Transaction not found for payment processing', [
                    'transaction_uuid' => $this->transactionUuid,
                ]);
                $this->fail(new \Exception("Transaction {$this->transactionUuid} not found"));
                return;
            }

            // Check if transaction can still be processed
            if (!$transactionService->canProcessTransaction($transaction)) {
                Log::warning('Transaction cannot be processed', [
                    'transaction_uuid' => $this->transactionUuid,
                    'status' => $transaction->status,
                    'created_at' => $transaction->created_at,
                ]);
                return;
            }

            // Create DTO from transaction
            $createTransactionDTO = $this->createDTOFromTransaction($transaction);

            // Process payment
            $paymentResponse = $paymentService->processPayment($createTransactionDTO);

            // Log result
            $this->logPaymentResult($paymentResponse);

            Log::info('Payment job completed successfully', [
                'transaction_uuid' => $this->transactionUuid,
                'success' => $paymentResponse->success,
                'status' => $paymentResponse->status,
                'response_time' => $paymentResponse->responseTime,
            ]);

        } catch (\Throwable $e) {
            Log::error('Payment job failed', [
                'transaction_uuid' => $this->transactionUuid,
                'attempt' => $this->attempts(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            // If this is the last attempt, mark transaction as failed
            if ($this->attempts() >= $this->tries) {
                $this->markTransactionAsFailed($transactionService, $e->getMessage());
            }

            throw $e;
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('Payment job permanently failed', [
            'transaction_uuid' => $this->transactionUuid,
            'error' => $exception->getMessage(),
            'attempts' => $this->attempts(),
        ]);

        // Additional cleanup or notification logic can be added here
        // For example, sending an email notification about the failed payment
    }

    /**
     * Calculate the number of seconds to wait before retrying the job.
     */
    public function backoff(): array
    {
        // Exponential backoff: 30s, 60s, 120s
        return [30, 60, 120];
    }

    /**
     * Determine the time at which the job should timeout.
     */
    public function retryUntil(): \DateTime
    {
        return now()->addMinutes(10);
    }

    /**
     * Create DTO from transaction model.
     */
    private function createDTOFromTransaction(Transaction $transaction): CreateTransactionDTO
    {
        return new CreateTransactionDTO(
            userId: $transaction->user_id,
            amount: $transaction->amount,
            currency: $transaction->currency,
            gateway: \App\Enum\PaymentGateway::from($transaction->gateway)
        );
    }

    /**
     * Log payment processing result.
     */
    private function logPaymentResult(PaymentResponseDTO $paymentResponse): void
    {
        $logLevel = $paymentResponse->success ? 'info' : 'warning';
        
        Log::log($logLevel, 'Payment processing result from job', [
            'transaction_uuid' => $this->transactionUuid,
            'success' => $paymentResponse->success,
            'status' => $paymentResponse->status,
            'message' => $paymentResponse->message,
            'external_transaction_id' => $paymentResponse->externalTransactionId,
            'response_time' => $paymentResponse->responseTime,
            'gateway' => $paymentResponse->gateway?->value,
        ]);
    }

    /**
     * Mark transaction as failed when job fails permanently.
     */
    private function markTransactionAsFailed(TransactionService $transactionService, string $errorMessage): void
    {
        try {
            $transaction = $transactionService->getTransactionByUuid($this->transactionUuid);
            if ($transaction) {
                $transactionService->markAsFailed($transaction, "Job failed: {$errorMessage}");
            }
        } catch (\Throwable $e) {
            Log::error('Failed to mark transaction as failed', [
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
        return ['payment', 'transaction:' . $this->transactionUuid];
    }
}
