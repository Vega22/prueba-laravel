<?php

namespace Tests\Unit;

use App\DTOs\CreateTransactionDTO;
use App\DTOs\PaymentRequestDTO;
use App\DTOs\PaymentResponseDTO;
use App\Enum\PaymentGateway;
use App\Enum\PaymentStatus;
use App\Models\Transaction;
use App\Models\User;
use App\Services\PaymentGateways\PaymentGatewayInterface;
use App\Services\PaymentService;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Mockery;

class PaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    private PaymentService $paymentService;
    private $transactionServiceMock;
    private $easyMoneyGatewayMock;
    private $superWalletzGatewayMock;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Crear mocks de los servicios
        $this->transactionServiceMock = Mockery::mock(TransactionService::class);
        $this->easyMoneyGatewayMock = Mockery::mock(PaymentGatewayInterface::class);
        $this->superWalletzGatewayMock = Mockery::mock(PaymentGatewayInterface::class);
        
        // Inyectar los mocks en el servicio
        $this->paymentService = new PaymentService(
            $this->transactionServiceMock,
            $this->easyMoneyGatewayMock,
            $this->superWalletzGatewayMock
        );
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_successful_synchronous_payment_with_easymoney()
    {
        // Arrange
        $user = User::factory()->create();
        $createTransactionDTO = new CreateTransactionDTO(
            userId: $user->id,
            amount: 5000, // $50.00 in cents
            gateway: PaymentGateway::EASY_MONEY
        );

        $transaction = new Transaction([
            'id' => 'test-transaction-id',
            'user_id' => $user->id,
            'amount' => 5000,
            'gateway' => PaymentGateway::EASY_MONEY,
            'status' => PaymentStatus::PENDING
        ]);

        $paymentRequestDTO = new PaymentRequestDTO(
            transactionId: 'test-transaction-id',
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        $paymentResponseDTO = new PaymentResponseDTO(
            success: true,
            transactionId: 'test-transaction-id',
            gatewayTransactionId: 'gateway-tx-123',
            status: PaymentStatus::COMPLETED,
            message: 'Payment successful'
        );

        // Mock expectations
        $this->transactionServiceMock
            ->shouldReceive('createTransaction')
            ->once()
            ->with(Mockery::type(CreateTransactionDTO::class))
            ->andReturn($transaction);

        $this->easyMoneyGatewayMock
            ->shouldReceive('processPayment')
            ->once()
            ->with(Mockery::type(PaymentRequestDTO::class))
            ->andReturn($paymentResponseDTO);

        $this->transactionServiceMock
            ->shouldReceive('updateTransactionFromPaymentResponse')
            ->once()
            ->with($transaction, $paymentResponseDTO)
            ->andReturn($transaction);

        // Act
        $result = $this->paymentService->processPayment($createTransactionDTO);

        // Assert
        $this->assertInstanceOf(PaymentResponseDTO::class, $result);
        $this->assertTrue($result->success);
        $this->assertEquals(PaymentStatus::COMPLETED, $result->status);
        $this->assertEquals('gateway-tx-123', $result->gatewayTransactionId);
    }

    public function test_failed_payment_with_easymoney()
    {
        // Arrange
        $user = User::factory()->create();
        $createTransactionDTO = new CreateTransactionDTO(
            userId: $user->id,
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        $transaction = new Transaction([
            'id' => 'test-transaction-id',
            'user_id' => $user->id,
            'amount' => 5000,
            'gateway' => PaymentGateway::EASY_MONEY,
            'status' => PaymentStatus::PENDING
        ]);

        $paymentResponseDTO = new PaymentResponseDTO(
            success: false,
            transactionId: 'test-transaction-id',
            gatewayTransactionId: null,
            status: PaymentStatus::FAILED,
            message: 'Insufficient funds'
        );

        // Mock expectations
        $this->transactionServiceMock
            ->shouldReceive('createTransaction')
            ->once()
            ->andReturn($transaction);

        $this->easyMoneyGatewayMock
            ->shouldReceive('processPayment')
            ->once()
            ->andReturn($paymentResponseDTO);

        $this->transactionServiceMock
            ->shouldReceive('updateTransactionFromPaymentResponse')
            ->once()
            ->andReturn($transaction);

        // Act
        $result = $this->paymentService->processPayment($createTransactionDTO);

        // Assert
        $this->assertInstanceOf(PaymentResponseDTO::class, $result);
        $this->assertFalse($result->success);
        $this->assertEquals(PaymentStatus::FAILED, $result->status);
        $this->assertEquals('Insufficient funds', $result->message);
    }

    public function test_asynchronous_payment_with_superwalletz()
    {
        // Arrange
        $user = User::factory()->create();
        $createTransactionDTO = new CreateTransactionDTO(
            userId: $user->id,
            amount: 7500, // $75.00 in cents
            gateway: PaymentGateway::SUPER_WALLETZ
        );

        $transaction = new Transaction([
            'id' => 'test-transaction-id',
            'user_id' => $user->id,
            'amount' => 7500,
            'gateway' => PaymentGateway::SUPER_WALLETZ,
            'status' => PaymentStatus::PENDING
        ]);

        $paymentResponseDTO = new PaymentResponseDTO(
            success: true,
            transactionId: 'test-transaction-id',
            gatewayTransactionId: 'gateway-tx-456',
            status: PaymentStatus::PROCESSING,
            message: 'Payment submitted for processing'
        );

        // Mock expectations
        $this->transactionServiceMock
            ->shouldReceive('createTransaction')
            ->once()
            ->andReturn($transaction);

        $this->superWalletzGatewayMock
            ->shouldReceive('processPayment')
            ->once()
            ->andReturn($paymentResponseDTO);

        $this->transactionServiceMock
            ->shouldReceive('updateTransactionFromPaymentResponse')
            ->once()
            ->andReturn($transaction);

        // Act
        $result = $this->paymentService->processPayment($createTransactionDTO);

        // Assert
        $this->assertInstanceOf(PaymentResponseDTO::class, $result);
        $this->assertTrue($result->success);
        $this->assertEquals(PaymentStatus::PROCESSING, $result->status);
        $this->assertEquals('gateway-tx-456', $result->gatewayTransactionId);
        $this->assertEquals('Payment submitted for processing', $result->message);
    }

    public function test_gateway_exception_handling()
    {
        // Arrange
        $user = User::factory()->create();
        $createTransactionDTO = new CreateTransactionDTO(
            userId: $user->id,
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        $transaction = new Transaction([
            'id' => 'test-transaction-id',
            'user_id' => $user->id,
            'amount' => 5000,
            'gateway' => PaymentGateway::EASY_MONEY,
            'status' => PaymentStatus::PENDING
        ]);

        // Mock expectations
        $this->transactionServiceMock
            ->shouldReceive('createTransaction')
            ->once()
            ->andReturn($transaction);

        $this->easyMoneyGatewayMock
            ->shouldReceive('processPayment')
            ->once()
            ->andThrow(new \Exception('Gateway connection error'));

        $this->transactionServiceMock
            ->shouldReceive('markTransactionAsFailed')
            ->once()
            ->with($transaction, 'Gateway connection error');

        // Act & Assert
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Gateway connection error');

        $this->paymentService->processPayment($createTransactionDTO);
    }
}
