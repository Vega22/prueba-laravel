<?php

namespace App\Services\PaymentGateways;

use App\DTOs\PaymentResponseDTO;
use App\Enum\PaymentGateway;

class SuperWalletzGateway extends AbstractPaymentGateway
{
    private string $webhookSecret;

    /**
     * {@inheritdoc}
     */
    protected function initializeConfiguration(): void
    {
        $config = config('payments.gateways.super_walletz');
        
        $this->baseUrl = $config['url'];
        $this->timeout = $config['timeout'];
        $this->maxRetryAttempts = $config['retry_attempts'];
        $this->supportedCurrencies = $config['supported_currencies'];
        $this->webhookSecret = $config['webhook_secret'];
    }

    /**
     * {@inheritdoc}
     */
    protected function getPaymentEndpoint(): string
    {
        return '/pay';
    }

    /**
     * {@inheritdoc}
     */
    protected function processGatewayResponse(
        string $transactionId,
        array $response,
        int $responseTime
    ): PaymentResponseDTO {
        return PaymentResponseDTO::fromSuperWalletzResponse(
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
        return PaymentGateway::SUPER_WALLETZ->value;
    }

    /**
     * {@inheritdoc}
     */
    public function isSynchronous(): bool
    {
        return false;
    }

    /**
     * {@inheritdoc}
     */
    public function supportsWebhooks(): bool
    {
        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function validateWebhookSignature(array $payload, string $signature): bool
    {
        if (empty($this->webhookSecret)) {
            return false;
        }

        $expectedSignature = hash_hmac('sha256', json_encode($payload), $this->webhookSecret);
        
        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Get webhook secret for testing purposes.
     */
    public function getWebhookSecret(): string
    {
        return $this->webhookSecret;
    }
}