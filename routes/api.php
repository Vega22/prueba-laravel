<?php

use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\WebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group.
|
*/

// Payment routes - protected with authentication and rate limiting
Route::middleware(['auth:sanctum', 'payment.rate_limit:5,60'])->prefix('payments')->group(function () {
    // Create payment - stricter rate limiting + fraud detection
    Route::post('/', [PaymentController::class, 'createPayment'])
        ->middleware('fraud.detect');
    
    // Get available gateways - less restrictive
    Route::get('/gateways', [PaymentController::class, 'getAvailableGateways'])
        ->withoutMiddleware('payment.rate_limit')
        ->middleware('throttle:30,1');
    
    // Get payment statistics - admin only
    Route::get('/stats', [PaymentController::class, 'getPaymentStats'])
        ->middleware('can:view-payment-stats');
    
    // Get payment status - moderate rate limiting
    Route::get('/{transactionId}', [PaymentController::class, 'getPaymentStatus'])
        ->middleware('throttle:20,1');
    
    // Retry payment - strict rate limiting + fraud detection
    Route::post('/{transactionId}/retry', [PaymentController::class, 'retryPayment'])
        ->middleware('fraud.detect');
});

// User transaction routes - protected with authentication
Route::middleware(['auth:sanctum'])->prefix('users/{userId}/transactions')->group(function () {
    // Get user transaction history
    Route::get('/', [PaymentController::class, 'getTransactionHistory'])
        ->middleware('throttle:30,1');
    
    // Get user transaction statistics
    Route::get('/stats', [PaymentController::class, 'getTransactionStats'])
        ->middleware('throttle:10,1');
});

// Webhook routes - public but with validation and rate limiting
Route::prefix('webhooks')->group(function () {
    // SuperWalletz specific webhook
    Route::post('/super-walletz', [WebhookController::class, 'handleSuperWalletzWebhook'])
        ->middleware(['webhook.validate:super_walletz', 'throttle:100,1']);
    
    // Generic webhook handler
    Route::post('/{gateway}', [WebhookController::class, 'handleGenericWebhook'])
        ->middleware(['webhook.validate', 'throttle:100,1']);
    
    // Webhook management routes (protected)
    Route::middleware(['auth:sanctum', 'can:manage-webhooks'])->group(function () {
        // Get webhook statistics
        Route::get('/stats', [WebhookController::class, 'getWebhookStats'])
            ->middleware('throttle:10,1');
        
        // Get pending webhooks
        Route::get('/pending', [WebhookController::class, 'getPendingWebhooks'])
            ->middleware('throttle:10,1');
        
        // Retry specific webhook
        Route::post('/{webhookUuid}/retry', [WebhookController::class, 'retryWebhook'])
            ->middleware('throttle:5,1');
    });
});

// Health check route - no authentication required
Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'timestamp' => now(),
        'service' => 'Payment Integration API',
    ]);
})->middleware('throttle:60,1');