<?php

namespace App\Services\PaymentGateways;

use App\DTOs\PaymentRequestDTO;
use App\DTOs\PaymentResponseDTO;

interface PaymentGatewayInterface
{
    /**
     * Process a payment request.
     */
    public function processPayment(PaymentRequestDTO $paymentRequest): PaymentResponseDTO;

    /**
     * Get the gateway name.
     */
    public function getName(): string;

    /**
     * Check if the gateway supports synchronous processing.
     */
    public function isSynchronous(): bool;

    /**
     * Check if the gateway supports webhooks.
     */
    public function supportsWebhooks(): bool;

    /**
     * Validate webhook signature (if supported).
     */
    public function validateWebhookSignature(array $payload, string $signature): bool;

    /**
     * Get supported currencies.
     */
    public function getSupportedCurrencies(): array;

    /**
     * Check if a currency is supported.
     */
    public function supportsCurrency(string $currency): bool;

    /**
     * Get the maximum timeout for requests.
     */
    public function getTimeout(): int;

    /**
     * Get the maximum retry attempts.
     */
    public function getMaxRetryAttempts(): int;
}