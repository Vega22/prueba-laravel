<?php

namespace App\Http\Controllers\Api;

use App\DTOs\CreateTransactionDTO;
use App\Enum\PaymentGateway;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreatePaymentRequest;
use App\Services\PaymentService;
use App\Services\TransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    public function __construct(
        private PaymentService $paymentService,
        private TransactionService $transactionService
    ) {}

    /**
     * Create a new payment.
     */
    public function createPayment(CreatePaymentRequest $request): JsonResponse
    {
        try {
            // Create transaction DTO from validated request
            $createTransactionDTO = $request->toDTO();

            // Additional validation with business rules
            $validationErrors = $this->paymentService->validatePaymentRequest($createTransactionDTO);
            
            if (!empty($validationErrors)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Payment validation failed',
                    'errors' => $validationErrors,
                ], 422);
            }

            // Process payment
            $paymentResponse = $this->paymentService->processPayment($createTransactionDTO);

            $statusCode = $paymentResponse->success ? 201 : 400;

            return response()->json([
                'success' => $paymentResponse->success,
                'message' => $paymentResponse->message ?? ($paymentResponse->success ? 'Payment processed successfully' : 'Payment failed'),
                'data' => [
                    'transaction_id' => $paymentResponse->transactionId,
                    'external_transaction_id' => $paymentResponse->externalTransactionId,
                    'status' => $paymentResponse->status,
                    'gateway' => $paymentResponse->gateway?->value,
                    'response_time' => $paymentResponse->responseTime,
                ],
            ], $statusCode);

        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'An unexpected error occurred',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Get payment status by transaction ID.
     */
    public function getPaymentStatus(string $transactionId): JsonResponse
    {
        try {
            $paymentStatus = $this->paymentService->getPaymentStatus($transactionId);

            if (!$paymentStatus) {
                return response()->json([
                    'success' => false,
                    'message' => 'Transaction not found',
                ], 404);
            }

            return response()->json([
                'success' => true,
                'data' => $paymentStatus,
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'An unexpected error occurred',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Retry a failed payment.
     */
    public function retryPayment(string $transactionId): JsonResponse
    {
        try {
            $paymentResponse = $this->paymentService->retryPayment($transactionId);

            $statusCode = $paymentResponse->success ? 200 : 400;

            return response()->json([
                'success' => $paymentResponse->success,
                'message' => $paymentResponse->message ?? ($paymentResponse->success ? 'Payment retry processed successfully' : 'Payment retry failed'),
                'data' => [
                    'transaction_id' => $paymentResponse->transactionId,
                    'external_transaction_id' => $paymentResponse->externalTransactionId,
                    'status' => $paymentResponse->status,
                    'gateway' => $paymentResponse->gateway?->value,
                    'response_time' => $paymentResponse->responseTime,
                ],
            ], $statusCode);

        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'An unexpected error occurred',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Get user's transaction history.
     */
    public function getTransactionHistory(Request $request, int $userId): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'limit' => 'nullable|integer|min:1|max:100',
                'page' => 'nullable|integer|min:1',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $limit = $request->get('limit', 20);
            $transactions = $this->transactionService->getTransactionsByUserId($userId, $limit);

            return response()->json([
                'success' => true,
                'data' => [
                    'transactions' => $transactions->items(),
                    'pagination' => [
                        'current_page' => $transactions->currentPage(),
                        'last_page' => $transactions->lastPage(),
                        'per_page' => $transactions->perPage(),
                        'total' => $transactions->total(),
                        'from' => $transactions->firstItem(),
                        'to' => $transactions->lastItem(),
                    ],
                ],
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'An unexpected error occurred',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Get transaction statistics for a user.
     */
    public function getTransactionStats(int $userId): JsonResponse
    {
        try {
            $stats = $this->transactionService->getTransactionStats($userId);

            return response()->json([
                'success' => true,
                'data' => $stats,
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'An unexpected error occurred',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Get available payment gateways.
     */
    public function getAvailableGateways(): JsonResponse
    {
        try {
            $gateways = $this->paymentService->getAvailableGateways();

            return response()->json([
                'success' => true,
                'data' => $gateways,
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'An unexpected error occurred',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Get payment statistics for dashboard.
     */
    public function getPaymentStats(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'from' => 'nullable|date',
                'to' => 'nullable|date|after_or_equal:from',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $from = $request->get('from') ? new \DateTime($request->get('from')) : null;
            $to = $request->get('to') ? new \DateTime($request->get('to')) : null;

            $stats = $this->paymentService->getPaymentStats($from, $to);

            return response()->json([
                'success' => true,
                'data' => $stats,
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'An unexpected error occurred',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }
}
