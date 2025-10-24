<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class ValidateWebhookMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string $gateway = null): Response
    {
        // Get gateway from route parameter if not provided
        if (!$gateway) {
            $gateway = $request->route('gateway') ?? 'unknown';
        }
        
        // Validate IP address
        $this->validateIP($request, $gateway);
        
        // Validate webhook signature
        $this->validateSignature($request, $gateway);
        
        return $next($request);
    }

    /**
     * Validate webhook IP address.
     */
    private function validateIP(Request $request, string $gateway): void
    {
        $clientIP = $request->ip();
        $allowedIPs = config("payments.gateways.{$gateway}.allowed_ips", []);
        
        // Skip IP validation if no IPs configured (for development)
        if (empty($allowedIPs)) {
            Log::info('Webhook IP validation skipped - no IPs configured', [
                'gateway' => $gateway,
                'ip' => $clientIP
            ]);
            return;
        }

        if (!in_array($clientIP, $allowedIPs)) {
            Log::warning('Webhook from unauthorized IP', [
                'gateway' => $gateway,
                'client_ip' => $clientIP,
                'allowed_ips' => $allowedIPs,
                'user_agent' => $request->userAgent(),
            ]);
            
            abort(403, 'Unauthorized IP address');
        }

        Log::info('Webhook IP validation passed', [
            'gateway' => $gateway,
            'ip' => $clientIP
        ]);
    }

    /**
     * Validate webhook signature.
     */
    private function validateSignature(Request $request, string $gateway): void
    {
        $signature = $request->header('X-Signature') ?? $request->header('X-Hub-Signature-256');
        $secret = config("payments.gateways.{$gateway}.webhook_secret");
        
        if (!$secret) {
            Log::warning('Webhook secret not configured', [
                'gateway' => $gateway
            ]);
            return;
        }

        if (!$signature) {
            Log::warning('Webhook signature missing', [
                'gateway' => $gateway,
                'ip' => $request->ip(),
                'headers' => $request->headers->all()
            ]);
            
            abort(401, 'Webhook signature required');
        }

        $payload = $request->getContent();
        $expectedSignature = $this->generateSignature($payload, $secret, $gateway);
        
        if (!$this->verifySignature($signature, $expectedSignature)) {
            Log::warning('Invalid webhook signature', [
                'gateway' => $gateway,
                'ip' => $request->ip(),
                'provided_signature' => $signature,
                'payload_length' => strlen($payload)
            ]);
            
            abort(401, 'Invalid webhook signature');
        }

        Log::info('Webhook signature validation passed', [
            'gateway' => $gateway,
            'ip' => $request->ip()
        ]);
    }

    /**
     * Generate expected signature based on gateway type.
     */
    private function generateSignature(string $payload, string $secret, string $gateway): string
    {
        return match($gateway) {
            'super_walletz' => hash_hmac('sha256', $payload, $secret),
            'easy_money' => hash_hmac('sha1', $payload, $secret),
            default => hash_hmac('sha256', $payload, $secret)
        };
    }

    /**
     * Verify signature using constant-time comparison.
     */
    private function verifySignature(string $provided, string $expected): bool
    {
        // Remove common prefixes
        $provided = $this->cleanSignature($provided);
        $expected = $this->cleanSignature($expected);
        
        return hash_equals($expected, $provided);
    }

    /**
     * Clean signature by removing common prefixes.
     */
    private function cleanSignature(string $signature): string
    {
        // Remove common prefixes like "sha256=", "sha1=", etc.
        if (str_contains($signature, '=')) {
            return explode('=', $signature, 2)[1] ?? $signature;
        }
        
        return $signature;
    }
}