<?php

namespace Tests\Unit;

use App\DTOs\PaymentRequestDTO;
use App\DTOs\PaymentResponseDTO;
use App\Enum\PaymentGateway;
use App\Enum\PaymentStatus;
use App\Services\PaymentGateways\EasyMoneyGateway;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Mockery;

class EasyMoneyGatewayTest extends TestCase
{
    private EasyMoneyGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = new EasyMoneyGateway();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_successful_payment_processing()
    {
        // Arrange
        $paymentRequest = new PaymentRequestDTO(
            transactionId: 'test-tx-123',
            amount: 5000, // $50.00
            gateway: PaymentGateway::EASY_MONEY
        );

        $mockResponse = [
            'status' => 'success',
            'transaction_id' => 'easy-money-tx-456',
            'message' => 'Payment processed successfully'
        ];

        Http::fake([
            'http://easy-money:3001/payment' => Http::response($mockResponse, 200)
        ]);

        // Act
        $result = $this->gateway->processPayment($paymentRequest);

        // Assert
        $this->assertInstanceOf(PaymentResponseDTO::class, $result);
        $this->assertTrue($result->success);
        $this->assertEquals('test-tx-123', $result->transactionId);
        $this->assertEquals('easy-money-tx-456', $result->gatewayTransactionId);
        $this->assertEquals(PaymentStatus::COMPLETED, $result->status);
        $this->assertEquals('Payment processed successfully', $result->message);

        // Verify HTTP request was made correctly
        Http::assertSent(function ($request) {
            return $request->url() === 'http://easy-money:3001/payment' &&
                   $request->method() === 'POST' &&
                   $request['transaction_id'] === 'test-tx-123' &&
                   $request['amount'] === 5000;
        });
    }

    public function test_failed_payment_processing()
    {
        // Arrange
        $paymentRequest = new PaymentRequestDTO(
            transactionId: 'test-tx-123',
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        $mockResponse = [
            'status' => 'failed',
            'message' => 'Insufficient funds'
        ];

        Http::fake([
            'http://easy-money:3001/payment' => Http::response($mockResponse, 400)
        ]);

        // Act
        $result = $this->gateway->processPayment($paymentRequest);

        // Assert
        $this->assertInstanceOf(PaymentResponseDTO::class, $result);
        $this->assertFalse($result->success);
        $this->assertEquals('test-tx-123', $result->transactionId);
        $this->assertNull($result->gatewayTransactionId);
        $this->assertEquals(PaymentStatus::FAILED, $result->status);
        $this->assertEquals('Insufficient funds', $result->message);
    }

    public function test_decimal_amount_conversion_to_cents()
    {
        // Arrange
        $paymentRequest = new PaymentRequestDTO(
            transactionId: 'test-tx-123',
            amount: 1550, // $15.50 in cents, should be converted to integer
            gateway: PaymentGateway::EASY_MONEY
        );

        $mockResponse = [
            'status' => 'success',
            'transaction_id' => 'easy-money-tx-789',
            'message' => 'Payment processed successfully'
        ];

        Http::fake([
            'http://easy-money:3001/payment' => Http::response($mockResponse, 200)
        ]);

        // Act
        $result = $this->gateway->processPayment($paymentRequest);

        // Assert
        $this->assertTrue($result->success);

        // Verify that amount was sent as integer (EasyMoney requirement)
        Http::assertSent(function ($request) {
            return $request['amount'] === 1550 && is_int($request['amount']);
        });
    }

    public function test_gateway_timeout_handling()
    {
        // Arrange
        $paymentRequest = new PaymentRequestDTO(
            transactionId: 'test-tx-123',
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        Http::fake([
            'http://easy-money:3001/payment' => Http::response([], 408) // Timeout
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
            gateway: PaymentGateway::EASY_MONEY
        );

        Http::fake([
            'http://easy-money:3001/payment' => Http::response(['error' => 'Internal server error'], 500)
        ]);

        // Act
        $result = $this->gateway->processPayment($paymentRequest);

        // Assert
        $this->assertInstanceOf(PaymentResponseDTO::class, $result);
        $this->assertFalse($result->success);
        $this->assertEquals(PaymentStatus::FAILED, $result->status);
        $this->assertStringContainsString('server error', strtolower($result->message));
    }

    public function test_invalid_json_response_handling()
    {
        // Arrange
        $paymentRequest = new PaymentRequestDTO(
            transactionId: 'test-tx-123',
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        Http::fake([
            'http://easy-money:3001/payment' => Http::response('Invalid JSON response', 200)
        ]);

        // Act
        $result = $this->gateway->processPayment($paymentRequest);

        // Assert
        $this->assertInstanceOf(PaymentResponseDTO::class, $result);
        $this->assertFalse($result->success);
        $this->assertEquals(PaymentStatus::FAILED, $result->status);
        $this->assertStringContainsString('Invalid response', $result->message);
    }

    public function test_network_connection_error()
    {
        // Arrange
        $paymentRequest = new PaymentRequestDTO(
            transactionId: 'test-tx-123',
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        Http::fake([
            'http://easy-money:3001/payment' => function () {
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
            amount: 50, // $0.50 - below minimum
            gateway: PaymentGateway::EASY_MONEY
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
            amount: 1000001, // $10,000.01 - above maximum
            gateway: PaymentGateway::EASY_MONEY
        );

        // Act & Assert
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Maximum amount');

        $this->gateway->processPayment($paymentRequest);
    }
}
