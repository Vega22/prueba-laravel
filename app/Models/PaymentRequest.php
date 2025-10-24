<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PaymentRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'request_uuid',
        'transaction_id',
        'gateway',
        'method',
        'endpoint',
        'request_payload',
        'request_headers',
        'response_payload',
        'response_headers',
        'response_status',
        'response_time_ms',
        'is_successful',
        'error_message',
        'error_details',
    ];

    protected $casts = [
        'request_payload' => 'array',
        'request_headers' => 'array',
        'response_payload' => 'array',
        'response_headers' => 'array',
        'is_successful' => 'boolean',
        'response_time_ms' => 'integer',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($paymentRequest) {
            if (empty($paymentRequest->request_uuid)) {
                $paymentRequest->request_uuid = Str::uuid();
            }
        });
    }

    /**
     * Get the transaction that owns the payment request.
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
     * Scope to filter by success status.
     */
    public function scopeSuccessful($query)
    {
        return $query->where('is_successful', true);
    }

    /**
     * Scope to filter by failure status.
     */
    public function scopeFailed($query)
    {
        return $query->where('is_successful', false);
    }

    /**
     * Check if the request was successful.
     */
    public function wasSuccessful(): bool
    {
        return $this->is_successful === true;
    }

    /**
     * Get formatted response time in milliseconds.
     */
    public function getResponseTimeInMs(): string
    {
        return number_format($this->response_time_ms) . 'ms';
    }

    /**
     * Mark request as successful.
     */
    public function markAsSuccessful(array $responsePayload, int $responseStatus, int $responseTime): void
    {
        $this->update([
            'response_payload' => $responsePayload,
            'response_status' => $responseStatus,
            'response_time_ms' => $responseTime,
            'is_successful' => true,
            'error_message' => null,
        ]);
    }

    /**
     * Mark request as failed.
     */
    public function markAsFailed(string $errorMessage, int $responseStatus = null, int $responseTime = null): void
    {
        $this->update([
            'response_status' => $responseStatus,
            'response_time_ms' => $responseTime,
            'is_successful' => false,
            'error_message' => $errorMessage,
        ]);
    }
}