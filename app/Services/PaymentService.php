<?php

namespace App\Services;

use App\DTOs\CreateTransactionDTO;
use App\DTOs\PaymentRequestDTO;
use App\DTOs\PaymentResponseDTO;
use App\Enum\PaymentGateway;
use App\Enum\PaymentStatus;
use App\Models\Transaction;
use App\Services\PaymentGateways\PaymentGatewayFactory;
use App\Services\PaymentGateways\PaymentGatewayInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentService
{
    public function __construct(
        private TransactionService $transactionService
    ) {}

    /**
     * Process a payment request.
     */
    public function processPayment(CreateTransactionDTO $createTransactionDTO): PaymentResponseDTO
    {
        return DB::transaction(function () use ($createTransactionDTO) {
            // Step 1: Create transaction
            $transaction = $this->transactionService->createTransaction($createTransactionDTO);

            try {
                // Step 2: Get payment gateway
                $gateway = PaymentGatewayFactory::create($createTransactionDTO->gateway);

                // Step 3: Validate gateway supports currency
                if (!$gateway->supportsCurrency($createTransactionDTO->currency)) {
                    throw new \InvalidArgumentException(
                        "Gateway {$createTransactionDTO->gateway->value} does not support currency {$createTransactionDTO->currency}"
                    );
                }

                // Step 4: Create payment request DTO
                $paymentRequestDTO = PaymentRequestDTO::fromTransaction(
                    gateway: $createTransactionDTO->gateway,
                    amount: $createTransactionDTO->amount,
                    currency: $createTransactionDTO->currency,
                    transactionId: $transaction->transaction_uuid,
                    additionalData: $createTransactionDTO->metadata
                );

                // Step 5: Process payment through gateway
                $paymentResponse = $gateway->processPayment($paymentRequestDTO);

                // Step 6: Update transaction based on response
                $this->updateTransactionFromResponse($transaction, $paymentResponse, $gateway);

                Log::info('Payment processed', [
                    'transaction_id' => $transaction->transaction_uuid,
                    'gateway' => $createTransactionDTO->gateway->value,
                    'success' => $paymentResponse->success,
                    'status' => $paymentResponse->status,
                    'response_time' => $paymentResponse->responseTime,
                ]);

                return $paymentResponse;

            } catch (\Throwable $e) {
                // Mark transaction as failed
                $this->transactionService->markAsFailed($transaction, $e->getMessage());

                Log::error('Payment processing failed', [
                    'transaction_id' => $transaction->transaction_uuid,
                    'gateway' => $createTransactionDTO->gateway->value,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);

                return PaymentResponseDTO::failure(
                    transactionId: $transaction->transaction_uuid,
                    message: $e->getMessage(),
                    gateway: $createTransactionDTO->gateway
                );
            }
        });
    }

    /**
     * Get payment status by transaction UUID.
     */
    public function getPaymentStatus(string $transactionUuid): ?array
    {
        $transaction = $this->transactionService->getTransactionByUuid($transactionUuid);

        if (!$transaction) {
            return null;
        }

        return [
            'transaction_id' => $transaction->transaction_uuid,
            'status' => $transaction->status,
            'amount' => $transaction->amount,
            'currency' => $transaction->currency,
            'gateway' => $transaction->gateway,
            'external_transaction_id' => $transaction->external_transaction_id,
            'created_at' => $transaction->created_at,
            'processed_at' => $transaction->processed_at,
            'failed_at' => $transaction->failed_at,
            'error_message' => $transaction->error_message,
        ];
    }

    /**
     * Retry a failed payment.
     */
    public function retryPayment(string $transactionUuid): PaymentResponseDTO
    {
        $transaction = $this->transactionService->getTransactionByUuid($transactionUuid);

        if (!$transaction) {
            throw new \InvalidArgumentException("Transaction {$transactionUuid} not found");
        }

        if ($transaction->status !== PaymentStatus::FAILED->value) {
            throw new \InvalidArgumentException(
                "Only failed transactions can be retried. Current status: {$transaction->status}"
            );
        }

        // Reset transaction to pending
        $this->transactionService->updateTransactionStatus($transaction, PaymentStatus::PENDING);

        // Create new payment request
        $createTransactionDTO = new CreateTransactionDTO(
            userId: $transaction->user_id,
            amount: $transaction->amount,
            currency: $transaction->currency,
            gateway: PaymentGateway::from($transaction->gateway)
        );

        return $this->processPayment($createTransactionDTO);
    }

    /**
     * Get available payment gateways.
     */
    public function getAvailableGateways(): array
    {
        return array_map(function ($gateway) {
            $gatewayInstance = PaymentGatewayFactory::create($gateway);
            
            return [
                'name' => $gateway->value,
                'label' => $gateway->label(),
                'display_name' => $gateway->displayName(),
                'is_synchronous' => $gatewayInstance->isSynchronous(),
                'supports_webhooks' => $gatewayInstance->supportsWebhooks(),
                'supported_currencies' => $gatewayInstance->getSupportedCurrencies(),
                'accepts_only_integers' => $gateway->acceptsOnlyIntegers(),
            ];
        }, PaymentGateway::cases());
    }

    /**
     * Validate payment request before processing.
     */
    public function validatePaymentRequest(CreateTransactionDTO $dto): array
    {
        $errors = [];

        try {
            $gateway = PaymentGatewayFactory::create($dto->gateway);

            // Check currency support
            if (!$gateway->supportsCurrency($dto->currency)) {
                $errors[] = "Gateway {$dto->gateway->value} does not support currency {$dto->currency}";
            }

            // Check amount constraints for gateways that only accept integers
            if ($dto->gateway->acceptsOnlyIntegers() && $dto->amount != floor($dto->amount * 100) / 100) {
                $errors[] = "Gateway {$dto->gateway->value} only accepts amounts with maximum 2 decimal places";
            }

        } catch (\Throwable $e) {
            $errors[] = "Gateway validation failed: {$e->getMessage()}";
        }

        return $errors;
    }

    /**
     * Update transaction based on gateway response.
     */
    private function updateTransactionFromResponse(
        Transaction $transaction,
        PaymentResponseDTO $response,
        PaymentGatewayInterface $gateway
    ): void {
        if ($response->success) {
            if ($gateway->isSynchronous()) {
                // For synchronous gateways, mark as successful immediately
                $this->transactionService->markAsSuccessful(
                    $transaction,
                    $response->externalTransactionId,
                    $response->rawResponse
                );
            } else {
                // For asynchronous gateways, mark as processing
                $this->transactionService->markAsProcessing($transaction);
            }
        } else {
            // Mark as failed
            $this->transactionService->markAsFailed(
                $transaction,
                $response->message ?? 'Payment failed',
                $response->rawResponse
            );
        }
    }

    /**
     * Get payment statistics for dashboard.
     */
    public function getPaymentStats(?\DateTimeInterface $from = null, ?\DateTimeInterface $to = null): array
    {
        $query = Transaction::query();

        if ($from) {
            $query->where('created_at', '>=', $from);
        }

        if ($to) {
            $query->where('created_at', '<=', $to);
        }

        $stats = $query->selectRaw('
            status,
            gateway,
            COUNT(*) as count,
            SUM(amount) as total_amount,
            AVG(amount) as avg_amount
        ')
        ->groupBy(['status', 'gateway'])
        ->get();

        return [
            'total_transactions' => $stats->sum('count'),
            'total_amount' => $stats->sum('total_amount'),
            'avg_amount' => $stats->avg('avg_amount'),
            'by_status' => $stats->groupBy('status')->map(function ($group) {
                return [
                    'count' => $group->sum('count'),
                    'total_amount' => $group->sum('total_amount'),
                ];
            }),
            'by_gateway' => $stats->groupBy('gateway')->map(function ($group) {
                return [
                    'count' => $group->sum('count'),
                    'total_amount' => $group->sum('total_amount'),
                ];
            }),
        ];
    }
}