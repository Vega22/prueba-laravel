<?php

namespace App\Enum;

enum PaymentStatus: string
{
    case PENDING = 'pending';
    case SUCCESS = 'success';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';
    case PROCESSING = 'processing';

    /**
     * Get all status values.
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get status label.
     */
    public function label(): string
    {
        return match($this) {
            self::PENDING => 'Pendiente',
            self::SUCCESS => 'Exitoso',
            self::FAILED => 'Fallido',
            self::CANCELLED => 'Cancelado',
            self::PROCESSING => 'Procesando',
        };
    }

    /**
     * Check if status is final (no further changes expected).
     */
    public function isFinal(): bool
    {
        return in_array($this, [self::SUCCESS, self::FAILED, self::CANCELLED]);
    }

    /**
     * Check if status indicates success.
     */
    public function isSuccessful(): bool
    {
        return $this === self::SUCCESS;
    }

    /**
     * Check if status indicates failure.
     */
    public function isFailure(): bool
    {
        return in_array($this, [self::FAILED, self::CANCELLED]);
    }

    /**
     * Check if status is in progress.
     */
    public function isInProgress(): bool
    {
        return in_array($this, [self::PENDING, self::PROCESSING]);
    }

    /**
     * Get CSS class for status display.
     */
    public function cssClass(): string
    {
        return match($this) {
            self::PENDING => 'text-yellow-600',
            self::SUCCESS => 'text-green-600',
            self::FAILED => 'text-red-600',
            self::CANCELLED => 'text-gray-600',
            self::PROCESSING => 'text-blue-600',
        };
    }
}