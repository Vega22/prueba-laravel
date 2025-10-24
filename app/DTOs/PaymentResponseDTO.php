<?php

namespace App\DTOs;

use App\Enum\PaymentGateway;

class PaymentResponseDTO
{
    public function __construct(
        public readonly bool $success,
        public readonly string $transactionId,
        public readonly ?string $externalTransactionId = null,
        public readonly ?string $status = null,
        public readonly ?string $message = null,
        public readonly ?array $rawResponse = null,
        public readonly ?int $responseTime = null,
        public readonly ?PaymentGateway $gateway = null
    ) {}

    /**
     * Create successful response.
     */
    public static function success(
        string $transactionId,
        ?string $externalTransactionId = null,
        ?string $status = null,
        ?string $message = null,
        ?array $rawResponse = null,
        ?int $responseTime = null,
        ?PaymentGateway $gateway = null
    ): self {
        return new self(
            success: true,
            transactionId: $transactionId,
            externalTransactionId: $externalTransactionId,
            status: $status ?? 'success',
            message: $message,
            rawResponse: $rawResponse,
            responseTime: $responseTime,
            gateway: $gateway
        );
    }

    /**
     * Create failure response.
     */
    public static function failure(
        string $transactionId,
        string $message,
        ?string $status = null,
        ?array $rawResponse = null,
        ?int $responseTime = null,
        ?PaymentGateway $gateway = null
    ): self {
        return new self(
            success: false,
            transactionId: $transactionId,
            externalTransactionId: null,
            status: $status ?? 'failed',
            message: $message,
            rawResponse: $rawResponse,
            responseTime: $responseTime,
            gateway: $gateway
        );
    }

    /**
     * Create from EasyMoney response.
     */
    public static function fromEasyMoneyResponse(
        string $transactionId,
        array $response,
        int $responseTime
    ): self {
        $success = isset($response['status']) && $response['status'] === 'success';
        
        return new self(
            success: $success,
            transactionId: $transactionId,
            externalTransactionId: $response['payment_id'] ?? null,
            status: $response['status'] ?? 'unknown',
            message: $response['message'] ?? null,
            rawResponse: $response,
            responseTime: $responseTime,
            gateway: PaymentGateway::EASY_MONEY
        );
    }

    /**
     * Create from SuperWalletz response.
     */
    public static function fromSuperWalletzResponse(
        string $transactionId,
        array $response,
        int $responseTime
    ): self {
        // SuperWalletz returns a transaction_id when successful
        $success = isset($response['transaction_id']);
        
        return new self(
            success: $success,
            transactionId: $transactionId,
            externalTransactionId: $response['transaction_id'] ?? null,
            status: $response['status'] ?? 'processing',
            message: $response['message'] ?? 'Payment initiated successfully',
            rawResponse: $response,
            responseTime: $responseTime,
            gateway: PaymentGateway::SUPER_WALLETZ
        );
    }

    /**
     * Convert to array.
     */
    public function toArray(): array
    {
        return [
            'success' => $this->success,
            'transaction_id' => $this->transactionId,
            'external_transaction_id' => $this->externalTransactionId,
            'status' => $this->status,
            'message' => $this->message,
            'raw_response' => $this->rawResponse,
            'response_time' => $this->responseTime,
            'gateway' => $this->gateway?->value,
        ];
    }

    /**
     * Check if response indicates a pending status.
     */
    public function isPending(): bool
    {
        return $this->status === 'pending' || $this->status === 'processing';
    }

    /**
     * Get the final status for transaction update.
     */
    public function getFinalStatus(): string
    {
        if ($this->success) {
            return 'success';
        }

        return $this->isPending() ? 'pending' : 'failed';
    }
}