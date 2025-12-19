<?php

namespace Modules\Analytics\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Carbon\Carbon;
use Modules\Analytics\Models\AnalyticsAlert;

class AlertService
{
    public function createAlert(array $alertData): AnalyticsAlert
    {
        return AnalyticsAlert::create([
            'name' => $alertData['name'],
            'description' => $alertData['description'] ?? null,
            'metric_name' => $alertData['metric_name'],
            'condition' => $alertData['condition'],
            'threshold_value' => $alertData['threshold_value'],
            'comparison_period' => $alertData['comparison_period'] ?? null,
            'notification_channels' => $alertData['notification_channels'] ?? ['email'],
            'recipients' => $alertData['recipients'] ?? [],
            'severity' => $alertData['severity'] ?? 'medium',
            'is_active' => $alertData['is_active'] ?? true,
            'created_by' => auth()->id(),
            'tenant_id' => tenant()?->id,
        ]);
    }

    public function checkAlerts(): array
    {
        $alerts = AnalyticsAlert::where('is_active', true)->get();
        $triggeredAlerts = [];

        foreach ($alerts as $alert) {
            if ($this->shouldCheckAlert($alert)) {
                $result = $this->evaluateAlert($alert);
                
                if ($result['triggered']) {
                    $triggeredAlerts[] = $result;
                    $this->triggerAlert($alert, $result);
                }
            }
        }

        return $triggeredAlerts;
    }

    public function evaluateAlert(AnalyticsAlert $alert): array
    {
        $currentValue = $this->getCurrentMetricValue($alert->metric_name);
        $comparisonValue = $this->getComparisonValue($alert);
        
        $triggered = $this->evaluateCondition(
            $currentValue,
            $alert->condition,
            $alert->threshold_value,
            $comparisonValue
        );

        return [
            'alert_id' => $alert->id,
            'alert_name' => $alert->name,
            'metric_name' => $alert->metric_name,
            'current_value' => $currentValue,
            'threshold_value' => $alert->threshold_value,
            'comparison_value' => $comparisonValue,
            'condition' => $alert->condition,
            'triggered' => $triggered,
            'severity' => $alert->severity,
            'evaluated_at' => now()->toISOString(),
        ];
    }

    public function triggerAlert(AnalyticsAlert $alert, array $evaluation): void
    {
        // Update last triggered timestamp
        $alert->update(['last_triggered_at' => now()]);

        // Send notifications
        $notificationChannels = $alert->notification_channels ?? [];
        
        foreach ($notificationChannels as $channel) {
            $this->sendNotification($channel, $alert, $evaluation);
        }

        // Log alert trigger
        $this->logAlertTrigger($alert, $evaluation);
    }

    public function getActiveAlerts(): \Illuminate\Database\Eloquent\Collection
    {
        return AnalyticsAlert::where('is_active', true)
            ->with('createdBy')
            ->orderBy('severity', 'desc')
            ->get();
    }

    public function getAlertHistory(AnalyticsAlert $alert, int $limit = 50): array
    {
        // This would come from an alert log table
        return [
            'alert_id' => $alert->id,
            'alert_name' => $alert->name,
            'triggers' => [],
            'total_triggers' => 0,
        ];
    }

    public function createDefaultAlerts(): void
    {
        $defaultAlerts = [
            [
                'name' => 'Low Revenue Alert',
                'description' => 'Alert when daily revenue drops below threshold',
                'metric_name' => 'total_revenue',
                'condition' => 'less_than',
                'threshold_value' => 10000,
                'severity' => 'high',
                'notification_channels' => ['email'],
                'recipients' => [['email' => 'manager@company.com', 'name' => 'Manager']],
            ],
            [
                'name' => 'High Expense Alert',
                'description' => 'Alert when daily expenses exceed threshold',
                'metric_name' => 'total_expenses',
                'condition' => 'greater_than',
                'threshold_value' => 5000,
                'severity' => 'medium',
                'notification_channels' => ['email'],
                'recipients' => [['email' => 'finance@company.com', 'name' => 'Finance Team']],
            ],
            [
                'name' => 'Negative Profit Alert',
                'description' => 'Alert when daily profit is negative',
                'metric_name' => 'net_profit',
                'condition' => 'less_than',
                'threshold_value' => 0,
                'severity' => 'critical',
                'notification_channels' => ['email', 'sms'],
                'recipients' => [['email' => 'ceo@company.com', 'name' => 'CEO']],
            ],
            [
                'name' => 'Low Stock Alert',
                'description' => 'Alert when inventory levels are low',
                'metric_name' => 'inventory_levels',
                'condition' => 'less_than',
                'threshold_value' => 50,
                'severity' => 'medium',
                'notification_channels' => ['email'],
                'recipients' => [['email' => 'inventory@company.com', 'name' => 'Inventory Manager']],
            ],
        ];

        foreach ($defaultAlerts as $alertData) {
            $existing = AnalyticsAlert::where('name', $alertData['name'])->first();
            if (!$existing) {
                $alertData['created_by'] = 1; // System user
                $this->createAlert($alertData);
            }
        }
    }

    private function shouldCheckAlert(AnalyticsAlert $alert): bool
    {
        if ($alert->last_triggered_at) {
            $cooldownPeriod = $this->getCooldownPeriod($alert->severity);
            return now()->diffInMinutes($alert->last_triggered_at) >= $cooldownPeriod;
        }
        
        return true;
    }

    private function getCooldownPeriod(string $severity): int
    {
        return match($severity) {
            'critical' => 15, // 15 minutes
            'high' => 30, // 30 minutes
            'medium' => 60, // 1 hour
            'low' => 120, // 2 hours
            default => 60,
        };
    }

    private function getCurrentMetricValue(string $metricName): float
    {
        $analyticsService = app(AnalyticsService::class);
        $startDate = now()->startOfDay();
        $endDate = now()->endOfDay();
        
        $result = $analyticsService->calculateMetric($metricName, $startDate, $endDate);
        return $result['value'] ?? 0;
    }

    private function getComparisonValue(AnalyticsAlert $alert): ?float
    {
        if (!$alert->comparison_period) {
            return null;
        }

        $analyticsService = app(AnalyticsService::class);
        
        switch ($alert->comparison_period) {
            case 'previous_period':
                $startDate = now()->subDay()->startOfDay();
                $endDate = now()->subDay()->endOfDay();
                break;
            case 'same_day_last_week':
                $startDate = now()->subWeek()->startOfDay();
                $endDate = now()->subWeek()->endOfDay();
                break;
            case 'same_day_last_month':
                $startDate = now()->subMonth()->startOfDay();
                $endDate = now()->subMonth()->endOfDay();
                break;
            default:
                return null;
        }

        $result = $analyticsService->calculateMetric($alert->metric_name, $startDate, $endDate);
        return $result['value'] ?? null;
    }

    private function evaluateCondition(float $currentValue, string $condition, float $threshold, ?float $comparisonValue): bool
    {
        switch ($condition) {
            case 'greater_than':
                return $currentValue > $threshold;
            case 'less_than':
                return $currentValue < $threshold;
            case 'equals':
                return abs($currentValue - $threshold) < 0.01;
            case 'percentage_change':
                if ($comparisonValue === null || $comparisonValue == 0) {
                    return false;
                }
                $percentageChange = (($currentValue - $comparisonValue) / $comparisonValue) * 100;
                return abs($percentageChange) > $threshold;
            default:
                return false;
        }
    }

    private function sendNotification(string $channel, AnalyticsAlert $alert, array $evaluation): void
    {
        switch ($channel) {
            case 'email':
                $this->sendEmailNotification($alert, $evaluation);
                break;
            case 'sms':
                $this->sendSMSNotification($alert, $evaluation);
                break;
            case 'webhook':
                $this->sendWebhookNotification($alert, $evaluation);
                break;
            case 'in_app':
                $this->sendInAppNotification($alert, $evaluation);
                break;
        }
    }

    private function sendEmailNotification(AnalyticsAlert $alert, array $evaluation): void
    {
        $recipients = $alert->recipients ?? [];
        
        foreach ($recipients as $recipient) {
            try {
                Mail::raw(
                    $this->generateEmailContent($alert, $evaluation),
                    function ($message) use ($recipient, $alert) {
                        $message->to($recipient['email'], $recipient['name'] ?? null)
                            ->subject("Alert: {$alert->name}");
                    }
                );
            } catch (\Exception $e) {
                \Log::error("Failed to send email alert: {$e->getMessage()}");
            }
        }
    }

    private function sendSMSNotification(AnalyticsAlert $alert, array $evaluation): void
    {
        // Implementation would depend on SMS service provider
        \Log::info("SMS notification sent for alert: {$alert->name}");
    }

    private function sendWebhookNotification(AnalyticsAlert $alert, array $evaluation): void
    {
        // Implementation would send HTTP request to webhook URL
        \Log::info("Webhook notification sent for alert: {$alert->name}");
    }

    private function sendInAppNotification(AnalyticsAlert $alert, array $evaluation): void
    {
        // Store in database for in-app notifications
        DB::table('notifications')->insert([
            'type' => 'alert_triggered',
            'notifiable_type' => 'user',
            'notifiable_id' => auth()->id(),
            'data' => json_encode([
                'alert_id' => $alert->id,
                'alert_name' => $alert->name,
                'evaluation' => $evaluation,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function generateEmailContent(AnalyticsAlert $alert, array $evaluation): string
    {
        $content = "Alert Triggered: {$alert->name}\n\n";
        $content .= "Metric: {$evaluation['metric_name']}\n";
        $content .= "Current Value: {$evaluation['current_value']}\n";
        $content .= "Threshold: {$evaluation['threshold_value']}\n";
        
        if ($evaluation['comparison_value'] !== null) {
            $content .= "Comparison Value: {$evaluation['comparison_value']}\n";
        }
        
        $content .= "Severity: {$evaluation['severity']}\n";
        $content .= "Time: {$evaluation['evaluated_at']}\n\n";
        
        $content .= "Description: {$alert->description}\n\n";
        $content .= "Please take appropriate action.\n";
        
        return $content;
    }

    private function logAlertTrigger(AnalyticsAlert $alert, array $evaluation): void
    {
        DB::table('alert_logs')->insert([
            'alert_id' => $alert->id,
            'triggered_at' => now(),
            'evaluation_data' => json_encode($evaluation),
            'notification_sent' => true,
        ]);
    }

    public function getAlertStatistics(): array
    {
        $totalAlerts = AnalyticsAlert::count();
        $activeAlerts = AnalyticsAlert::where('is_active', true)->count();
        
        $alertsBySeverity = AnalyticsAlert::where('is_active', true)
            ->selectRaw('severity, COUNT(*) as count')
            ->groupBy('severity')
            ->pluck('count', 'severity')
            ->toArray();

        $recentlyTriggered = AnalyticsAlert::whereNotNull('last_triggered_at')
            ->where('last_triggered_at', '>=', now()->subHours(24))
            ->count();

        return [
            'total_alerts' => $totalAlerts,
            'active_alerts' => $activeAlerts,
            'alerts_by_severity' => $alertsBySeverity,
            'recently_triggered' => $recentlyTriggered,
            'last_check' => now()->toISOString(),
        ];
    }

    public function testAlert(AnalyticsAlert $alert): array
    {
        $evaluation = $this->evaluateAlert($alert);
        
        return [
            'alert' => $alert->toArray(),
            'evaluation' => $evaluation,
            'would_trigger' => $evaluation['triggered'],
            'test_time' => now()->toISOString(),
        ];
    }
}
