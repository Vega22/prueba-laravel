<?php

namespace App\Jobs;

use App\Enum\PaymentGateway;
use App\Models\PaymentWebhook;
use App\Services\WebhookService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessWebhookJob implements ShouldQueue
{
    use Queueable, InteractsWithQueue, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 5;

    /**
     * The maximum number of seconds the job can run.
     */
    public int $timeout = 60;

    /**
     * Delete the job if its models no longer exist.
     */
    public bool $deleteWhenMissingModels = true;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public readonly PaymentGateway $gateway,
        public readonly array $payload,
        public readonly array $headers = [],
        public readonly ?string $signature = null,
        public readonly int $delay = 0
    ) {
        // Set queue based on gateway for load balancing
        $this->onQueue('webhooks');
        
        if ($delay > 0) {
            $this->delay($delay);
        }
    }

    /**
     * Execute the job.
     */
    public function handle(WebhookService $webhookService): void
    {
        Log::info('Processing webhook job started', [
            'gateway' => $this->gateway->value,
            'attempt' => $this->attempts(),
            'has_signature' => !empty($this->signature),
        ]);

        try {
            // Process the webhook
            $webhook = $webhookService->processWebhook(
                $this->gateway,
                $this->payload,
                $this->headers,
                $this->signature
            );

            Log::info('Webhook job completed successfully', [
                'webhook_uuid' => $webhook->webhook_uuid,
                'gateway' => $this->gateway->value,
                'event_type' => $webhook->event_type,
                'is_verified' => $webhook->is_verified,
                'transaction_id' => $webhook->transaction?->transaction_uuid,
            ]);

        } catch (\InvalidArgumentException $e) {
            // Don't retry for validation errors
            Log::warning('Webhook job failed due to validation error', [
                'gateway' => $this->gateway->value,
                'error' => $e->getMessage(),
                'payload' => $this->payload,
            ]);

            $this->fail($e);

        } catch (\Throwable $e) {
            Log::error('Webhook job failed', [
                'gateway' => $this->gateway->value,
                'attempt' => $this->attempts(),
                'error' => $e->getMessage(),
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
        Log::error('Webhook job permanently failed', [
            'gateway' => $this->gateway->value,
            'error' => $exception->getMessage(),
            'attempts' => $this->attempts(),
            'payload' => $this->payload,
        ]);

        // Try to create a failed webhook record for debugging
        $this->createFailedWebhookRecord($exception);
    }

    /**
     * Calculate the number of seconds to wait before retrying the job.
     */
    public function backoff(): array
    {
        // Exponential backoff: 10s, 30s, 60s, 120s, 300s
        return [10, 30, 60, 120, 300];
    }

    /**
     * Determine the time at which the job should timeout.
     */
    public function retryUntil(): \DateTime
    {
        return now()->addHours(2);
    }

    /**
     * Create a failed webhook record for debugging purposes.
     */
    private function createFailedWebhookRecord(\Throwable $exception): void
    {
        try {
            PaymentWebhook::create([
                'gateway' => $this->gateway->value,
                'event_type' => $this->extractEventType(),
                'webhook_id' => $this->extractWebhookId(),
                'payload' => $this->payload,
                'headers' => $this->headers,
                'signature' => $this->signature,
                'is_processed' => false,
                'is_verified' => false,
                'processing_error' => "Job failed: {$exception->getMessage()}",
                'retry_count' => $this->tries,
            ]);

            Log::info('Created failed webhook record for debugging', [
                'gateway' => $this->gateway->value,
                'error' => $exception->getMessage(),
            ]);

        } catch (\Throwable $e) {
            Log::error('Failed to create webhook record', [
                'gateway' => $this->gateway->value,
                'original_error' => $exception->getMessage(),
                'creation_error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Extract event type from payload.
     */
    private function extractEventType(): ?string
    {
        return match($this->gateway) {
            PaymentGateway::SUPER_WALLETZ => $this->payload['event'] ?? 'payment_status_changed',
            PaymentGateway::EASY_MONEY => null,
        };
    }

    /**
     * Extract webhook ID from payload.
     */
    private function extractWebhookId(): ?string
    {
        return match($this->gateway) {
            PaymentGateway::SUPER_WALLETZ => $this->payload['webhook_id'] ?? null,
            PaymentGateway::EASY_MONEY => null,
        };
    }

    /**
     * Get the tags that should be assigned to the job.
     */
    public function tags(): array
    {
        $tags = ['webhook', 'gateway:' . $this->gateway->value];
        
        // Add transaction tag if available
        $transactionId = $this->extractTransactionId();
        if ($transactionId) {
            $tags[] = 'transaction:' . $transactionId;
        }

        return $tags;
    }

    /**
     * Extract transaction ID from payload.
     */
    private function extractTransactionId(): ?string
    {
        return match($this->gateway) {
            PaymentGateway::SUPER_WALLETZ => $this->payload['external_id'] ?? null,
            PaymentGateway::EASY_MONEY => null,
        };
    }

    /**
     * Get unique ID for the job.
     */
    public function uniqueId(): string
    {
        // Create unique ID based on gateway and webhook content
        $webhookId = $this->extractWebhookId();
        $transactionId = $this->extractTransactionId();
        
        $identifier = $webhookId ?? $transactionId ?? md5(json_encode($this->payload));
        
        return "webhook:{$this->gateway->value}:{$identifier}";
    }
}
