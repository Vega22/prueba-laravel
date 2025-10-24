<?php

namespace Tests\Unit;

use App\DTOs\CreateTransactionDTO;
use App\DTOs\PaymentResponseDTO;
use App\Enum\PaymentGateway;
use App\Enum\PaymentStatus;
use App\Models\Transaction;
use App\Models\User;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionServiceTest extends TestCase
{
    use RefreshDatabase;

    private TransactionService $transactionService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->transactionService = new TransactionService();
    }

    public function test_create_transaction_with_valid_data()
    {
        // Arrange
        $user = User::factory()->create();
        $createTransactionDTO = new CreateTransactionDTO(
            userId: $user->id,
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        // Act
        $transaction = $this->transactionService->createTransaction($createTransactionDTO);

        // Assert
        $this->assertInstanceOf(Transaction::class, $transaction);
        $this->assertEquals($user->id, $transaction->user_id);
        $this->assertEquals(5000, $transaction->amount);
        $this->assertEquals(PaymentGateway::EASY_MONEY, $transaction->gateway);
        $this->assertEquals(PaymentStatus::PENDING, $transaction->status);
        $this->assertNotNull($transaction->id);

        // Verify transaction was saved to database
        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'user_id' => $user->id,
            'amount' => 5000,
            'gateway' => PaymentGateway::EASY_MONEY,
            'status' => PaymentStatus::PENDING
        ]);
    }

    public function test_update_transaction_from_payment_response()
    {
        // Arrange
        $user = User::factory()->create();
        $transaction = Transaction::factory()->create([
            'user_id' => $user->id,
            'amount' => 5000,
            'gateway' => PaymentGateway::EASY_MONEY,
            'status' => PaymentStatus::PENDING
        ]);

        $paymentResponseDTO = new PaymentResponseDTO(
            success: true,
            transactionId: $transaction->id,
            gatewayTransactionId: 'gateway-tx-123',
            status: PaymentStatus::COMPLETED,
            message: 'Payment successful'
        );

        // Act
        $updatedTransaction = $this->transactionService->updateTransactionFromPaymentResponse(
            $transaction,
            $paymentResponseDTO
        );

        // Assert
        $this->assertEquals(PaymentStatus::COMPLETED, $updatedTransaction->status);
        $this->assertEquals('gateway-tx-123', $updatedTransaction->gateway_transaction_id);
        $this->assertEquals('Payment successful', $updatedTransaction->failure_reason);

        // Verify database was updated
        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'status' => PaymentStatus::COMPLETED,
            'gateway_transaction_id' => 'gateway-tx-123'
        ]);
    }

    public function test_mark_transaction_as_failed()
    {
        // Arrange
        $user = User::factory()->create();
        $transaction = Transaction::factory()->create([
            'user_id' => $user->id,
            'status' => PaymentStatus::PENDING
        ]);

        $failureReason = 'Payment gateway timeout';

        // Act
        $this->transactionService->markTransactionAsFailed($transaction, $failureReason);

        // Assert
        $transaction->refresh();
        $this->assertEquals(PaymentStatus::FAILED, $transaction->status);
        $this->assertEquals($failureReason, $transaction->failure_reason);

        // Verify database was updated
        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'status' => PaymentStatus::FAILED,
            'failure_reason' => $failureReason
        ]);
    }

    public function test_find_transaction_by_id()
    {
        // Arrange
        $user = User::factory()->create();
        $transaction = Transaction::factory()->create([
            'user_id' => $user->id
        ]);

        // Act
        $foundTransaction = $this->transactionService->findTransaction($transaction->id);

        // Assert
        $this->assertInstanceOf(Transaction::class, $foundTransaction);
        $this->assertEquals($transaction->id, $foundTransaction->id);
        $this->assertEquals($transaction->user_id, $foundTransaction->user_id);
    }

    public function test_find_nonexistent_transaction_returns_null()
    {
        // Act
        $foundTransaction = $this->transactionService->findTransaction('nonexistent-id');

        // Assert
        $this->assertNull($foundTransaction);
    }

    public function test_get_user_transactions()
    {
        // Arrange
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        // Create transactions for the user
        $userTransactions = Transaction::factory()->count(3)->create([
            'user_id' => $user->id
        ]);

        // Create transactions for other user (should not be included)
        Transaction::factory()->count(2)->create([
            'user_id' => $otherUser->id
        ]);

        // Act
        $transactions = $this->transactionService->getUserTransactions($user->id);

        // Assert
        $this->assertCount(3, $transactions);
        foreach ($transactions as $transaction) {
            $this->assertEquals($user->id, $transaction->user_id);
        }
    }

    public function test_create_transaction_generates_unique_id()
    {
        // Arrange
        $user = User::factory()->create();
        $createTransactionDTO = new CreateTransactionDTO(
            userId: $user->id,
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        // Act - create multiple transactions
        $transaction1 = $this->transactionService->createTransaction($createTransactionDTO);
        $transaction2 = $this->transactionService->createTransaction($createTransactionDTO);

        // Assert - IDs should be unique
        $this->assertNotEquals($transaction1->id, $transaction2->id);
        $this->assertNotNull($transaction1->id);
        $this->assertNotNull($transaction2->id);
    }

    public function test_transaction_timestamps_are_set()
    {
        // Arrange
        $user = User::factory()->create();
        $createTransactionDTO = new CreateTransactionDTO(
            userId: $user->id,
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        // Act
        $transaction = $this->transactionService->createTransaction($createTransactionDTO);

        // Assert
        $this->assertNotNull($transaction->created_at);
        $this->assertNotNull($transaction->updated_at);
        $this->assertInstanceOf(\Carbon\Carbon::class, $transaction->created_at);
        $this->assertInstanceOf(\Carbon\Carbon::class, $transaction->updated_at);
    }
}
