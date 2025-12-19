<?php

namespace Modules\System\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class RateLimitService
{
    public function checkApiRateLimit(string $key, int $limit, int $window = 3600): array
    {
        $cacheKey = "rate_limit:api:{$key}";
        $current = Cache::get($cacheKey, 0);
        
        if ($current >= $limit) {
            return [
                'allowed' => false,
                'remaining' => 0,
                'reset_time' => now()->addSeconds($window)->timestamp,
                'retry_after' => $window,
            ];
        }

        Cache::increment($cacheKey, 1, $window);
        
        return [
            'allowed' => true,
            'remaining' => $limit - $current - 1,
            'reset_time' => now()->addSeconds($window)->timestamp,
            'retry_after' => 0,
        ];
    }

    public function checkLoginRateLimit(string $identifier, int $maxAttempts = 5, int $window = 900): array
    {
        $cacheKey = "rate_limit:login:{$identifier}";
        $attempts = Cache::get($cacheKey, 0);
        
        if ($attempts >= $maxAttempts) {
            return [
                'allowed' => false,
                'attempts' => $attempts,
                'max_attempts' => $maxAttempts,
                'reset_time' => now()->addSeconds($window)->timestamp,
                'retry_after' => $window,
            ];
        }

        Cache::increment($cacheKey, 1, $window);
        
        return [
            'allowed' => true,
            'attempts' => $attempts + 1,
            'max_attempts' => $maxAttempts,
            'remaining_attempts' => $maxAttempts - $attempts - 1,
            'reset_time' => now()->addSeconds($window)->timestamp,
        ];
    }

    public function checkFeatureRateLimit(string $feature, int $userId, int $limit, int $window = 86400): array
    {
        $cacheKey = "rate_limit:feature:{$feature}:user:{$userId}";
        $current = Cache::get($cacheKey, 0);
        
        if ($current >= $limit) {
            return [
                'allowed' => false,
                'feature' => $feature,
                'limit' => $limit,
                'current' => $current,
                'reset_time' => now()->addSeconds($window)->timestamp,
                'retry_after' => $window,
            ];
        }

        Cache::increment($cacheKey, 1, $window);
        
        return [
            'allowed' => true,
            'feature' => $feature,
            'limit' => $limit,
            'current' => $current + 1,
            'remaining' => $limit - $current - 1,
            'reset_time' => now()->addSeconds($window)->timestamp,
        ];
    }

    public function checkTenantRateLimit(int $tenantId, string $action, int $limit, int $window = 3600): array
    {
        $cacheKey = "rate_limit:tenant:{$tenantId}:{$action}";
        $current = Cache::get($cacheKey, 0);
        
        if ($current >= $limit) {
            return [
                'allowed' => false,
                'tenant_id' => $tenantId,
                'action' => $action,
                'limit' => $limit,
                'current' => $current,
                'reset_time' => now()->addSeconds($window)->timestamp,
                'retry_after' => $window,
            ];
        }

        Cache::increment($cacheKey, 1, $window);
        
        return [
            'allowed' => true,
            'tenant_id' => $tenantId,
            'action' => $action,
            'limit' => $limit,
            'current' => $current + 1,
            'remaining' => $limit - $current - 1,
            'reset_time' => now()->addSeconds($window)->timestamp,
        ];
    }

    public function checkIpRateLimit(string $ipAddress, int $limit, int $window = 3600): array
    {
        $cacheKey = "rate_limit:ip:{$ipAddress}";
        $current = Cache::get($cacheKey, 0);
        
        if ($current >= $limit) {
            return [
                'allowed' => false,
                'ip_address' => $ipAddress,
                'limit' => $limit,
                'current' => $current,
                'reset_time' => now()->addSeconds($window)->timestamp,
                'retry_after' => $window,
            ];
        }

        Cache::increment($cacheKey, 1, $window);
        
        return [
            'allowed' => true,
            'ip_address' => $ipAddress,
            'limit' => $limit,
            'current' => $current + 1,
            'remaining' => $limit - $current - 1,
            'reset_time' => now()->addSeconds($window)->timestamp,
        ];
    }

    public function clearRateLimit(string $key): bool
    {
        try {
            Cache::forget($key);
            return true;
        } catch (\Exception $e) {
            Log::error("Failed to clear rate limit for {$key}: " . $e->getMessage());
            return false;
        }
    }

    public function getRateLimitStats(): array
    {
        $patterns = [
            'rate_limit:api:*',
            'rate_limit:login:*',
            'rate_limit:feature:*',
            'rate_limit:tenant:*',
            'rate_limit:ip:*',
        ];

        $stats = [];
        
        foreach ($patterns as $pattern) {
            $keys = Cache::getRedis()->keys($pattern);
            $patternStats = [];

            foreach ($keys as $key) {
                $value = Cache::get($key, 0);
                $ttl = Cache::getRedis()->ttl($key);
                
                $patternStats[] = [
                    'key' => $key,
                    'current_count' => $value,
                    'ttl_seconds' => $ttl,
                    'expires_at' => $ttl > 0 ? now()->addSeconds($ttl)->toDateTimeString() : 'never',
                ];
            }

            $stats[str_replace('*', '', $pattern)] = $patternStats;
        }

        return [
            'rate_limits' => $stats,
            'total_active_limits' => array_sum(array_map('count', $stats)),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function configureRateLimits(): array
    {
        $rateLimits = [
            'api_endpoints' => [
                'public_api' => ['limit' => 1000, 'window' => 3600], // 1000 requests/hour
                'authenticated_api' => ['limit' => 5000, 'window' => 3600], // 5000 requests/hour
                'admin_api' => ['limit' => 10000, 'window' => 3600], // 10000 requests/hour
            ],
            'authentication' => [
                'login_attempts' => ['limit' => 5, 'window' => 900], // 5 attempts/15 minutes
                'password_reset' => ['limit' => 3, 'window' => 3600], // 3 attempts/hour
                'account_creation' => ['limit' => 3, 'window' => 86400], // 3 accounts/day
            ],
            'features' => [
                'report_generation' => ['limit' => 10, 'window' => 3600], // 10 reports/hour
                'data_export' => ['limit' => 5, 'window' => 3600], // 5 exports/hour
                'bulk_operations' => ['limit' => 100, 'window' => 3600], // 100 bulk ops/hour
            ],
            'tenant_limits' => [
                'api_requests' => ['limit' => 10000, 'window' => 3600], // 10000 requests/hour per tenant
                'data_storage' => ['limit' => 10737418240, 'window' => 86400], // 10GB/day
                'user_accounts' => ['limit' => 100, 'window' => 86400], // 100 users/day
            ],
            'ip_limits' => [
                'general_requests' => ['limit' => 10000, 'window' => 3600], // 10000 requests/hour per IP
                'signup_attempts' => ['limit' => 5, 'window' => 3600], // 5 signup attempts/hour per IP
            ],
        ];

        $configured = [];
        
        foreach ($rateLimits as $category => $limits) {
            $configured[$category] = [
                'limits' => $limits,
                'configured' => true,
                'applied_at' => now()->toISOString(),
            ];
        }

        return [
            'rate_limits' => $configured,
            'total_categories' => count($configured),
            'configured_at' => now()->toISOString(),
        ];
    }

    public function detectSuspiciousActivity(): array
    {
        $suspiciousPatterns = [
            'high_frequency_requests' => [
                'threshold' => 1000,
                'window' => 300, // 5 minutes
                'action' => 'temporary_block',
            ],
            'failed_login_attempts' => [
                'threshold' => 20,
                'window' => 1800, // 30 minutes
                'action' => 'account_lockout',
            ],
            'rapid_account_creation' => [
                'threshold' => 10,
                'window' => 3600, // 1 hour
                'action' => 'ip_block',
            ],
            'unusual_api_patterns' => [
                'threshold' => 5000,
                'window' => 3600, // 1 hour
                'action' => 'review_required',
            ],
        ];

        $detected = [];
        
        foreach ($suspiciousPatterns as $pattern => $config) {
            $violations = $this->checkPattern($pattern, $config);
            
            if (!empty($violations)) {
                $detected[$pattern] = [
                    'violations' => $violations,
                    'action' => $config['action'],
                    'severity' => $this->calculateSeverity($violations, $config),
                ];
            }
        }

        return [
            'suspicious_activity' => $detected,
            'total_violations' => array_sum(array_map(fn($p) => count($p['violations']), $detected)),
            'checked_at' => now()->toISOString(),
        ];
    }

    public function applyRateLimitAction(string $action, array $details): bool
    {
        try {
            switch ($action) {
                case 'temporary_block':
                    return $this->applyTemporaryBlock($details);
                case 'account_lockout':
                    return $this->applyAccountLockout($details);
                case 'ip_block':
                    return $this->applyIpBlock($details);
                case 'review_required':
                    return $this->flagForReview($details);
                default:
                    Log::warning("Unknown rate limit action: {$action}");
                    return false;
            }
        } catch (\Exception $e) {
            Log::error("Failed to apply rate limit action {$action}: " . $e->getMessage());
            return false;
        }
    }

    private function checkPattern(string $pattern, array $config): array
    {
        $violations = [];
        
        switch ($pattern) {
            case 'high_frequency_requests':
                $violations = $this->checkHighFrequencyRequests($config);
                break;
            case 'failed_login_attempts':
                $violations = $this->checkFailedLogins($config);
                break;
            case 'rapid_account_creation':
                $violations = $this->checkRapidAccountCreation($config);
                break;
            case 'unusual_api_patterns':
                $violations = $this->checkUnusualApiPatterns($config);
                break;
        }

        return $violations;
    }

    private function checkHighFrequencyRequests(array $config): array
    {
        // Check for IPs making excessive requests
        $violations = [];
        $ipKeys = Cache::getRedis()->keys('rate_limit:ip:*');
        
        foreach ($ipKeys as $key) {
            $count = Cache::get($key, 0);
            if ($count > $config['threshold']) {
                $ip = str_replace('rate_limit:ip:', '', $key);
                $violations[] = [
                    'ip' => $ip,
                    'count' => $count,
                    'threshold' => $config['threshold'],
                ];
            }
        }

        return $violations;
    }

    private function checkFailedLogins(array $config): array
    {
        $violations = [];
        $loginKeys = Cache::getRedis()->keys('rate_limit:login:*');
        
        foreach ($loginKeys as $key) {
            $attempts = Cache::get($key, 0);
            if ($attempts > $config['threshold']) {
                $identifier = str_replace('rate_limit:login:', '', $key);
                $violations[] = [
                    'identifier' => $identifier,
                    'attempts' => $attempts,
                    'threshold' => $config['threshold'],
                ];
            }
        }

        return $violations;
    }

    private function checkRapidAccountCreation(array $config): array
    {
        // This would check account creation patterns
        // Simplified implementation
        return [];
    }

    private function checkUnusualApiPatterns(array $config): array
    {
        // This would analyze API request patterns
        // Simplified implementation
        return [];
    }

    private function calculateSeverity(array $violations, array $config): string
    {
        $maxViolation = max(array_column($violations, 'count'));
        $threshold = $config['threshold'];
        
        if ($maxViolation > $threshold * 3) {
            return 'critical';
        } elseif ($maxViolation > $threshold * 2) {
            return 'high';
        } elseif ($maxViolation > $threshold) {
            return 'medium';
        } else {
            return 'low';
        }
    }

    private function applyTemporaryBlock(array $details): bool
    {
        $ip = $details['violations'][0]['ip'] ?? null;
        if ($ip) {
            $blockKey = "blocked_ip:{$ip}";
            Cache::put($blockKey, true, 3600); // 1 hour block
            Log::info("Temporarily blocked IP: {$ip}");
            return true;
        }
        return false;
    }

    private function applyAccountLockout(array $details): bool
    {
        $identifier = $details['violations'][0]['identifier'] ?? null;
        if ($identifier) {
            $lockoutKey = "locked_account:{$identifier}";
            Cache::put($lockoutKey, true, 1800); // 30 minute lockout
            Log::info("Account locked: {$identifier}");
            return true;
        }
        return false;
    }

    private function applyIpBlock(array $details): bool
    {
        $ip = $details['violations'][0]['ip'] ?? null;
        if ($ip) {
            $blockKey = "blocked_ip:{$ip}";
            Cache::put($blockKey, true, 86400); // 24 hour block
            Log::info("IP blocked: {$ip}");
            return true;
        }
        return false;
    }

    private function flagForReview(array $details): bool
    {
        $reviewKey = "review_needed:" . uniqid();
        Cache::put($reviewKey, $details, 86400); // 24 hour review window
        Log::info("Flagged for review: " . json_encode($details));
        return true;
    }
}
