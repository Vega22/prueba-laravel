<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PaymentWebhook extends Model
{
    use HasFactory;

    protected $fillable = [
        'webhook_uuid',
        'transaction_id',
        'gateway',
        'event_type',
        'webhook_id',
        'payload',
        'headers',
        'is_processed',
        'processed_at',
        'is_verified',
        'signature',
        'processing_error',
        'retry_count',
    ];

    protected $casts = [
        'payload' => 'array',
        'headers' => 'array',
        'is_processed' => 'boolean',
        'is_verified' => 'boolean',
        'processed_at' => 'datetime',
        'retry_count' => 'integer',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($webhook) {
            if (empty($webhook->webhook_uuid)) {
                $webhook->webhook_uuid = Str::uuid();
            }
        });
    }

    /**
     * Get the transaction that owns the webhook.
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /**
     * Scope to filter by gateway.
     */
    public function scopeByGateway($query, string $gateway)
    {
        return $query->where('gateway', $gateway);
    }

    /**
     * Scope to filter by processed status.
     */
    public function scopeProcessed($query)
    {
        return $query->where('is_processed', true);
    }

    /**
     * Scope to filter by unprocessed status.
     */
    public function scopeUnprocessed($query)
    {
        return $query->where('is_processed', false);
    }

    /**
     * Scope to filter by verified status.
     */
    public function scopeVerified($query)
    {
        return $query->where('is_verified', true);
    }

    /**
     * Scope to filter by event type.
     */
    public function scopeByEventType($query, string $eventType)
    {
        return $query->where('event_type', $eventType);
    }

    /**
     * Check if webhook is processed.
     */
    public function isProcessed(): bool
    {
        return $this->is_processed === true;
    }

    /**
     * Check if webhook is verified.
     */
    public function isVerified(): bool
    {
        return $this->is_verified === true;
    }

    /**
     * Check if webhook can be retried.
     */
    public function canRetry(int $maxRetries = 3): bool
    {
        return !$this->is_processed && $this->retry_count < $maxRetries;
    }

    /**
     * Mark webhook as processed.
     */
    public function markAsProcessed(): void
    {
        $this->update([
            'is_processed' => true,
            'processed_at' => now(),
            'processing_error' => null,
        ]);
    }

    /**
     * Mark webhook as failed with error.
     */
    public function markAsFailed(string $error): void
    {
        $this->update([
            'is_processed' => false,
            'processing_error' => $error,
            'retry_count' => $this->retry_count + 1,
        ]);
    }

    /**
     * Mark webhook as verified.
     */
    public function markAsVerified(string $signature = null): void
    {
        $this->update([
            'is_verified' => true,
            'signature' => $signature,
        ]);
    }

    /**
     * Get payload data safely.
     */
    public function getPayloadData(string $key = null, $default = null)
    {
        if ($key === null) {
            return $this->payload;
        }

        return data_get($this->payload, $key, $default);
    }
}