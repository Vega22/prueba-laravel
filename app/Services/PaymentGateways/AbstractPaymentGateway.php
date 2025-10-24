<?php

namespace App\Services\PaymentGateways;

use App\DTOs\PaymentRequestDTO;
use App\DTOs\PaymentResponseDTO;
use App\Models\PaymentRequest;
use App\Models\Transaction;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

abstract class AbstractPaymentGateway implements PaymentGatewayInterface
{
    protected string $baseUrl;
    protected int $timeout;
    protected int $maxRetryAttempts;
    protected array $supportedCurrencies;

    public function __construct()
    {
        $this->initializeConfiguration();
    }

    /**
     * Initialize gateway-specific configuration.
     */
    abstract protected function initializeConfiguration(): void;

    /**
     * Get the payment endpoint path.
     */
    abstract protected function getPaymentEndpoint(): string;

    /**
     * Process the HTTP response from the gateway.
     */
    abstract protected function processGatewayResponse(
        string $transactionId,
        array $response,
        int $responseTime
    ): PaymentResponseDTO;

    /**
     * {@inheritdoc}
     */
    public function processPayment(PaymentRequestDTO $paymentRequest): PaymentResponseDTO
    {
        $startTime = microtime(true);
        
        try {
            // Log the payment request
            $this->logPaymentRequest($paymentRequest);

            // Make HTTP request to gateway
            $response = $this->makeHttpRequest($paymentRequest);
            
            $responseTime = (int) ((microtime(true) - $startTime) * 1000);
            
            // Process the response
            $paymentResponse = $this->processGatewayResponse(
                $paymentRequest->transactionId,
                $response,
                $responseTime
            );

            // Log the payment response
            $this->logPaymentResponse($paymentRequest, $paymentResponse);

            return $paymentResponse;

        } catch (\Throwable $e) {
            $responseTime = (int) ((microtime(true) - $startTime) * 1000);
            
            Log::error("Payment gateway error for {$this->getName()}", [
                'transaction_id' => $paymentRequest->transactionId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Log failed request
            $this->logFailedRequest($paymentRequest, $e->getMessage(), $responseTime);

            return PaymentResponseDTO::failure(
                transactionId: $paymentRequest->transactionId,
                message: $e->getMessage(),
                responseTime: $responseTime,
                gateway: $paymentRequest->gateway
            );
        }
    }

    /**
     * Make HTTP request to the gateway.
     */
    protected function makeHttpRequest(PaymentRequestDTO $paymentRequest): array
    {
        $url = $this->baseUrl . $this->getPaymentEndpoint();
        $payload = $paymentRequest->getGatewayPayload();

        Log::info("Making payment request to {$this->getName()}", [
            'url' => $url,
            'payload' => $this->sanitizePayload($payload),
        ]);

        $response = Http::timeout($this->timeout)
            ->post($url, $payload);

        if (!$response->successful()) {
            throw new \Exception(
                "Payment gateway returned status {$response->status()}: {$response->body()}"
            );
        }

        // Try to decode as JSON first, fallback to text response
        $jsonResponse = $response->json();
        if ($jsonResponse !== null) {
            return $jsonResponse;
        }

        // If not JSON, return the body as a simple response
        return [
            'status' => $response->successful() ? 'success' : 'failed',
            'message' => $response->body(),
            'raw_response' => $response->body()
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function getSupportedCurrencies(): array
    {
        return $this->supportedCurrencies;
    }

    /**
     * {@inheritdoc}
     */
    public function supportsCurrency(string $currency): bool
    {
        return in_array(strtoupper($currency), $this->supportedCurrencies);
    }

    /**
     * {@inheritdoc}
     */
    public function getTimeout(): int
    {
        return $this->timeout;
    }

    /**
     * {@inheritdoc}
     */
    public function getMaxRetryAttempts(): int
    {
        return $this->maxRetryAttempts;
    }

    /**
     * Log payment request to database.
     */
    protected function logPaymentRequest(PaymentRequestDTO $paymentRequest): void
    {
        if (!config('payments.logging.log_requests', true)) {
            return;
        }

        $transaction = Transaction::where('transaction_uuid', $paymentRequest->transactionId)->first();
        
        if (!$transaction) {
            Log::warning("Transaction not found for payment request", [
                'transaction_id' => $paymentRequest->transactionId,
            ]);
            return;
        }

        PaymentRequest::create([
            'transaction_id' => $transaction->id,
            'gateway' => $this->getName(),
            'method' => 'POST',
            'endpoint' => $this->baseUrl . $this->getPaymentEndpoint(),
            'request_payload' => $this->sanitizePayload($paymentRequest->getGatewayPayload()),
        ]);
    }

    /**
     * Log payment response to database.
     */
    protected function logPaymentResponse(PaymentRequestDTO $request, PaymentResponseDTO $response): void
    {
        if (!config('payments.logging.log_responses', true)) {
            return;
        }

        $transaction = Transaction::where('transaction_uuid', $request->transactionId)->first();
        
        if (!$transaction) {
            return;
        }

        $paymentRequest = PaymentRequest::where('transaction_id', $transaction->id)
            ->where('gateway', $this->getName())
            ->latest()
            ->first();

        if ($paymentRequest) {
            $paymentRequest->markAsSuccessful(
                responsePayload: $this->sanitizePayload($response->rawResponse ?? []),
                responseStatus: $response->success ? 200 : 400,
                responseTime: $response->responseTime ?? 0
            );
        }
    }

    /**
     * Log failed request to database.
     */
    protected function logFailedRequest(PaymentRequestDTO $request, string $error, int $responseTime): void
    {
        $transaction = Transaction::where('transaction_uuid', $request->transactionId)->first();
        
        if (!$transaction) {
            return;
        }

        $paymentRequest = PaymentRequest::where('transaction_id', $transaction->id)
            ->where('gateway', $this->getName())
            ->latest()
            ->first();

        if ($paymentRequest) {
            $paymentRequest->markAsFailed(
                errorMessage: $error,
                responseTime: $responseTime
            );
        }
    }

    /**
     * Remove sensitive information from payload for logging.
     */
    protected function sanitizePayload(array $payload): array
    {
        $sensitiveFields = config('payments.logging.sensitive_fields', []);
        
        foreach ($sensitiveFields as $field) {
            if (isset($payload[$field])) {
                $payload[$field] = '***REDACTED***';
            }
        }

        return $payload;
    }
}