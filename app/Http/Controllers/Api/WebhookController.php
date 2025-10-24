<?php

namespace App\Http\Controllers\Api;

use App\Enum\PaymentGateway;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProcessWebhookRequest;
use App\Services\WebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function __construct(
        private WebhookService $webhookService
    ) {}

    /**
     * Handle SuperWalletz webhook.
     */
    public function handleSuperWalletzWebhook(ProcessWebhookRequest $request): JsonResponse
    {
        try {
            $payload = $request->getWebhookPayload();
            $headers = $request->getWebhookHeaders();
            $signature = $request->getWebhookSignature();

            Log::info('SuperWalletz webhook received', [
                'payload' => $payload,
                'signature' => $signature ? 'present' : 'missing',
            ]);

            // Process webhook
            $webhook = $this->webhookService->processWebhook(
                PaymentGateway::SUPER_WALLETZ,
                $payload,
                $headers,
                $signature
            );

            return response()->json([
                'success' => true,
                'message' => 'Webhook processed successfully',
                'webhook_id' => $webhook->webhook_uuid,
            ], 200);

        } catch (\InvalidArgumentException $e) {
            Log::warning('SuperWalletz webhook validation failed', [
                'error' => $e->getMessage(),
                'payload' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);

        } catch (\Throwable $e) {
            Log::error('SuperWalletz webhook processing failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'payload' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Internal server error',
            ], 500);
        }
    }

    /**
     * Handle generic webhook (with gateway parameter).
     */
    public function handleGenericWebhook(ProcessWebhookRequest $request, string $gateway): JsonResponse
    {
        try {
            $paymentGateway = $request->getGateway();
            
            if (!$paymentGateway) {
                return response()->json([
                    'success' => false,
                    'message' => "Unsupported gateway: {$gateway}",
                ], 400);
            }

            // Check if gateway supports webhooks
            if (!$paymentGateway->supportsWebhooks()) {
                return response()->json([
                    'success' => false,
                    'message' => "Gateway {$gateway} does not support webhooks",
                ], 400);
            }

            $payload = $request->getWebhookPayload();
            $headers = $request->getWebhookHeaders();
            $signature = $request->getWebhookSignature();

            Log::info("Webhook received for {$gateway}", [
                'payload' => $payload,
                'signature' => $signature ? 'present' : 'missing',
            ]);

            // Process webhook
            $webhook = $this->webhookService->processWebhook(
                $paymentGateway,
                $payload,
                $headers,
                $signature
            );

            return response()->json([
                'success' => true,
                'message' => 'Webhook processed successfully',
                'webhook_id' => $webhook->webhook_uuid,
            ], 200);

        } catch (\InvalidArgumentException $e) {
            Log::warning("Webhook validation failed for {$gateway}", [
                'error' => $e->getMessage(),
                'payload' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);

        } catch (\Throwable $e) {
            Log::error("Webhook processing failed for {$gateway}", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'payload' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Internal server error',
            ], 500);
        }
    }

    /**
     * Get webhook statistics.
     */
    public function getWebhookStats(Request $request): JsonResponse
    {
        try {
            $from = $request->get('from') ? new \DateTime($request->get('from')) : null;
            $to = $request->get('to') ? new \DateTime($request->get('to')) : null;

            $stats = $this->webhookService->getWebhookStats($from, $to);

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
     * Get pending webhooks for manual processing.
     */
    public function getPendingWebhooks(Request $request): JsonResponse
    {
        try {
            $limit = $request->get('limit', 50);
            $pendingWebhooks = $this->webhookService->getPendingWebhooks($limit);

            return response()->json([
                'success' => true,
                'data' => $pendingWebhooks->map(function ($webhook) {
                    return [
                        'webhook_id' => $webhook->webhook_uuid,
                        'gateway' => $webhook->gateway,
                        'event_type' => $webhook->event_type,
                        'retry_count' => $webhook->retry_count,
                        'created_at' => $webhook->created_at,
                        'processing_error' => $webhook->processing_error,
                    ];
                }),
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
     * Retry a specific webhook manually.
     */
    public function retryWebhook(string $webhookUuid): JsonResponse
    {
        try {
            $webhook = \App\Models\PaymentWebhook::where('webhook_uuid', $webhookUuid)->first();

            if (!$webhook) {
                return response()->json([
                    'success' => false,
                    'message' => 'Webhook not found',
                ], 404);
            }

            $this->webhookService->retryWebhook($webhook);

            return response()->json([
                'success' => true,
                'message' => 'Webhook retry initiated successfully',
            ]);

        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);

        } catch (\Throwable $e) {
            Log::error('Manual webhook retry failed', [
                'webhook_uuid' => $webhookUuid,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'An unexpected error occurred',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }
}
