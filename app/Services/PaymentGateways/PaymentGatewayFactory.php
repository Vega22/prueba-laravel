<?php

namespace App\Services\PaymentGateways;

use App\Enum\PaymentGateway;
use InvalidArgumentException;

class PaymentGatewayFactory
{
    /**
     * Create a payment gateway instance.
     */
    public static function create(PaymentGateway $gateway): PaymentGatewayInterface
    {
        return match($gateway) {
            PaymentGateway::EASY_MONEY => new EasyMoneyGateway(),
            PaymentGateway::SUPER_WALLETZ => new SuperWalletzGateway(),
        };
    }

    /**
     * Create a payment gateway instance by string name.
     */
    public static function createByName(string $gatewayName): PaymentGatewayInterface
    {
        try {
            $gateway = PaymentGateway::from($gatewayName);
            return self::create($gateway);
        } catch (\ValueError $e) {
            throw new InvalidArgumentException("Unsupported payment gateway: {$gatewayName}");
        }
    }

    /**
     * Get all available gateways.
     */
    public static function getAllGateways(): array
    {
        $gateways = [];
        
        foreach (PaymentGateway::cases() as $gateway) {
            $gateways[$gateway->value] = self::create($gateway);
        }

        return $gateways;
    }

    /**
     * Get available gateway names.
     */
    public static function getAvailableGateways(): array
    {
        return array_map(fn($gateway) => $gateway->value, PaymentGateway::cases());
    }

    /**
     * Check if a gateway is supported.
     */
    public static function isGatewaySupported(string $gatewayName): bool
    {
        return in_array($gatewayName, self::getAvailableGateways());
    }
}