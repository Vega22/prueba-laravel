<?php

namespace App\Enum;

enum PaymentGateway: string
{
    case EASY_MONEY = 'easy_money';
    case SUPER_WALLETZ = 'super_walletz';

    /**
     * Get all gateway values.
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get gateway label.
     */
    public function label(): string
    {
        return match($this) {
            self::EASY_MONEY => 'EasyMoney',
            self::SUPER_WALLETZ => 'SuperWalletz',
        };
    }

    /**
     * Get gateway display name.
     */
    public function displayName(): string
    {
        return match($this) {
            self::EASY_MONEY => 'Easy Money',
            self::SUPER_WALLETZ => 'Super Walletz',
        };
    }

    /**
     * Check if gateway supports synchronous processing.
     */
    public function isSynchronous(): bool
    {
        return match($this) {
            self::EASY_MONEY => true,
            self::SUPER_WALLETZ => false,
        };
    }

    /**
     * Check if gateway supports asynchronous processing.
     */
    public function isAsynchronous(): bool
    {
        return !$this->isSynchronous();
    }

    /**
     * Check if gateway supports webhooks.
     */
    public function supportsWebhooks(): bool
    {
        return match($this) {
            self::EASY_MONEY => false,
            self::SUPER_WALLETZ => true,
        };
    }

    /**
     * Get gateway base URL.
     */
    public function baseUrl(): string
    {
        return match($this) {
            self::EASY_MONEY => config('payments.gateways.easy_money.url', 'http://easy-money:3001'),
            self::SUPER_WALLETZ => config('payments.gateways.super_walletz.url', 'http://super-walletz:3002'),
        };
    }

    /**
     * Get payment endpoint.
     */
    public function paymentEndpoint(): string
    {
        return match($this) {
            self::EASY_MONEY => '/process',
            self::SUPER_WALLETZ => '/pay',
        };
    }

    /**
     * Get full payment URL.
     */
    public function paymentUrl(): string
    {
        return $this->baseUrl() . $this->paymentEndpoint();
    }

    /**
     * Check if gateway accepts only integers.
     */
    public function acceptsOnlyIntegers(): bool
    {
        return match($this) {
            self::EASY_MONEY => true,
            self::SUPER_WALLETZ => false,
        };
    }

    /**
     * Get supported currencies.
     */
    public function supportedCurrencies(): array
    {
        return match($this) {
            self::EASY_MONEY => ['USD', 'EUR'],
            self::SUPER_WALLETZ => ['USD', 'EUR', 'GBP'],
        };
    }

    /**
     * Check if currency is supported.
     */
    public function supportsCurrency(string $currency): bool
    {
        return in_array(strtoupper($currency), $this->supportedCurrencies());
    }
}