<?php

namespace App\Services;

use App\DTOs\CreateTransactionDTO;
use App\Enum\PaymentStatus;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TransactionService
{
    /**
     * Create a new transaction.
     */
    public function createTransaction(CreateTransactionDTO $dto): Transaction
    {
        return DB::transaction(function () use ($dto) {
            // Verify user exists and is active
            $user = User::find($dto->userId);
            
            if (!$user) {
                throw new \InvalidArgumentException("User with ID {$dto->userId} not found");
            }

            if ($user->status !== \App\Enum\UserStatus::ACTIVE) {
                throw new \InvalidArgumentException("User with ID {$dto->userId} is not active");
            }

            // Create transaction
            $transaction = Transaction::create([
                'user_id' => $dto->userId,
                'amount' => $dto->amount,
                'currency' => $dto->currency,
                'status' => PaymentStatus::PENDING->value,
                'gateway' => $dto->gateway->value,
            ]);

            Log::info('Transaction created', [
                'transaction_id' => $transaction->transaction_uuid,
                'user_id' => $dto->userId,
                'amount' => $dto->amount,
                'currency' => $dto->currency,
                'gateway' => $dto->gateway->value,
            ]);

            return $transaction;
        });
    }

    /**
     * Get transaction by UUID.
     */
    public function getTransactionByUuid(string $uuid): ?Transaction
    {
        return Transaction::where('transaction_uuid', $uuid)
            ->with(['user', 'paymentRequests', 'paymentWebhooks'])
            ->first();
    }

    /**
     * Get transactions by user ID.
     */
    public function getTransactionsByUserId(int $userId, int $limit = 50): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return Transaction::where('user_id', $userId)
            ->with(['paymentRequests'])
            ->orderBy('created_at', 'desc')
            ->paginate($limit);
    }

    /**
     * Update transaction status.
     */
    public function updateTransactionStatus(
        Transaction $transaction,
        PaymentStatus $status,
        ?string $externalTransactionId = null,
        ?array $gatewayResponse = null,
        ?string $errorMessage = null
    ): Transaction {
        return DB::transaction(function () use ($transaction, $status, $externalTransactionId, $gatewayResponse, $errorMessage) {
            $updateData = [
                'status' => $status->value,
            ];

            if ($externalTransactionId) {
                $updateData['external_transaction_id'] = $externalTransactionId;
            }

            if ($gatewayResponse) {
                $updateData['gateway_response'] = $gatewayResponse;
            }

            if ($status === PaymentStatus::SUCCESS) {
                $updateData['processed_at'] = now();
                $updateData['failed_at'] = null;
                $updateData['error_message'] = null;
            } elseif ($status === PaymentStatus::FAILED) {
                $updateData['failed_at'] = now();
                if ($errorMessage) {
                    $updateData['error_message'] = $errorMessage;
                }
            }

            $transaction->update($updateData);

            Log::info('Transaction status updated', [
                'transaction_id' => $transaction->transaction_uuid,
                'old_status' => $transaction->getOriginal('status'),
                'new_status' => $status->value,
                'external_transaction_id' => $externalTransactionId,
            ]);

            return $transaction->fresh();
        });
    }

    /**
     * Mark transaction as successful.
     */
    public function markAsSuccessful(
        Transaction $transaction,
        ?string $externalTransactionId = null,
        ?array $gatewayResponse = null
    ): Transaction {
        return $this->updateTransactionStatus(
            $transaction,
            PaymentStatus::SUCCESS,
            $externalTransactionId,
            $gatewayResponse
        );
    }

    /**
     * Mark transaction as failed.
     */
    public function markAsFailed(
        Transaction $transaction,
        string $errorMessage,
        ?array $gatewayResponse = null
    ): Transaction {
        return $this->updateTransactionStatus(
            $transaction,
            PaymentStatus::FAILED,
            null,
            $gatewayResponse,
            $errorMessage
        );
    }

    /**
     * Mark transaction as processing.
     */
    public function markAsProcessing(Transaction $transaction): Transaction
    {
        return $this->updateTransactionStatus($transaction, PaymentStatus::PROCESSING);
    }

    /**
     * Get pending transactions older than specified minutes.
     */
    public function getPendingTransactionsOlderThan(int $minutes = 30): \Illuminate\Database\Eloquent\Collection
    {
        return Transaction::where('status', PaymentStatus::PENDING->value)
            ->where('created_at', '<', now()->subMinutes($minutes))
            ->get();
    }

    /**
     * Get transaction statistics for a user.
     */
    public function getTransactionStats(int $userId): array
    {
        $stats = Transaction::where('user_id', $userId)
            ->selectRaw('
                status,
                COUNT(*) as count,
                SUM(amount) as total_amount,
                AVG(amount) as avg_amount
            ')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        return [
            'total_transactions' => $stats->sum('count'),
            'total_amount' => $stats->sum('total_amount'),
            'successful_count' => $stats->get(PaymentStatus::SUCCESS->value)?->count ?? 0,
            'failed_count' => $stats->get(PaymentStatus::FAILED->value)?->count ?? 0,
            'pending_count' => $stats->get(PaymentStatus::PENDING->value)?->count ?? 0,
            'success_rate' => $this->calculateSuccessRate($stats),
        ];
    }

    /**
     * Calculate success rate from stats.
     */
    private function calculateSuccessRate(\Illuminate\Database\Eloquent\Collection $stats): float
    {
        $totalCompleted = ($stats->get(PaymentStatus::SUCCESS->value)?->count ?? 0) +
                         ($stats->get(PaymentStatus::FAILED->value)?->count ?? 0);

        if ($totalCompleted === 0) {
            return 0.0;
        }

        $successful = $stats->get(PaymentStatus::SUCCESS->value)?->count ?? 0;
        
        return round(($successful / $totalCompleted) * 100, 2);
    }

    /**
     * Find transaction by ID.
     */
    public function findTransaction(string $id): ?Transaction
    {
        return Transaction::find($id);
    }

    /**
     * Get user transactions (for tests).
     */
    public function getUserTransactions(int $userId): \Illuminate\Database\Eloquent\Collection
    {
        return Transaction::where('user_id', $userId)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /**
     * Update transaction from payment response.
     */
    public function updateTransactionFromPaymentResponse(Transaction $transaction, $paymentResponseDTO): Transaction
    {
        $transaction->update([
            'status' => $paymentResponseDTO->status->value,
            'gateway_transaction_id' => $paymentResponseDTO->gatewayTransactionId,
            'failure_reason' => $paymentResponseDTO->message,
            'processed_at' => now(),
        ]);

        return $transaction->fresh();
    }

    /**
     * Mark transaction as failed (for tests).
     */
    public function markTransactionAsFailed(Transaction $transaction, string $reason): void
    {
        $transaction->update([
            'status' => PaymentStatus::FAILED->value,
            'failure_reason' => $reason,
        ]);
    }

    /**
     * Check if transaction can be processed.
     */
    public function canProcessTransaction(Transaction $transaction): bool
    {
        // Only pending transactions can be processed
        if ($transaction->status !== PaymentStatus::PENDING->value) {
            return false;
        }

        // Check if transaction is not too old
        $timeoutMinutes = config('payments.transaction.timeout_minutes', 30);
        $createdAt = $transaction->created_at;
        
        return $createdAt->diffInMinutes(now()) < $timeoutMinutes;
    }
}