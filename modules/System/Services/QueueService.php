<?php

namespace Modules\System\Services;

use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Bus\Batchable;
use Illuminate\Queue\InteractsWithQueue;

class QueueService
{
    public function dispatchEmailJob(string $to, string $subject, string $content, array $attachments = []): void
    {
        Queue::push(new \App\Jobs\SendEmailJob($to, $subject, $content, $attachments));
    }

    public function dispatchReportGenerationJob(string $reportType, array $parameters, int $userId): void
    {
        Queue::push(new \App\Jobs\GenerateReportJob($reportType, $parameters, $userId));
    }

    public function dispatchDataProcessingJob(string $processType, array $data, int $priority = 1): void
    {
        Queue::push(new \App\Jobs\DataProcessingJob($processType, $data), null, $priority);
    }

    public function dispatchBackupJob(string $backupType, array $config): void
    {
        Queue::push(new \App\Jobs\BackupJob($backupType, $config));
    }

    public function dispatchNotificationJob(string $notificationType, array $data, array $recipients): void
    {
        Queue::push(new \App\Jobs\SendNotificationJob($notificationType, $data, $recipients));
    }

    public function createBatch(array $jobs): string
    {
        $batch = \Illuminate\Support\Facades\Bus::batch($jobs);
        return $batch->id;
    }

    public function getQueueStats(): array
    {
        try {
            $redis = Queue::getRedis();
            $queues = ['default', 'emails', 'reports', 'backups', 'notifications'];
            $stats = [];

            foreach ($queues as $queue) {
                $queueStats = $redis->lrange("queues:{$queue}", 0, -1);
                $stats[$queue] = [
                    'pending_jobs' => count($queueStats),
                    'processing_jobs' => $redis->get("queues:{$queue}:processing") ?? 0,
                    'failed_jobs' => $redis->get("queues:{$queue}:failed") ?? 0,
                ];
            }

            return [
                'queues' => $stats,
                'total_pending' => array_sum(array_column($stats, 'pending_jobs')),
                'total_processing' => array_sum(array_column($stats, 'processing_jobs')),
                'total_failed' => array_sum(array_column($stats, 'failed_jobs')),
                'generated_at' => now()->toISOString(),
            ];
        } catch (\Exception $e) {
            Log::error('Failed to get queue stats: ' . $e->getMessage());
            return ['error' => $e->getMessage()];
        }
    }

    public function clearQueue(string $queueName): int
    {
        try {
            $redis = Queue::getRedis();
            $cleared = $redis->del("queues:{$queueName}");
            
            Log::info("Cleared queue: {$queueName}, removed {$cleared} jobs");
            return $cleared;
        } catch (\Exception $e) {
            Log::error("Failed to clear queue {$queueName}: " . $e->getMessage());
            return 0;
        }
    }

    public function retryFailedJobs(string $queueName, int $maxRetries = 3): int
    {
        try {
            $redis = Queue::getRedis();
            $failedJobs = $redis->lrange("queues:{$queueName}:failed", 0, -1);
            $retried = 0;

            foreach ($failedJobs as $jobData) {
                $job = json_decode($jobData, true);
                
                if (($job['attempts'] ?? 0) < $maxRetries) {
                    Queue::push(new \App\Jobs\RetryJob($job));
                    $retried++;
                }
            }

            // Clear failed queue after retrying
            $redis->del("queues:{$queueName}:failed");
            
            Log::info("Retried {$retried} jobs from queue: {$queueName}");
            return $retried;
        } catch (\Exception $e) {
            Log::error("Failed to retry jobs from queue {$queueName}: " . $e->getMessage());
            return 0;
        }
    }

    public function monitorQueueHealth(): array
    {
        $stats = $this->getQueueStats();
        $healthStatus = [];

        foreach ($stats['queues'] as $queue => $data) {
            $healthStatus[$queue] = [
                'status' => $this->determineQueueHealth($data),
                'issues' => $this->identifyQueueIssues($data),
                'recommendations' => $this->getQueueRecommendations($data),
            ];
        }

        return [
            'overall_health' => $this->calculateOverallHealth($healthStatus),
            'queue_health' => $healthStatus,
            'stats' => $stats,
            'checked_at' => now()->toISOString(),
        ];
    }

    public function optimizeQueueConfiguration(): array
    {
        $optimizations = [
            'worker_scaling' => [
                'current_workers' => $this->getCurrentWorkerCount(),
                'recommended_workers' => $this->calculateOptimalWorkers(),
                'scaling_strategy' => 'auto_scale_based_on_queue_size',
            ],
            'queue_prioritization' => [
                'high_priority_queues' => ['emails', 'notifications'],
                'medium_priority_queues' => ['reports'],
                'low_priority_queues' => ['backups', 'data_processing'],
            ],
            'batch_processing' => [
                'batch_size' => 100,
                'batch_timeout' => 300, // 5 minutes
                'max_concurrent_batches' => 5,
            ],
            'memory_optimization' => [
                'memory_limit_per_worker' => '256M',
                'garbage_collection_frequency' => 'per_100_jobs',
            ],
        ];

        return [
            'optimizations' => $optimizations,
            'implemented_at' => now()->toISOString(),
        ];
    }

    private function determineQueueHealth(array $data): string
    {
        $totalJobs = $data['pending_jobs'] + $data['processing_jobs'];
        $failureRate = $data['pending_jobs'] > 0 ? 
            ($data['failed_jobs'] / $totalJobs) * 100 : 0;

        if ($failureRate > 10) {
            return 'critical';
        } elseif ($failureRate > 5) {
            return 'warning';
        } elseif ($totalJobs > 1000) {
            return 'warning';
        } else {
            return 'healthy';
        }
    }

    private function identifyQueueIssues(array $data): array
    {
        $issues = [];

        if ($data['failed_jobs'] > 0) {
            $issues[] = 'Failed jobs detected - check job implementation';
        }

        if ($data['processing_jobs'] > 100) {
            $issues[] = 'High number of processing jobs - possible bottleneck';
        }

        if ($data['pending_jobs'] > 5000) {
            $issues[] = 'Queue backlog growing - consider scaling workers';
        }

        return $issues;
    }

    private function getQueueRecommendations(array $data): array
    {
        $recommendations = [];

        if ($data['failed_jobs'] > 0) {
            $recommendations[] = 'Review failed job logs and fix underlying issues';
        }

        if ($data['pending_jobs'] > 1000) {
            $recommendations[] = 'Scale up workers or implement job batching';
        }

        if ($data['processing_jobs'] > 50) {
            $recommendations[] = 'Optimize job processing time or increase worker count';
        }

        return $recommendations;
    }

    private function calculateOverallHealth(array $healthStatus): string
    {
        $criticalCount = 0;
        $warningCount = 0;

        foreach ($healthStatus as $status) {
            if ($status['status'] === 'critical') {
                $criticalCount++;
            } elseif ($status['status'] === 'warning') {
                $warningCount++;
            }
        }

        if ($criticalCount > 0) {
            return 'critical';
        } elseif ($warningCount > 2) {
            return 'warning';
        } else {
            return 'healthy';
        }
    }

    private function getCurrentWorkerCount(): int
    {
        // This would typically read from supervisor or process manager
        return config('queue.workers', 4);
    }

    private function calculateOptimalWorkers(): int
    {
        $stats = $this->getQueueStats();
        $totalPending = $stats['total_pending'];
        
        // Simple calculation: 1 worker per 100 pending jobs, minimum 2, maximum 20
        return max(2, min(20, ceil($totalPending / 100)));
    }
}
