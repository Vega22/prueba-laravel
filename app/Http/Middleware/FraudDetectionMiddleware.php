<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Models\Transaction;
use Symfony\Component\HttpFoundation\Response;

class FraudDetectionMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!config('payments.security.fraud_detection.enabled', true)) {
            return $next($request);
        }

        $user = $request->user();
        $amount = (float) $request->input('amount', 0);
        
        if ($user && $amount > 0) {
            $this->detectFraudulentPatterns($user, $amount, $request);
        }

        return $next($request);
    }

    /**
     * Detect potentially fraudulent patterns.
     */
    private function detectFraudulentPatterns($user, float $amount, Request $request): void
    {
        $fraudConfig = config('payments.security.fraud_detection');
        $suspiciousEvents = [];

        // Check hourly transaction volume
        $hourlyTransactions = $this->getHourlyTransactionCount($user->id);
        if ($hourlyTransactions >= $fraudConfig['max_transactions_per_hour']) {
            $suspiciousEvents[] = "Excessive transactions per hour: {$hourlyTransactions}";
        }

        // Check hourly transaction amount
        $hourlyAmount = $this->getHourlyTransactionAmount($user->id);
        if ($hourlyAmount >= $fraudConfig['max_amount_per_hour']) {
            $suspiciousEvents[] = "Excessive amount per hour: {$hourlyAmount}";
        }

        // Check for round amounts (potential testing)
        if ($amount == floor($amount) && $amount >= 1000) {
            $suspiciousEvents[] = "Suspicious round amount: {$amount}";
        }

        // Check for rapid successive transactions
        $lastTransactionTime = $this->getLastTransactionTime($user->id);
        if ($lastTransactionTime && now()->diffInSeconds($lastTransactionTime) < 30) {
            $suspiciousEvents[] = "Rapid successive transactions";
        }

        // Check for unusual user agent patterns
        if ($this->hasUnusualUserAgent($request->userAgent())) {
            $suspiciousEvents[] = "Unusual user agent pattern";
        }

        // Check for IP reputation
        if ($this->isSuspiciousIP($request->ip())) {
            $suspiciousEvents[] = "Suspicious IP address";
        }

        // Log and potentially block if suspicious activity detected
        if (!empty($suspiciousEvents)) {
            $this->logSuspiciousActivity($user, $amount, $request, $suspiciousEvents);
            
            // For high-risk scenarios, you might want to block the request
            if (count($suspiciousEvents) >= 3) {
                Log::warning('Blocking potentially fraudulent transaction', [
                    'user_id' => $user->id,
                    'amount' => $amount,
                    'ip' => $request->ip(),
                    'events' => $suspiciousEvents
                ]);
                
                abort(429, 'Transaction blocked due to suspicious activity. Please contact support.');
            }
        }
    }

    /**
     * Get number of transactions in the last hour for user.
     */
    private function getHourlyTransactionCount(int $userId): int
    {
        return Transaction::where('user_id', $userId)
            ->where('created_at', '>=', now()->subHour())
            ->count();
    }

    /**
     * Get total amount of transactions in the last hour for user.
     */
    private function getHourlyTransactionAmount(int $userId): float
    {
        return Transaction::where('user_id', $userId)
            ->where('created_at', '>=', now()->subHour())
            ->sum('amount') ?? 0.0;
    }

    /**
     * Get timestamp of last transaction for user.
     */
    private function getLastTransactionTime(int $userId): ?\Carbon\Carbon
    {
        $transaction = Transaction::where('user_id', $userId)
            ->latest()
            ->first();
            
        return $transaction?->created_at;
    }

    /**
     * Check if user agent indicates automated/bot traffic.
     */
    private function hasUnusualUserAgent(?string $userAgent): bool
    {
        if (!$userAgent) {
            return true;
        }

        $botPatterns = [
            'bot', 'crawler', 'spider', 'scraper', 'curl', 'wget', 'python', 'postman'
        ];

        $userAgentLower = strtolower($userAgent);
        
        foreach ($botPatterns as $pattern) {
            if (str_contains($userAgentLower, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if IP address is on suspicious list.
     */
    private function isSuspiciousIP(string $ip): bool
    {
        // This could be enhanced with external IP reputation services
        $suspiciousRanges = [
            '10.0.0.0/8',    // Private networks (might be suspicious for prod)
            '172.16.0.0/12', // Private networks
            '192.168.0.0/16' // Private networks
        ];

        // For production, you'd integrate with services like:
        // - AbuseIPDB
        // - VirusTotal
        // - MaxMind GeoIP
        
        return false; // Simplified for now
    }

    /**
     * Log suspicious activity for further analysis.
     */
    private function logSuspiciousActivity($user, float $amount, Request $request, array $events): void
    {
        Log::warning('Suspicious payment activity detected', [
            'user_id' => $user->id,
            'user_email' => $user->email,
            'amount' => $amount,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'suspicious_events' => $events,
            'timestamp' => now(),
            'request_id' => $request->header('X-Request-ID'),
        ]);

        // Store in cache for pattern analysis
        $cacheKey = "fraud_events:user:{$user->id}";
        $existingEvents = Cache::get($cacheKey, []);
        $existingEvents[] = [
            'timestamp' => now(),
            'events' => $events,
            'amount' => $amount,
            'ip' => $request->ip()
        ];
        
        Cache::put($cacheKey, $existingEvents, now()->addHours(24));
    }
}