<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class PaymentRateLimitMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, int $maxAttempts = 10, int $decayMinutes = 60): Response
    {
        $user = $request->user();
        $ip = $request->ip();
        
        // Create rate limit keys for different scenarios
        $userKey = $user ? "payment_attempts:user:{$user->id}" : null;
        $ipKey = "payment_attempts:ip:{$ip}";
        $globalKey = "payment_attempts:global";

        // Check rate limits
        $this->checkRateLimit($userKey, $maxAttempts, $decayMinutes, 'user', $user?->id);
        $this->checkRateLimit($ipKey, $maxAttempts * 2, $decayMinutes, 'ip', $ip);
        $this->checkRateLimit($globalKey, $maxAttempts * 50, $decayMinutes, 'global', 'all');

        // Process the request
        $response = $next($request);

        // Increment counters only for successful validations (status < 500)
        if ($response->getStatusCode() < 500) {
            if ($userKey) {
                $this->incrementCounter($userKey, $decayMinutes);
            }
            $this->incrementCounter($ipKey, $decayMinutes);
            $this->incrementCounter($globalKey, $decayMinutes);
        }

        return $response;
    }

    /**
     * Check rate limit for a specific key.
     */
    private function checkRateLimit(?string $key, int $maxAttempts, int $decayMinutes, string $type, $identifier): void
    {
        if (!$key) {
            return;
        }

        $attempts = Cache::get($key, 0);
        
        if ($attempts >= $maxAttempts) {
            Log::warning('Payment rate limit exceeded', [
                'type' => $type,
                'identifier' => $identifier,
                'attempts' => $attempts,
                'max_attempts' => $maxAttempts,
                'ip' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            throw new TooManyRequestsHttpException(
                $decayMinutes * 60,
                "Too many payment attempts. Please try again in {$decayMinutes} minutes."
            );
        }
    }

    /**
     * Increment the counter for a specific key.
     */
    private function incrementCounter(string $key, int $decayMinutes): void
    {
        $attempts = Cache::get($key, 0);
        Cache::put($key, $attempts + 1, now()->addMinutes($decayMinutes));
    }
}