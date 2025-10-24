<?php

namespace App\Services;

use App\Enum\PaymentGateway;
use App\Enum\PaymentStatus;
use App\Models\PaymentWebhook;
use App\Models\Transaction;
use App\Services\PaymentGateways\PaymentGatewayFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WebhookService
{
    public function __construct(
        private TransactionService $transactionService
    ) {}

    /**
     * Process incoming webhook.
     */
    public function processWebhook(
        PaymentGateway $gateway,
        array $payload,
        array $headers = [],
        ?string $signature = null
    ): PaymentWebhook {
        return DB::transaction(function () use ($gateway, $payload, $headers, $signature) {
            // Step 1: Create webhook record
            $webhook = $this->createWebhookRecord($gateway, $payload, $headers);

            try {
                // Step 2: Validate webhook signature
                if ($signature && !$this->validateWebhookSignature($gateway, $payload, $signature)) {
                    throw new \InvalidArgumentException('Invalid webhook signature');
                }

                if ($signature) {
                    $webhook->markAsVerified($signature);
                }

                // Step 3: Extract transaction information
                $transactionInfo = $this->extractTransactionInfo($gateway, $payload);
                
                if (!$transactionInfo) {
                    throw new \InvalidArgumentException('Could not extract transaction information from webhook');
                }

                // Step 4: Find transaction
                $transaction = $this->findTransaction($transactionInfo);
                
                if (!$transaction) {
                    throw new \InvalidArgumentException("Transaction {$transactionInfo['transaction_id']} not found");
                }

                // Step 5: Update webhook with transaction reference
                $webhook->update(['transaction_id' => $transaction->id]);

                // Step 6: Process webhook based on event type
                $this->processWebhookEvent($webhook, $transaction, $transactionInfo);

                // Step 7: Mark webhook as processed
                $webhook->markAsProcessed();

                Log::info('Webhook processed successfully', [
                    'webhook_id' => $webhook->webhook_uuid,
                    'gateway' => $gateway->value,
                    'event_type' => $webhook->event_type,
                    'transaction_id' => $transaction->transaction_uuid,
                ]);

                return $webhook;

            } catch (\Throwable $e) {
                // Mark webhook as failed
                $webhook->markAsFailed($e->getMessage());

                Log::error('Webhook processing failed', [
                    'webhook_id' => $webhook->webhook_uuid,
                    'gateway' => $gateway->value,
                    'error' => $e->getMessage(),
                    'payload' => $payload,
                ]);

                throw $e;
            }
        });
    }

    /**
     * Retry failed webhook processing.
     */
    public function retryWebhook(PaymentWebhook $webhook): void
    {
        if ($webhook->is_processed) {
            throw new \InvalidArgumentException('Webhook is already processed');
        }

        $maxRetries = config('payments.webhooks.max_retry_attempts', 5);
        
        if (!$webhook->canRetry($maxRetries)) {
            throw new \InvalidArgumentException('Webhook has exceeded maximum retry attempts');
        }

        $gateway = PaymentGateway::from($webhook->gateway);
        
        $this->processWebhook(
            $gateway,
            $webhook->payload,
            $webhook->headers ?? [],
            $webhook->signature
        );
    }

    /**
     * Get pending webhooks for retry.
     */
    public function getPendingWebhooks(int $limit = 100): \Illuminate\Database\Eloquent\Collection
    {
        $retryDelaySeconds = config('payments.webhooks.retry_delay_seconds', 60);
        
        return PaymentWebhook::unprocessed()
            ->where('retry_count', '<', config('payments.webhooks.max_retry_attempts', 5))
            ->where('created_at', '<', now()->subSeconds($retryDelaySeconds))
            ->orderBy('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Create webhook record in database.
     */
    private function createWebhookRecord(
        PaymentGateway $gateway,
        array $payload,
        array $headers
    ): PaymentWebhook {
        return PaymentWebhook::create([
            'gateway' => $gateway->value,
            'event_type' => $this->extractEventType($gateway, $payload),
            'webhook_id' => $this->extractWebhookId($gateway, $payload),
            'payload' => $payload,
            'headers' => $headers,
        ]);
    }

    /**
     * Validate webhook signature.
     */
    private function validateWebhookSignature(
        PaymentGateway $gateway,
        array $payload,
        string $signature
    ): bool {
        try {
            $gatewayInstance = PaymentGatewayFactory::create($gateway);
            return $gatewayInstance->validateWebhookSignature($payload, $signature);
        } catch (\Throwable $e) {
            Log::warning('Webhook signature validation failed', [
                'gateway' => $gateway->value,
                'error' => $e->getMessage(),
            ]);
            
            return false;
        }
    }

    /**
     * Extract transaction information from webhook payload.
     */
    private function extractTransactionInfo(PaymentGateway $gateway, array $payload): ?array
    {
        return match($gateway) {
            PaymentGateway::SUPER_WALLETZ => $this->extractSuperWalletzTransactionInfo($payload),
            PaymentGateway::EASY_MONEY => null, // EasyMoney doesn't support webhooks
        };
    }

    /**
     * Extract transaction info from SuperWalletz webhook.
     */
    private function extractSuperWalletzTransactionInfo(array $payload): ?array
    {
        if (!isset($payload['external_id']) || !isset($payload['status'])) {
            return null;
        }

        return [
            'transaction_id' => $payload['external_id'],
            'external_transaction_id' => $payload['payment_id'] ?? null,
            'status' => $payload['status'],
            'message' => $payload['message'] ?? null,
        ];
    }

    /**
     * Extract event type from webhook payload.
     */
    private function extractEventType(PaymentGateway $gateway, array $payload): ?string
    {
        return match($gateway) {
            PaymentGateway::SUPER_WALLETZ => $payload['event'] ?? 'payment_status_changed',
            PaymentGateway::EASY_MONEY => null,
        };
    }

    /**
     * Extract webhook ID from payload.
     */
    private function extractWebhookId(PaymentGateway $gateway, array $payload): ?string
    {
        return match($gateway) {
            PaymentGateway::SUPER_WALLETZ => $payload['webhook_id'] ?? null,
            PaymentGateway::EASY_MONEY => null,
        };
    }

    /**
     * Find transaction by extracted information.
     */
    private function findTransaction(array $transactionInfo): ?Transaction
    {
        return Transaction::where('transaction_uuid', $transactionInfo['transaction_id'])->first();
    }

    /**
     * Process webhook event and update transaction.
     */
    private function processWebhookEvent(
        PaymentWebhook $webhook,
        Transaction $transaction,
        array $transactionInfo
    ): void {
        $status = $this->mapWebhookStatusToPaymentStatus($webhook->gateway, $transactionInfo['status']);
        
        if (!$status) {
            Log::warning('Unknown webhook status received', [
                'webhook_id' => $webhook->webhook_uuid,
                'gateway' => $webhook->gateway,
                'status' => $transactionInfo['status'],
            ]);
            return;
        }

        // Only update if status has changed
        if ($transaction->status !== $status->value) {
            $this->transactionService->updateTransactionStatus(
                $transaction,
                $status,
                $transactionInfo['external_transaction_id'] ?? null,
                $webhook->payload,
                $transactionInfo['message'] ?? null
            );

            Log::info('Transaction status updated via webhook', [
                'transaction_id' => $transaction->transaction_uuid,
                'old_status' => $transaction->status,
                'new_status' => $status->value,
                'webhook_id' => $webhook->webhook_uuid,
            ]);
        }
    }

    /**
     * Map gateway-specific status to PaymentStatus enum.
     */
    private function mapWebhookStatusToPaymentStatus(string $gateway, string $status): ?PaymentStatus
    {
        return match($gateway) {
            PaymentGateway::SUPER_WALLETZ->value => match(strtolower($status)) {
                'success', 'completed' => PaymentStatus::SUCCESS,
                'failed', 'error' => PaymentStatus::FAILED,
                'pending', 'processing' => PaymentStatus::PROCESSING,
                'cancelled' => PaymentStatus::CANCELLED,
                default => null,
            },
            default => null,
        };
    }

    /**
     * Get webhook statistics.
     */
    public function getWebhookStats(?\DateTimeInterface $from = null, ?\DateTimeInterface $to = null): array
    {
        $query = PaymentWebhook::query();

        if ($from) {
            $query->where('created_at', '>=', $from);
        }

        if ($to) {
            $query->where('created_at', '<=', $to);
        }

        $stats = $query->selectRaw('
            gateway,
            event_type,
            is_processed,
            is_verified,
            COUNT(*) as count,
            AVG(retry_count) as avg_retry_count
        ')
        ->groupBy(['gateway', 'event_type', 'is_processed', 'is_verified'])
        ->get();

        return [
            'total_webhooks' => $stats->sum('count'),
            'processed_webhooks' => $stats->where('is_processed', true)->sum('count'),
            'verified_webhooks' => $stats->where('is_verified', true)->sum('count'),
            'avg_retry_count' => $stats->avg('avg_retry_count'),
            'by_gateway' => $stats->groupBy('gateway')->map(function ($group) {
                return [
                    'count' => $group->sum('count'),
                    'processed' => $group->where('is_processed', true)->sum('count'),
                ];
            }),
        ];
    }
}