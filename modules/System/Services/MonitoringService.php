<?php

namespace Modules\System\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Request;
use Carbon\Carbon;

class MonitoringService
{
    public function captureException(\Throwable $exception, array $context = []): string
    {
        $errorId = $this->generateErrorId();
        
        $errorData = [
            'error_id' => $errorId,
            'exception_class' => get_class($exception),
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'trace' => $exception->getTraceAsString(),
            'code' => $exception->getCode(),
            'severity' => $this->determineSeverity($exception),
            'timestamp' => now()->toISOString(),
            'request' => $this->getRequestData(),
            'user' => $this->getUserData(),
            'context' => $context,
            'environment' => config('app.env'),
            'release' => config('app.version', '1.0.0'),
        ];

        $this->storeError($errorData);
        $this->sendAlert($errorData);
        
        return $errorId;
    }

    public function logPerformance(string $operation, float $duration, array $tags = []): void
    {
        $performanceData = [
            'operation' => $operation,
            'duration' => $duration,
            'timestamp' => now()->toISOString(),
            'tags' => $tags,
            'request' => $this->getRequestData(),
            'user' => $this->getUserData(),
        ];

        $this->storePerformanceMetric($performanceData);
        
        // Alert if performance is poor
        if ($duration > 5.0) { // 5 seconds threshold
            $this->sendPerformanceAlert($performanceData);
        }
    }

    public function logUserActivity(string $action, array $data = []): void
    {
        $activityData = [
            'action' => $action,
            'timestamp' => now()->toISOString(),
            'user' => $this->getUserData(),
            'request' => $this->getRequestData(),
            'data' => $data,
            'ip_address' => Request::ip(),
            'user_agent' => Request::userAgent(),
        ];

        $this->storeUserActivity($activityData);
    }

    public function logSystemMetrics(): array
    {
        $metrics = [
            'memory_usage' => memory_get_usage(true),
            'memory_peak' => memory_get_peak_usage(true),
            'cpu_usage' => $this->getCpuUsage(),
            'disk_usage' => $this->getDiskUsage(),
            'active_connections' => $this->getActiveConnections(),
            'queue_sizes' => $this->getQueueSizes(),
            'cache_hit_rate' => $this->getCacheHitRate(),
        ];

        $systemData = [
            'metrics' => $metrics,
            'timestamp' => now()->toISOString(),
            'server' => gethostname(),
        ];

        $this->storeSystemMetrics($systemData);
        
        return $metrics;
    }

    public function getErrorReport(int $hours = 24): array
    {
        $errors = $this->getErrorsByTimeRange($hours);
        
        $summary = [
            'total_errors' => count($errors),
            'critical_errors' => count(array_filter($errors, fn($e) => $e['severity'] === 'critical')),
            'high_errors' => count(array_filter($errors, fn($e) => $e['severity'] === 'high')),
            'medium_errors' => count(array_filter($errors, fn($e) => $e['severity'] === 'medium')),
            'low_errors' => count(array_filter($errors, fn($e) => $e['severity'] === 'low')),
        ];

        $byException = $this->groupErrorsByException($errors);
        $byEndpoint = $this->groupErrorsByEndpoint($errors);
        
        return [
            'period_hours' => $hours,
            'summary' => $summary,
            'by_exception' => $byException,
            'by_endpoint' => $byEndpoint,
            'errors' => $errors,
            'generated_at' => now()->toISOString(),
        ];
    }

    public function getPerformanceReport(int $hours = 24): array
    {
        $metrics = $this->getPerformanceMetricsByTimeRange($hours);
        
        $summary = [
            'total_operations' => count($metrics),
            'average_duration' => array_sum(array_column($metrics, 'duration')) / count($metrics),
            'max_duration' => max(array_column($metrics, 'duration')),
            'min_duration' => min(array_column($metrics, 'duration')),
            'slow_operations' => count(array_filter($metrics, fn($m) => $m['duration'] > 5.0)),
        ];

        $byOperation = $this->groupMetricsByOperation($metrics);
        
        return [
            'period_hours' => $hours,
            'summary' => $summary,
            'by_operation' => $byOperation,
            'metrics' => $metrics,
            'generated_at' => now()->toISOString(),
        ];
    }

    public function getSystemHealthReport(): array
    {
        $metrics = $this->logSystemMetrics();
        
        $health = [
            'overall_status' => $this->calculateOverallHealth($metrics),
            'memory_status' => $this->assessMemoryHealth($metrics['memory_usage']),
            'disk_status' => $this->assessDiskHealth($metrics['disk_usage']),
            'cpu_status' => $this->assessCpuHealth($metrics['cpu_usage']),
            'queue_status' => $this->assessQueueHealth($metrics['queue_sizes']),
            'cache_status' => $this->assessCacheHealth($metrics['cache_hit_rate']),
        ];

        return [
            'health' => $health,
            'metrics' => $metrics,
            'recommendations' => $this->generateHealthRecommendations($health),
            'checked_at' => now()->toISOString(),
        ];
    }

    public function setupAlerting(array $config): array
    {
        $alertRules = [
            'error_rate' => [
                'threshold' => $config['error_rate_threshold'] ?? 5, // 5 errors per minute
                'window' => 300, // 5 minutes
                'severity' => 'high',
                'channels' => ['email', 'slack'],
            ],
            'response_time' => [
                'threshold' => $config['response_time_threshold'] ?? 2000, // 2 seconds
                'window' => 60, // 1 minute
                'severity' => 'medium',
                'channels' => ['slack'],
            ],
            'memory_usage' => [
                'threshold' => $config['memory_threshold'] ?? 80, // 80%
                'window' => 60, // 1 minute
                'severity' => 'high',
                'channels' => ['email'],
            ],
            'disk_usage' => [
                'threshold' => $config['disk_threshold'] ?? 90, // 90%
                'window' => 300, // 5 minutes
                'severity' => 'critical',
                'channels' => ['email', 'slack', 'sms'],
            ],
        ];

        $configured = [];
        
        foreach ($alertRules as $rule => $config) {
            $configured[$rule] = [
                'rule' => $rule,
                'config' => $config,
                'active' => true,
                'configured_at' => now()->toISOString(),
            ];
        }

        return [
            'alert_rules' => $configured,
            'total_rules' => count($configured),
            'configured_at' => now()->toISOString(),
        ];
    }

    private function generateErrorId(): string
    {
        return 'error_' . uniqid() . '_' . time();
    }

    private function determineSeverity(\Throwable $exception): string
    {
        if ($exception instanceof \Error) {
            return 'critical';
        }
        
        $message = strtolower($exception->getMessage());
        
        if (str_contains($message, 'fatal') || str_contains($message, 'critical')) {
            return 'critical';
        } elseif (str_contains($message, 'warning') || str_contains($message, 'deprecated')) {
            return 'medium';
        } elseif (str_contains($message, 'notice') || str_contains($message, 'info')) {
            return 'low';
        } else {
            return 'high';
        }
    }

    private function getRequestData(): array
    {
        return [
            'url' => Request::fullUrl(),
            'method' => Request::method(),
            'ip' => Request::ip(),
            'user_agent' => Request::userAgent(),
            'headers' => Request::header(),
        ];
    }

    private function getUserData(): array
    {
        $user = auth()->user();
        
        if (!$user) {
            return ['authenticated' => false];
        }

        return [
            'authenticated' => true,
            'id' => $user->id,
            'email' => $user->email,
            'tenant_id' => tenant()?->id,
        ];
    }

    private function storeError(array $errorData): void
    {
        $key = "errors:" . date('Y-m-d');
        $errors = Cache::get($key, []);
        $errors[] = $errorData;
        
        // Keep only last 1000 errors
        if (count($errors) > 1000) {
            $errors = array_slice($errors, -1000);
        }
        
        Cache::put($key, $errors, 86400); // 24 hours
    }

    private function storePerformanceMetric(array $performanceData): void
    {
        $key = "performance:" . date('Y-m-d-H');
        $metrics = Cache::get($key, []);
        $metrics[] = $performanceData;
        
        // Keep only last 1000 metrics
        if (count($metrics) > 1000) {
            $metrics = array_slice($metrics, -1000);
        }
        
        Cache::put($key, $metrics, 86400); // 24 hours
    }

    private function storeUserActivity(array $activityData): void
    {
        $key = "activity:" . date('Y-m-d');
        $activities = Cache::get($key, []);
        $activities[] = $activityData;
        
        // Keep only last 1000 activities
        if (count($activities) > 1000) {
            $activities = array_slice($activities, -1000);
        }
        
        Cache::put($key, $activities, 86400); // 24 hours
    }

    private function storeSystemMetrics(array $systemData): void
    {
        $key = "system_metrics:" . date('Y-m-d-H');
        Cache::put($key, $systemData, 86400); // 24 hours
    }

    private function sendAlert(array $data): void
    {
        // In a real implementation, this would send to Slack, email, etc.
        Log::error('ALERT: ' . json_encode($data));
    }

    private function sendPerformanceAlert(array $data): void
    {
        Log::warning('PERFORMANCE ALERT: ' . json_encode($data));
    }

    private function getErrorsByTimeRange(int $hours): array
    {
        $errors = [];
        
        for ($i = 0; $i < $hours; $i++) {
            $key = "errors:" . now()->subHours($i)->format('Y-m-d');
            $dayErrors = Cache::get($key, []);
            $errors = array_merge($errors, $dayErrors);
        }
        
        return $errors;
    }

    private function getPerformanceMetricsByTimeRange(int $hours): array
    {
        $metrics = [];
        
        for ($i = 0; $i < $hours; $i++) {
            $key = "performance:" . now()->subHours($i)->format('Y-m-d-H');
            $hourMetrics = Cache::get($key, []);
            $metrics = array_merge($metrics, $hourMetrics);
        }
        
        return $metrics;
    }

    private function groupErrorsByException(array $errors): array
    {
        $grouped = [];
        
        foreach ($errors as $error) {
            $class = $error['exception_class'];
            if (!isset($grouped[$class])) {
                $grouped[$class] = [
                    'exception_class' => $class,
                    'count' => 0,
                    'severity_levels' => [],
                ];
            }
            $grouped[$class]['count']++;
            $grouped[$class]['severity_levels'][] = $error['severity'];
        }

        foreach ($grouped as &$group) {
            $group['most_common_severity'] = array_count_values($group['severity_levels']);
            arsort($group['most_common_severity']);
            $group['most_common_severity'] = array_key_first($group['most_common_severity']);
        }

        return array_values($grouped);
    }

    private function groupErrorsByEndpoint(array $errors): array
    {
        $grouped = [];
        
        foreach ($errors as $error) {
            $url = $error['request']['url'] ?? 'unknown';
            if (!isset($grouped[$url])) {
                $grouped[$url] = [
                    'endpoint' => $url,
                    'count' => 0,
                    'severity_levels' => [],
                ];
            }
            $grouped[$url]['count']++;
            $grouped[$url]['severity_levels'][] = $error['severity'];
        }

        foreach ($grouped as &$group) {
            $group['most_common_severity'] = array_count_values($group['severity_levels']);
            arsort($group['most_common_severity']);
            $group['most_common_severity'] = array_key_first($group['most_common_severity']);
        }

        return array_values($grouped);
    }

    private function groupMetricsByOperation(array $metrics): array
    {
        $grouped = [];
        
        foreach ($metrics as $metric) {
            $operation = $metric['operation'];
            if (!isset($grouped[$operation])) {
                $grouped[$operation] = [
                    'operation' => $operation,
                    'count' => 0,
                    'total_duration' => 0,
                    'durations' => [],
                ];
            }
            $grouped[$operation]['count']++;
            $grouped[$operation]['total_duration'] += $metric['duration'];
            $grouped[$operation]['durations'][] = $metric['duration'];
        }

        foreach ($grouped as &$group) {
            $group['average_duration'] = $group['total_duration'] / $group['count'];
            $group['max_duration'] = max($group['durations']);
            $group['min_duration'] = min($group['durations']);
        }

        return array_values($grouped);
    }

    private function calculateOverallHealth(array $metrics): string
    {
        $score = 0;
        $factors = 0;

        // Memory health (25% weight)
        if ($metrics['memory_usage'] < 512 * 1024 * 1024) { // < 512MB
            $score += 25;
        } elseif ($metrics['memory_usage'] < 1024 * 1024 * 1024) { // < 1GB
            $score += 15;
        } else {
            $score += 5;
        }
        $factors++;

        // Disk health (25% weight)
        if ($metrics['disk_usage'] < 80) {
            $score += 25;
        } elseif ($metrics['disk_usage'] < 90) {
            $score += 15;
        } else {
            $score += 5;
        }
        $factors++;

        // CPU health (25% weight)
        if ($metrics['cpu_usage'] < 70) {
            $score += 25;
        } elseif ($metrics['cpu_usage'] < 85) {
            $score += 15;
        } else {
            $score += 5;
        }
        $factors++;

        // Cache health (25% weight)
        if ($metrics['cache_hit_rate'] > 90) {
            $score += 25;
        } elseif ($metrics['cache_hit_rate'] > 80) {
            $score += 15;
        } else {
            $score += 5;
        }
        $factors++;

        $percentage = ($score / ($factors * 25)) * 100;

        if ($percentage >= 80) {
            return 'healthy';
        } elseif ($percentage >= 60) {
            return 'warning';
        } else {
            return 'critical';
        }
    }

    private function assessMemoryHealth(int $usage): string
    {
        $usageMB = $usage / 1024 / 1024;
        
        if ($usageMB < 512) {
            return 'excellent';
        } elseif ($usageMB < 1024) {
            return 'good';
        } elseif ($usageMB < 2048) {
            return 'warning';
        } else {
            return 'critical';
        }
    }

    private function assessDiskHealth(array $diskUsage): string
    {
        $maxUsage = max(array_values($diskUsage));
        
        if ($maxUsage < 80) {
            return 'excellent';
        } elseif ($maxUsage < 90) {
            return 'good';
        } elseif ($maxUsage < 95) {
            return 'warning';
        } else {
            return 'critical';
        }
    }

    private function assessCpuHealth(float $usage): string
    {
        if ($usage < 50) {
            return 'excellent';
        } elseif ($usage < 70) {
            return 'good';
        } elseif ($usage < 85) {
            return 'warning';
        } else {
            return 'critical';
        }
    }

    private function assessQueueHealth(array $queueSizes): string
    {
        $totalJobs = array_sum($queueSizes);
        
        if ($totalJobs < 100) {
            return 'excellent';
        } elseif ($totalJobs < 500) {
            return 'good';
        } elseif ($totalJobs < 1000) {
            return 'warning';
        } else {
            return 'critical';
        }
    }

    private function assessCacheHealth(float $hitRate): string
    {
        if ($hitRate > 95) {
            return 'excellent';
        } elseif ($hitRate > 85) {
            return 'good';
        } elseif ($hitRate > 70) {
            return 'warning';
        } else {
            return 'critical';
        }
    }

    private function generateHealthRecommendations(array $health): array
    {
        $recommendations = [];

        if ($health['memory_status'] === 'warning' || $health['memory_status'] === 'critical') {
            $recommendations[] = 'Consider increasing memory allocation or optimizing memory usage';
        }

        if ($health['disk_status'] === 'warning' || $health['disk_status'] === 'critical') {
            $recommendations[] = 'Disk space is running low - consider cleanup or expansion';
        }

        if ($health['cpu_status'] === 'warning' || $health['cpu_status'] === 'critical') {
            $recommendations[] = 'High CPU usage detected - investigate performance bottlenecks';
        }

        if ($health['queue_status'] === 'warning' || $health['queue_status'] === 'critical') {
            $recommendations[] = 'Queue backlog detected - consider scaling workers';
        }

        if ($health['cache_status'] === 'warning' || $health['cache_status'] === 'critical') {
            $recommendations[] = 'Cache hit rate is low - review caching strategy';
        }

        return $recommendations;
    }

    private function getCpuUsage(): float
    {
        // Simplified CPU usage calculation
        $load = sys_getloadavg();
        return $load[0] ?? 0;
    }

    private function getDiskUsage(): array
    {
        $totalSpace = disk_total_space('/');
        $freeSpace = disk_free_space('/');
        $usedSpace = $totalSpace - $freeSpace;
        
        return [
            'total' => $totalSpace,
            'used' => $usedSpace,
            'free' => $freeSpace,
            'usage_percentage' => ($usedSpace / $totalSpace) * 100,
        ];
    }

    private function getActiveConnections(): int
    {
        // Simplified connection count
        return 0;
    }

    private function getQueueSizes(): array
    {
        // This would integrate with queue service
        return [];
    }

    private function getCacheHitRate(): float
    {
        // This would integrate with cache service
        return 85.0;
    }
}
