<?php

namespace Tests\Unit;

use App\DTOs\CreateTransactionDTO;
use App\DTOs\PaymentResponseDTO;
use App\Enum\PaymentGateway;
use App\Enum\PaymentStatus;
use App\Jobs\ProcessPaymentJob;
use App\Models\Transaction;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
use Mockery;

class ProcessPaymentJobTest extends TestCase
{
    use RefreshDatabase;

    private $paymentServiceMock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->paymentServiceMock = Mockery::mock(PaymentService::class);
        $this->app->instance(PaymentService::class, $this->paymentServiceMock);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_successful_job_execution()
    {
        // Arrange
        $user = User::factory()->create();
        $createTransactionDTO = new CreateTransactionDTO(
            userId: $user->id,
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        $paymentResponseDTO = new PaymentResponseDTO(
            success: true,
            transactionId: 'test-tx-123',
            gatewayTransactionId: 'gateway-tx-456',
            status: PaymentStatus::COMPLETED,
            message: 'Payment successful'
        );

        // Mock expectations
        $this->paymentServiceMock
            ->shouldReceive('processPayment')
            ->once()
            ->with(Mockery::type(CreateTransactionDTO::class))
            ->andReturn($paymentResponseDTO);

        // Act
        $job = new ProcessPaymentJob($createTransactionDTO);
        $job->handle($this->paymentServiceMock);

        // Assert - If no exception was thrown, the job succeeded
        $this->assertTrue(true);
    }

    public function test_job_failure_handling()
    {
        // Arrange
        $user = User::factory()->create();
        $createTransactionDTO = new CreateTransactionDTO(
            userId: $user->id,
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        // Mock expectations - simulate payment service failure
        $this->paymentServiceMock
            ->shouldReceive('processPayment')
            ->once()
            ->andThrow(new \Exception('Payment gateway unavailable'));

        // Act & Assert
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Payment gateway unavailable');

        $job = new ProcessPaymentJob($createTransactionDTO);
        $job->handle($this->paymentServiceMock);
    }

    public function test_job_retry_configuration()
    {
        // Arrange
        $user = User::factory()->create();
        $createTransactionDTO = new CreateTransactionDTO(
            userId: $user->id,
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        $job = new ProcessPaymentJob($createTransactionDTO);

        // Assert - verify job configuration
        $this->assertEquals(3, $job->tries); // Should have 3 retry attempts
        $this->assertEquals(120, $job->timeout); // Should have 120 seconds timeout
        $this->assertEquals('payments', $job->queue); // Should use payments queue
    }

    public function test_job_serialization()
    {
        // Arrange
        $user = User::factory()->create();
        $createTransactionDTO = new CreateTransactionDTO(
            userId: $user->id,
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        $job = new ProcessPaymentJob($createTransactionDTO);

        // Act - serialize and unserialize the job
        $serialized = serialize($job);
        $unserialized = unserialize($serialized);

        // Assert - verify the job can be serialized/unserialized correctly
        $this->assertInstanceOf(ProcessPaymentJob::class, $unserialized);
        $this->assertEquals($createTransactionDTO->userId, $unserialized->createTransactionDTO->userId);
        $this->assertEquals($createTransactionDTO->amount, $unserialized->createTransactionDTO->amount);
        $this->assertEquals($createTransactionDTO->gateway, $unserialized->createTransactionDTO->gateway);
    }

    public function test_job_queuing()
    {
        // Arrange
        Queue::fake();
        $user = User::factory()->create();
        $createTransactionDTO = new CreateTransactionDTO(
            userId: $user->id,
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        // Act
        ProcessPaymentJob::dispatch($createTransactionDTO);

        // Assert
        Queue::assertPushed(ProcessPaymentJob::class, function ($job) use ($createTransactionDTO) {
            return $job->createTransactionDTO->userId === $createTransactionDTO->userId &&
                   $job->createTransactionDTO->amount === $createTransactionDTO->amount &&
                   $job->createTransactionDTO->gateway === $createTransactionDTO->gateway;
        });
    }

    public function test_job_queue_assignment()
    {
        // Arrange
        Queue::fake();
        $user = User::factory()->create();
        $createTransactionDTO = new CreateTransactionDTO(
            userId: $user->id,
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        // Act
        ProcessPaymentJob::dispatch($createTransactionDTO);

        // Assert - verify job is pushed to correct queue
        Queue::assertPushedOn('payments', ProcessPaymentJob::class);
    }

    public function test_job_backoff_strategy()
    {
        // Arrange
        $user = User::factory()->create();
        $createTransactionDTO = new CreateTransactionDTO(
            userId: $user->id,
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        $job = new ProcessPaymentJob($createTransactionDTO);

        // Act - get backoff delays
        $backoffDelays = $job->backoff();

        // Assert - verify exponential backoff
        $this->assertIsArray($backoffDelays);
        $this->assertEquals([30, 60, 120], $backoffDelays); // 30s, 1m, 2m
    }

    public function test_job_failed_method()
    {
        // Arrange
        $user = User::factory()->create();
        $createTransactionDTO = new CreateTransactionDTO(
            userId: $user->id,
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        $job = new ProcessPaymentJob($createTransactionDTO);
        $exception = new \Exception('Payment processing failed');

        // Act - call the failed method
        $job->failed($exception);

        // Assert - verify that failed method handles the exception gracefully
        // In a real implementation, this might log the failure or update transaction status
        $this->assertTrue(true);
    }

    public function test_job_with_different_gateways()
    {
        // Test EasyMoney gateway
        $user = User::factory()->create();
        $easyMoneyDTO = new CreateTransactionDTO(
            userId: $user->id,
            amount: 5000,
            gateway: PaymentGateway::EASY_MONEY
        );

        $easyMoneyJob = new ProcessPaymentJob($easyMoneyDTO);
        $this->assertEquals('payments', $easyMoneyJob->queue);

        // Test SuperWalletz gateway
        $superWalletzDTO = new CreateTransactionDTO(
            userId: $user->id,
            amount: 7500,
            gateway: PaymentGateway::SUPER_WALLETZ
        );

        $superWalletzJob = new ProcessPaymentJob($superWalletzDTO);
        $this->assertEquals('payments', $superWalletzJob->queue);
    }

    public function test_job_handles_large_amounts()
    {
        // Arrange
        $user = User::factory()->create();
        $createTransactionDTO = new CreateTransactionDTO(
            userId: $user->id,
            amount: 999999, // Large amount - $9,999.99
            gateway: PaymentGateway::EASY_MONEY
        );

        $paymentResponseDTO = new PaymentResponseDTO(
            success: true,
            transactionId: 'test-tx-123',
            gatewayTransactionId: 'gateway-tx-456',
            status: PaymentStatus::COMPLETED,
            message: 'Large payment processed successfully'
        );

        // Mock expectations
        $this->paymentServiceMock
            ->shouldReceive('processPayment')
            ->once()
            ->andReturn($paymentResponseDTO);

        // Act
        $job = new ProcessPaymentJob($createTransactionDTO);
        $job->handle($this->paymentServiceMock);

        // Assert - Job should handle large amounts without issues
        $this->assertTrue(true);
    }
}
