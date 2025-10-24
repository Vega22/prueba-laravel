<?php

namespace App\DTOs;

use App\Enum\PaymentGateway;

class PaymentRequestDTO
{
    public function __construct(
        public readonly PaymentGateway $gateway,
        public readonly float $amount,
        public readonly string $currency,
        public readonly string $transactionId,
        public readonly ?array $additionalData = null
    ) {
        $this->validate();
    }

    /**
     * Create from transaction data.
     */
    public static function fromTransaction(
        PaymentGateway $gateway,
        float $amount,
        string $currency,
        string $transactionId,
        ?array $additionalData = null
    ): self {
        return new self(
            gateway: $gateway,
            amount: $amount,
            currency: $currency,
            transactionId: $transactionId,
            additionalData: $additionalData
        );
    }

    /**
     * Get payload for the specific gateway.
     */
    public function getGatewayPayload(): array
    {
        $basePayload = [
            'amount' => $this->getFormattedAmount(),
            'currency' => $this->currency,
            'transaction_id' => $this->transactionId,
        ];

        return match($this->gateway) {
            PaymentGateway::EASY_MONEY => $this->getEasyMoneyPayload($basePayload),
            PaymentGateway::SUPER_WALLETZ => $this->getSuperWalletzPayload($basePayload),
        };
    }

    /**
     * Get amount formatted for the gateway.
     */
    private function getFormattedAmount(): int|float
    {
        if ($this->gateway->acceptsOnlyIntegers()) {
            return (int) round($this->amount * 100); // Convert to cents
        }

        return $this->amount;
    }

    /**
     * Get EasyMoney specific payload.
     */
    private function getEasyMoneyPayload(array $basePayload): array
    {
        return array_merge($basePayload, [
            'reference' => $this->transactionId,
        ], $this->additionalData ?? []);
    }

    /**
     * Get SuperWalletz specific payload.
     */
    private function getSuperWalletzPayload(array $basePayload): array
    {
        return array_merge($basePayload, [
            'external_id' => $this->transactionId,
            'callback_url' => config('app.url') . '/api/webhooks/super-walletz',
        ], $this->additionalData ?? []);
    }

    /**
     * Validate the DTO data.
     */
    private function validate(): void
    {
        if ($this->amount <= 0) {
            throw new \InvalidArgumentException('Amount must be greater than 0');
        }

        if (!$this->gateway->supportsCurrency($this->currency)) {
            throw new \InvalidArgumentException(
                "Currency {$this->currency} is not supported by gateway {$this->gateway->value}"
            );
        }

        if (empty($this->transactionId)) {
            throw new \InvalidArgumentException('Transaction ID cannot be empty');
        }
    }
}