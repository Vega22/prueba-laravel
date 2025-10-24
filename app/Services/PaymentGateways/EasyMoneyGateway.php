<?php

namespace App\Services\PaymentGateways;

use App\DTOs\PaymentResponseDTO;
use App\Enum\PaymentGateway;

class EasyMoneyGateway extends AbstractPaymentGateway
{
    /**
     * {@inheritdoc}
     */
    protected function initializeConfiguration(): void
    {
        $config = config('payments.gateways.easy_money');
        
        $this->baseUrl = $config['url'];
        $this->timeout = $config['timeout'];
        $this->maxRetryAttempts = $config['retry_attempts'];
        $this->supportedCurrencies = $config['supported_currencies'];
    }

    /**
     * {@inheritdoc}
     */
    protected function getPaymentEndpoint(): string
    {
        return '/process';
    }

    /**
     * {@inheritdoc}
     */
    protected function processGatewayResponse(
        string $transactionId,
        array $response,
        int $responseTime
    ): PaymentResponseDTO {
        return PaymentResponseDTO::fromEasyMoneyResponse(
            $transactionId,
            $response,
            $responseTime
        );
    }

    /**
     * {@inheritdoc}
     */
    public function getName(): string
    {
        return PaymentGateway::EASY_MONEY->value;
    }

    /**
     * {@inheritdoc}
     */
    public function isSynchronous(): bool
    {
        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function supportsWebhooks(): bool
    {
        return false;
    }

    /**
     * {@inheritdoc}
     */
    public function validateWebhookSignature(array $payload, string $signature): bool
    {
        // EasyMoney doesn't support webhooks
        return false;
    }
}