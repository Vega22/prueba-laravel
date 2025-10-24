<?php

namespace Tests\Unit;

use App\DTOs\PaymentRequestDTO;
use App\DTOs\PaymentResponseDTO;
use App\Enum\PaymentGateway;
use App\Enum\PaymentStatus;
use App\Services\PaymentGateways\SuperWalletzGateway;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Mockery;

class SuperWalletzGatewayTest extends TestCase
{
    private SuperWalletzGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = new SuperWalletzGateway();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_successful_asynchronous_payment_submission()
    {
        // Arrange
        $paymentRequest = new PaymentRequestDTO(
            transactionId: 'test-tx-123',
            amount: 7500, // $75.00
            gateway: PaymentGateway::SUPER_WALLETZ
        );

        $mockResponse = [
            'status' => 'processing',
            'transaction_id' => 'sw-tx-789',
            'message' => 'Payment submitted for processing'
        ];

        Http::fake([
            'http://super-walletz:3002/payment' => Http::response($mockResponse, 202) // 202 Accepted
        ]);

        // Act
        $result = $this->gateway->processPayment($paymentRequest);

        // Assert
        $this->assertInstanceOf(PaymentResponseDTO::class, $result);
        $this->assertTrue($result->success);
        $this->assertEquals('test-tx-123', $result->transactionId);
        $this->assertEquals('sw-tx-789', $result->gatewayTransactionId);
        $this->assertEquals(PaymentStatus::PROCESSING, $result->status);
        $this->assertEquals('Payment submitted for processing', $result->message);

        // Verify HTTP request was made correctly
        Http::assertSent(function ($request) {
            return $request->url() === 'http://super-walletz:3002/payment' &&
                   $request->method() === 'POST' &&
                   $request['transaction_id'] === 'test-tx-123' &&
                   $request['amount'] === 75.00 && // SuperWalletz uses decimals
                   isset($request['webhook_url']);
        });
    }

    public function test_immediate_rejection_from_gateway()
    {
        // Arrange
        $paymentRequest = new PaymentRequestDTO(
            transactionId: 'test-tx-123',
            amount: 7500,
            gateway: PaymentGateway::SUPER_WALLETZ
        );

        $mockResponse = [
            'status' => 'rejected',
            'message' => 'Invalid payment method'
        ];

        Http::fake([
            'http://super-walletz:3002/payment' => Http::response($mockResponse, 400)
        ]);

        // Act
        $result = $this->gateway->processPayment($paymentRequest);

        // Assert
        $this->assertInstanceOf(PaymentResponseDTO::class, $result);
        $this->assertFalse($result->success);
        $this->assertEquals('test-tx-123', $result->transactionId);
        $this->assertNull($result->gatewayTransactionId);
        $this->assertEquals(PaymentStatus::FAILED, $result->status);
        $this->assertEquals('Invalid payment method', $result->message);
    }

    public function test_amount_conversion_to_decimal()
    {
        // Arrange
        $paymentRequest = new PaymentRequestDTO(
            transactionId: 'test-tx-123',
            amount: 1550, // $15.50 in cents, should be converted to 15.50
            gateway: PaymentGateway::SUPER_WALLETZ
        );

        $mockResponse = [
            'status' => 'processing',
            'transaction_id' => 'sw-tx-456',
            'message' => 'Payment submitted'
        ];

        Http::fake([
            'http://super-walletz:3002/payment' => Http::response($mockResponse, 202)
        ]);

        // Act
        $result = $this->gateway->processPayment($paymentRequest);

        // Assert
        $this->assertTrue($result->success);

        // Verify that amount was converted to decimal (SuperWalletz requirement)
        Http::assertSent(function ($request) {
            return $request['amount'] === 15.50 && is_float($request['amount']);
        });
    }

    public function test_webhook_url_is_included()
    {
        // Arrange
        $paymentRequest = new PaymentRequestDTO(
            transactionId: 'test-tx-123',
            amount: 5000,
            gateway: PaymentGateway::SUPER_WALLETZ
        );

        $mockResponse = [
            'status' => 'processing',
            'transaction_id' => 'sw-tx-123',
            'message' => 'Payment submitted'
        ];

        Http::fake([
            'http://super-walletz:3002/payment' => Http::response($mockResponse, 202)
        ]);

        // Act
        $this->gateway->processPayment($paymentRequest);

        // Assert
        Http::assertSent(function ($request) {
            return isset($request['webhook_url']) &&
                   str_contains($request['webhook_url'], '/api/webhooks/super-walletz');
        });
    }

    public function test_gateway_timeout_handling()
    {
        // Arrange
        $paymentRequest = new PaymentRequestDTO(
            transactionId: 'test-tx-123',
            amount: 5000,
            gateway: PaymentGateway::SUPER_WALLETZ
        );

        Http::fake([
            'http://super-walletz:3002/payment' => Http::response([], 408) // Timeout
        ]);

        // Act
        $result = $this->gateway->processPayment($paymentRequest);

        // Assert
        $this->assertInstanceOf(PaymentResponseDTO::class, $result);
        $this->assertFalse($result->success);
        $this->assertEquals(PaymentStatus::FAILED, $result->status);
        $this->assertStringContainsString('timeout', strtolower($result->message));
    }

    public function test_gateway_server_error_handling()
    {
        // Arrange
        $paymentRequest = new PaymentRequestDTO(
            transactionId: 'test-tx-123',
            amount: 5000,
            gateway: PaymentGateway::SUPER_WALLETZ
        );

        Http::fake([
            'http://super-walletz:3002/payment' => Http::response(['error' => 'Internal server error'], 500)
        ]);

        // Act
        $result = $this->gateway->processPayment($paymentRequest);

        // Assert
        $this->assertInstanceOf(PaymentResponseDTO::class, $result);
        $this->assertFalse($result->success);
        $this->assertEquals(PaymentStatus::FAILED, $result->status);
        $this->assertStringContainsString('server error', strtolower($result->message));
    }

    public function test_network_connection_error()
    {
        // Arrange
        $paymentRequest = new PaymentRequestDTO(
            transactionId: 'test-tx-123',
            amount: 5000,
            gateway: PaymentGateway::SUPER_WALLETZ
        );

        Http::fake([
            'http://super-walletz:3002/payment' => function () {
                throw new \Exception('Connection refused');
            }
        ]);

        // Act & Assert
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Connection refused');

        $this->gateway->processPayment($paymentRequest);
    }

    public function test_minimum_amount_validation()
    {
        // Arrange
        $paymentRequest = new PaymentRequestDTO(
            transactionId: 'test-tx-123',
            amount: 99, // $0.99 - below minimum of $1.00
            gateway: PaymentGateway::SUPER_WALLETZ
        );

        // Act & Assert
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Minimum amount');

        $this->gateway->processPayment($paymentRequest);
    }

    public function test_maximum_amount_validation()
    {
        // Arrange
        $paymentRequest = new PaymentRequestDTO(
            transactionId: 'test-tx-123',
            amount: 500001, // $5,000.01 - above maximum of $5,000.00
            gateway: PaymentGateway::SUPER_WALLETZ
        );

        // Act & Assert
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Maximum amount');

        $this->gateway->processPayment($paymentRequest);
    }

    public function test_payment_request_includes_all_required_fields()
    {
        // Arrange
        $paymentRequest = new PaymentRequestDTO(
            transactionId: 'test-tx-123',
            amount: 2500, // $25.00
            gateway: PaymentGateway::SUPER_WALLETZ
        );

        $mockResponse = [
            'status' => 'processing',
            'transaction_id' => 'sw-tx-456',
            'message' => 'Payment submitted'
        ];

        Http::fake([
            'http://super-walletz:3002/payment' => Http::response($mockResponse, 202)
        ]);

        // Act
        $this->gateway->processPayment($paymentRequest);

        // Assert - verify all required fields are present
        Http::assertSent(function ($request) {
            return isset($request['transaction_id']) &&
                   isset($request['amount']) &&
                   isset($request['webhook_url']) &&
                   $request['transaction_id'] === 'test-tx-123' &&
                   $request['amount'] === 25.00;
        });
    }
}
