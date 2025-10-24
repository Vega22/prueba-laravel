<?php

namespace App\DTOs;

use App\Enum\PaymentGateway;

class CreateTransactionDTO
{
    public function __construct(
        public readonly int $userId,
        public readonly float $amount,
        public readonly PaymentGateway $gateway,
        public readonly string $currency = 'USD',
        public readonly ?array $metadata = null
    ) {
        $this->validate();
    }

    /**
     * Create from array.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            userId: $data['user_id'],
            amount: $data['amount'],
            currency: $data['currency'] ?? 'USD',
            gateway: PaymentGateway::from($data['gateway']),
            metadata: $data['metadata'] ?? null
        );
    }

    /**
     * Convert to array.
     */
    public function toArray(): array
    {
        return [
            'user_id' => $this->userId,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'gateway' => $this->gateway->value,
            'metadata' => $this->metadata,
        ];
    }

    /**
     * Get amount formatted for the gateway.
     */
    public function getFormattedAmount(): int|float
    {
        // EasyMoney requires integer cents, SuperWalletz uses decimals
        if ($this->gateway === PaymentGateway::EASY_MONEY) {
            return (int) round($this->amount * 100); // Convert to cents
        }

        return $this->amount;
    }

    /**
     * Validate the DTO data.
     */
    private function validate(): void
    {
        if ($this->amount <= 0) {
            throw new \InvalidArgumentException('Amount must be greater than 0');
        }

        if ($this->userId <= 0) {
            throw new \InvalidArgumentException('User ID must be greater than 0');
        }
    }
}