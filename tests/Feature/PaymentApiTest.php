<?php

namespace Tests\Feature;

use App\Enum\PaymentGateway;
use App\Enum\PaymentStatus;
use App\Enum\UserStatus;
use App\Models\User;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PaymentApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Crear un usuario de prueba
        $this->user = User::factory()->create([
            'status' => UserStatus::ACTIVE
        ]);
    }

    public function test_successful_easymoney_payment_creation()
    {
        // Arrange
        Http::fake([
            'http://easy-money:3001/payment' => Http::response([
                'status' => 'success',
                'transaction_id' => 'easy-money-tx-123',
                'message' => 'Payment processed successfully'
            ], 200)
        ]);

        $paymentData = [
            'user_id' => $this->user->id,
            'amount' => 5000, // $50.00
            'gateway' => 'easy_money'
        ];

        // Act
        $response = $this->postJson('/api/payments', $paymentData);

        // Assert
        $response->assertStatus(201)
                ->assertJsonStructure([
                    'data' => [
                        'transaction_id',
                        'gateway_transaction_id',
                        'status',
                        'amount',
                        'gateway',
                        'message'
                    ]
                ])
                ->assertJson([
                    'data' => [
                        'status' => PaymentStatus::COMPLETED->value,
                        'amount' => 5000,
                        'gateway' => PaymentGateway::EASY_MONEY->value,
                        'gateway_transaction_id' => 'easy-money-tx-123'
                    ]
                ]);

        // Verify transaction was created in database
        $this->assertDatabaseHas('transactions', [
            'user_id' => $this->user->id,
            'amount' => 5000,
            'gateway' => PaymentGateway::EASY_MONEY,
            'status' => PaymentStatus::COMPLETED,
            'gateway_transaction_id' => 'easy-money-tx-123'
        ]);
    }

    public function test_successful_superwalletz_payment_creation()
    {
        // Arrange
        Http::fake([
            'http://super-walletz:3002/payment' => Http::response([
                'status' => 'processing',
                'transaction_id' => 'sw-tx-456',
                'message' => 'Payment submitted for processing'
            ], 202)
        ]);

        $paymentData = [
            'user_id' => $this->user->id,
            'amount' => 7500, // $75.00
            'gateway' => 'super_walletz'
        ];

        // Act
        $response = $this->postJson('/api/payments', $paymentData);

        // Assert
        $response->assertStatus(202) // Accepted for async processing
                ->assertJsonStructure([
                    'data' => [
                        'transaction_id',
                        'gateway_transaction_id',
                        'status',
                        'amount',
                        'gateway',
                        'message'
                    ]
                ])
                ->assertJson([
                    'data' => [
                        'status' => PaymentStatus::PROCESSING->value,
                        'amount' => 7500,
                        'gateway' => PaymentGateway::SUPER_WALLETZ->value,
                        'gateway_transaction_id' => 'sw-tx-456'
                    ]
                ]);

        // Verify transaction was created in database
        $this->assertDatabaseHas('transactions', [
            'user_id' => $this->user->id,
            'amount' => 7500,
            'gateway' => PaymentGateway::SUPER_WALLETZ,
            'status' => PaymentStatus::PROCESSING,
            'gateway_transaction_id' => 'sw-tx-456'
        ]);
    }

    public function test_payment_validation_errors()
    {
        // Test missing required fields
        $response = $this->postJson('/api/payments', []);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['user_id', 'amount', 'gateway']);

        // Test invalid user_id
        $response = $this->postJson('/api/payments', [
            'user_id' => 99999,
            'amount' => 5000,
            'gateway' => 'easy_money'
        ]);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['user_id']);

        // Test invalid amount (too small)
        $response = $this->postJson('/api/payments', [
            'user_id' => $this->user->id,
            'amount' => 50, // Below minimum
            'gateway' => 'easy_money'
        ]);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['amount']);

        // Test invalid gateway
        $response = $this->postJson('/api/payments', [
            'user_id' => $this->user->id,
            'amount' => 5000,
            'gateway' => 'invalid_gateway'
        ]);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['gateway']);
    }

    public function test_failed_payment_with_easymoney()
    {
        // Arrange
        Http::fake([
            'http://easy-money:3001/payment' => Http::response([
                'status' => 'failed',
                'message' => 'Insufficient funds'
            ], 400)
        ]);

        $paymentData = [
            'user_id' => $this->user->id,
            'amount' => 5000,
            'gateway' => 'easy_money'
        ];

        // Act
        $response = $this->postJson('/api/payments', $paymentData);

        // Assert
        $response->assertStatus(400)
                ->assertJson([
                    'data' => [
                        'status' => PaymentStatus::FAILED->value,
                        'message' => 'Insufficient funds'
                    ]
                ]);

        // Verify failed transaction was created
        $this->assertDatabaseHas('transactions', [
            'user_id' => $this->user->id,
            'amount' => 5000,
            'gateway' => PaymentGateway::EASY_MONEY,
            'status' => PaymentStatus::FAILED
        ]);
    }

    public function test_get_transaction_details()
    {
        // Arrange
        $transaction = Transaction::factory()->create([
            'user_id' => $this->user->id,
            'amount' => 5000,
            'gateway' => PaymentGateway::EASY_MONEY,
            'status' => PaymentStatus::COMPLETED,
            'gateway_transaction_id' => 'gateway-tx-123'
        ]);

        // Act
        $response = $this->getJson("/api/transactions/{$transaction->id}");

        // Assert
        $response->assertStatus(200)
                ->assertJsonStructure([
                    'data' => [
                        'id',
                        'user_id',
                        'amount',
                        'gateway',
                        'status',
                        'gateway_transaction_id',
                        'created_at',
                        'updated_at'
                    ]
                ])
                ->assertJson([
                    'data' => [
                        'id' => $transaction->id,
                        'amount' => 5000,
                        'gateway' => PaymentGateway::EASY_MONEY->value,
                        'status' => PaymentStatus::COMPLETED->value
                    ]
                ]);
    }

    public function test_get_nonexistent_transaction()
    {
        // Act
        $response = $this->getJson('/api/transactions/nonexistent-id');

        // Assert
        $response->assertStatus(404);
    }
}
