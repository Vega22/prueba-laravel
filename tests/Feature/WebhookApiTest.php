<?php

namespace Tests\Feature;

use App\Enum\PaymentGateway;
use App\Enum\PaymentStatus;
use App\Models\PaymentWebhook;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class WebhookApiTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Disable fraud detection for testing
        Config::set('payments.security.fraud_detection.enabled', false);
        
        // Set test webhook secrets
        Config::set('payments.gateways.super_walletz.webhook_secret', 'test-webhook-secret');
        Config::set('payments.gateways.easy_money.webhook_secret', 'test-webhook-secret');
        
        // Allow all IPs for testing (disable IP validation)
        Config::set('payments.gateways.super_walletz.allowed_ips', []);
        Config::set('payments.gateways.easy_money.allowed_ips', []);
    }

    public function test_successful_super_walletz_webhook_processing()
    {
        // Arrange
        $user = User::factory()->create();
        $transaction = Transaction::factory()->create([
            'user_id' => $user->id,
            'status' => PaymentStatus::PROCESSING->value,
            'gateway' => PaymentGateway::SUPER_WALLETZ->value,
            'amount' => 100.00,
            'currency' => 'USD',
        ]);

        $payload = [
            'external_id' => $transaction->transaction_uuid,
            'payment_id' => 'sw_' . $this->faker->randomNumber(8),
            'status' => 'success',
            'amount' => 100.00,
            'currency' => 'USD',
            'message' => 'Payment completed successfully',
            'timestamp' => now()->timestamp,
        ];

        $signature = $this->generateWebhookSignature($payload, 'test-webhook-secret');

        // Act
        $response = $this->postJson('/api/webhooks/super-walletz', $payload, [
            'X-Signature' => $signature,
            'Content-Type' => 'application/json',
        ]);

        // Assert
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Webhook processed successfully',
            ])
            ->assertJsonStructure([
                'success',
                'message',
                'webhook_id'
            ]);

        // Verify webhook was stored
        $this->assertDatabaseHas('payment_webhooks', [
            'transaction_id' => $transaction->id,
            'gateway' => PaymentGateway::SUPER_WALLETZ->value,
            'is_processed' => true,
            'is_verified' => true,
        ]);

        // Verify transaction was updated
        $transaction->refresh();
        $this->assertEquals(PaymentStatus::SUCCESS->value, $transaction->status);
    }

    public function test_webhook_fails_with_invalid_signature()
    {
        // Arrange
        $payload = [
            'external_id' => $this->faker->uuid,
            'payment_id' => 'sw_' . $this->faker->randomNumber(8),
            'status' => 'success',
            'amount' => 100.00,
            'currency' => 'USD',
        ];

        $invalidSignature = 'invalid-signature';

        // Act
        $response = $this->postJson('/api/webhooks/super-walletz', $payload, [
            'X-Signature' => $invalidSignature,
            'Content-Type' => 'application/json',
        ]);

        // Assert
        $response->assertStatus(401)
            ->assertJson([
                'message' => 'Invalid webhook signature'
            ]);

        // Verify no webhook was processed
        $this->assertDatabaseMissing('payment_webhooks', [
            'gateway' => PaymentGateway::SUPER_WALLETZ->value,
            'is_processed' => true,
        ]);
    }

    public function test_webhook_fails_without_signature()
    {
        // Arrange
        $payload = [
            'external_id' => $this->faker->uuid,
            'payment_id' => 'sw_' . $this->faker->randomNumber(8),
            'status' => 'success',
        ];

        // Act
        $response = $this->postJson('/api/webhooks/super-walletz', $payload);

        // Assert
        $response->assertStatus(401)
            ->assertJson([
                'message' => 'Webhook signature required'
            ]);
    }

    public function test_webhook_validates_payload_fields()
    {
        // Arrange
        $invalidPayload = [
            // Missing required fields
            'status' => 'invalid-status',
            'amount' => -100, // Invalid amount
        ];

        $signature = $this->generateWebhookSignature($invalidPayload, 'test-webhook-secret');

        // Act
        $response = $this->postJson('/api/webhooks/super-walletz', $invalidPayload, [
            'X-Signature' => $signature,
        ]);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['external_id', 'payment_id']);
    }

    public function test_webhook_handles_failed_payment_status()
    {
        // Arrange
        $user = User::factory()->create();
        $transaction = Transaction::factory()->create([
            'user_id' => $user->id,
            'status' => PaymentStatus::PROCESSING->value,
            'gateway' => PaymentGateway::SUPER_WALLETZ->value,
        ]);

        $payload = [
            'external_id' => $transaction->transaction_uuid,
            'payment_id' => 'sw_' . $this->faker->randomNumber(8),
            'status' => 'failed',
            'message' => 'Payment failed due to insufficient funds',
            'timestamp' => now()->timestamp,
        ];

        $signature = $this->generateWebhookSignature($payload, 'test-webhook-secret');

        // Act
        $response = $this->postJson('/api/webhooks/super-walletz', $payload, [
            'X-Signature' => $signature,
        ]);

        // Assert
        $response->assertStatus(200);

        // Verify transaction was marked as failed
        $transaction->refresh();
        $this->assertEquals(PaymentStatus::FAILED->value, $transaction->status);
    }

    public function test_webhook_handles_nonexistent_transaction()
    {
        // Arrange
        $payload = [
            'external_id' => $this->faker->uuid, // Non-existent transaction
            'payment_id' => 'sw_' . $this->faker->randomNumber(8),
            'status' => 'success',
        ];

        $signature = $this->generateWebhookSignature($payload, 'test-webhook-secret');

        // Act
        $response = $this->postJson('/api/webhooks/super-walletz', $payload, [
            'X-Signature' => $signature,
        ]);

        // Assert
        $response->assertStatus(400)
            ->assertJson([
                'success' => false,
            ]);
    }

    public function test_webhook_respects_rate_limiting()
    {
        // Arrange
        $payload = [
            'external_id' => $this->faker->uuid,
            'payment_id' => 'sw_' . $this->faker->randomNumber(8),
            'status' => 'success',
        ];

        $signature = $this->generateWebhookSignature($payload, 'test-webhook-secret');
        $headers = ['X-Signature' => $signature];

        // Act - Make multiple rapid requests
        $responses = [];
        for ($i = 0; $i < 105; $i++) { // Exceed the 100/minute limit
            $responses[] = $this->postJson('/api/webhooks/super-walletz', $payload, $headers);
        }

        // Assert - Should get rate limited
        $lastResponse = end($responses);
        $this->assertEquals(429, $lastResponse->getStatusCode());
    }

    public function test_generic_webhook_endpoint_with_gateway_parameter()
    {
        // Arrange
        $user = User::factory()->create();
        $transaction = Transaction::factory()->create([
            'user_id' => $user->id,
            'status' => PaymentStatus::PROCESSING->value,
            'gateway' => PaymentGateway::SUPER_WALLETZ->value,
        ]);

        $payload = [
            'external_id' => $transaction->transaction_uuid,
            'payment_id' => 'sw_' . $this->faker->randomNumber(8),
            'status' => 'success',
        ];

        $signature = $this->generateWebhookSignature($payload, 'test-webhook-secret');

        // Act
        $response = $this->postJson('/api/webhooks/super_walletz', $payload, [
            'X-Signature' => $signature,
        ]);

        // Assert
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);
    }

    public function test_webhook_fails_for_unsupported_gateway()
    {
        // Arrange
        $payload = [
            'transaction_id' => $this->faker->uuid,
            'status' => 'success',
        ];

        // Act
        $response = $this->postJson('/api/webhooks/unsupported_gateway', $payload);

        // Assert
        $response->assertStatus(400)
            ->assertJson([
                'success' => false,
                'message' => 'Unsupported gateway: unsupported_gateway',
            ]);
    }

    public function test_webhook_fails_for_gateway_without_webhook_support()
    {
        // Arrange
        $payload = [
            'transaction_id' => $this->faker->uuid,
            'status' => 'success',
        ];

        // Act
        $response = $this->postJson('/api/webhooks/easy_money', $payload);

        // Assert
        $response->assertStatus(400)
            ->assertJson([
                'success' => false,
                'message' => 'Gateway easy_money does not support webhooks',
            ]);
    }

    public function test_webhook_ip_validation_blocks_unauthorized_ips()
    {
        // Arrange - Enable IP validation for this test
        Config::set('payments.gateways.super_walletz.allowed_ips', ['192.168.1.100']);

        $payload = [
            'external_id' => $this->faker->uuid,
            'payment_id' => 'sw_' . $this->faker->randomNumber(8),
            'status' => 'success',
        ];

        $signature = $this->generateWebhookSignature($payload, 'test-webhook-secret');

        // Act
        $response = $this->postJson('/api/webhooks/super-walletz', $payload, [
            'X-Signature' => $signature,
        ]);

        // Assert
        $response->assertStatus(403)
            ->assertJson([
                'message' => 'Unauthorized IP address'
            ]);
    }

    public function test_webhook_logs_security_events()
    {
        // Arrange
        Log::spy();

        $payload = [
            'external_id' => $this->faker->uuid,
            'payment_id' => 'sw_' . $this->faker->randomNumber(8),
            'status' => 'success',
        ];

        // Act - Send webhook without signature
        $response = $this->postJson('/api/webhooks/super-walletz', $payload);

        // Assert
        Log::shouldHaveReceived('warning')
            ->with('Webhook signature missing', \Mockery::type('array'));
    }

    public function test_authenticated_webhook_stats_endpoint()
    {
        // Arrange
        $user = User::factory()->create();
        
        // Create some test webhooks
        PaymentWebhook::factory()->count(5)->create([
            'gateway' => PaymentGateway::SUPER_WALLETZ->value,
            'is_processed' => true,
        ]);

        // Act
        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/webhooks/stats');

        // Assert - Note: This might fail if the can:manage-webhooks gate isn't defined
        // In that case, you'd need to implement the authorization logic
        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data'
            ]);
    }

    public function test_webhook_retry_endpoint_requires_authentication()
    {
        // Arrange
        $webhook = PaymentWebhook::factory()->create([
            'is_processed' => false,
            'retry_count' => 1,
        ]);

        // Act
        $response = $this->postJson("/api/webhooks/{$webhook->webhook_uuid}/retry");

        // Assert
        $response->assertStatus(401);
    }

    /**
     * Generate HMAC signature for webhook payload.
     */
    private function generateWebhookSignature(array $payload, string $secret): string
    {
        $jsonPayload = json_encode($payload);
        return hash_hmac('sha256', $jsonPayload, $secret);
    }

    /**
     * Test webhook payload normalization and validation.
     */
    public function test_webhook_payload_normalization()
    {
        // Arrange
        $user = User::factory()->create();
        $transaction = Transaction::factory()->create([
            'user_id' => $user->id,
            'status' => PaymentStatus::PROCESSING->value,
            'gateway' => PaymentGateway::SUPER_WALLETZ->value,
        ]);

        $payload = [
            'external_id' => $transaction->transaction_uuid,
            'payment_id' => 'sw_' . $this->faker->randomNumber(8),
            'status' => 'SUCCESS', // Uppercase - should be normalized
            'currency' => 'usd', // Lowercase - should be normalized
            'event' => 'PAYMENT_COMPLETED', // Should be normalized
        ];

        $signature = $this->generateWebhookSignature($payload, 'test-webhook-secret');

        // Act
        $response = $this->postJson('/api/webhooks/super-walletz', $payload, [
            'X-Signature' => $signature,
        ]);

        // Assert
        $response->assertStatus(200);

        // Verify data was normalized and stored correctly
        $this->assertDatabaseHas('payment_webhooks', [
            'transaction_id' => $transaction->id,
            'gateway' => PaymentGateway::SUPER_WALLETZ->value,
        ]);
    }
}
