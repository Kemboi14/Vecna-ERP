<?php

namespace Modules\Analytics\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalyticsAlert extends Model
{
    protected $fillable = [
        'name',
        'description',
        'metric_name',
        'condition',
        'threshold_value',
        'comparison_period',
        'notification_channels',
        'recipients',
        'severity',
        'is_active',
        'last_triggered_at',
        'created_by',
        'tenant_id',
    ];

    protected $casts = [
        'threshold_value' => 'decimal:2',
        'notification_channels' => 'array',
        'recipients' => 'array',
        'is_active' => 'boolean',
        'last_triggered_at' => 'datetime',
    ];

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(\Modules\Core\Models\Tenant::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeBySeverity($query, string $severity)
    {
        return $query->where('severity', $severity);
    }

    public function scopeByMetric($query, string $metricName)
    {
        return $query->where('metric_name', $metricName);
    }

    public function scopeForTenant($query)
    {
        return $query->where('tenant_id', tenant()?->id);
    }

    public function getNotificationChannels(): array
    {
        return $this->notification_channels ?? ['email'];
    }

    public function hasNotificationChannel(string $channel): bool
    {
        return in_array($channel, $this->getNotificationChannels());
    }

    public function addNotificationChannel(string $channel): void
    {
        $channels = $this->getNotificationChannels();
        if (!in_array($channel, $channels)) {
            $channels[] = $channel;
            $this->update(['notification_channels' => $channels]);
        }
    }

    public function removeNotificationChannel(string $channel): void
    {
        $channels = $this->getNotificationChannels();
        $channels = array_filter($channels, fn($c) => $c !== $channel);
        $this->update(['notification_channels' => array_values($channels)]);
    }

    public function getRecipients(): array
    {
        return $this->recipients ?? [];
    }

    public function hasRecipients(): bool
    {
        return !empty($this->getRecipients());
    }

    public function addRecipient(string $email, string $name = null): void
    {
        $recipients = $this->getRecipients();
        $recipients[] = [
            'email' => $email,
            'name' => $name,
        ];
        $this->update(['recipients' => $recipients]);
    }

    public function removeRecipient(string $email): void
    {
        $recipients = $this->getRecipients();
        $recipients = array_filter($recipients, fn($recipient) => $recipient['email'] !== $email);
        $this->update(['recipients' => array_values($recipients)]);
    }

    public function isCritical(): bool
    {
        return $this->severity === 'critical';
    }

    public function isHigh(): bool
    {
        return $this->severity === 'high';
    }

    public function isMedium(): bool
    {
        return $this->severity === 'medium';
    }

    public function isLow(): bool
    {
        return $this->severity === 'low';
    }

    public function getSeverityColor(): string
    {
        return match($this->severity) {
            'critical' => 'red',
            'high' => 'orange',
            'medium' => 'yellow',
            'low' => 'blue',
            default => 'gray',
        };
    }

    public function getConditionLabel(): string
    {
        return match($this->condition) {
            'greater_than' => 'Greater Than',
            'less_than' => 'Less Than',
            'equals' => 'Equals',
            'percentage_change' => 'Percentage Change',
            default => 'Unknown',
        };
    }

    public function getFormattedThreshold(): string
    {
        return match($this->condition) {
            'percentage_change' => $this->threshold_value . '%',
            default => number_format($this->threshold_value, 2),
        };
    }

    public function getLastTriggeredAt(): ?Carbon
    {
        return $this->last_triggered_at;
    }

    public function wasRecentlyTriggered(int $hours = 24): bool
    {
        return $this->last_triggered_at && $this->last_triggered_at->diffInHours(now()) <= $hours;
    }

    public function canBeTriggered(): bool
    {
        if (!$this->is_active) {
            return false;
        }

        if (!$this->hasRecipients()) {
            return false;
        }

        if ($this->wasRecentlyTriggered()) {
            return false;
        }

        return true;
    }

    public function getCooldownPeriod(): int
    {
        return match($this->severity) {
            'critical' => 15, // 15 minutes
            'high' => 30, // 30 minutes
            'medium' => 60, // 1 hour
            'low' => 120, // 2 hours
            default => 60,
        };
    }

    public function getNextTriggerTime(): ?Carbon
    {
        if (!$this->last_triggered_at) {
            return now();
        }

        return $this->last_triggered_at->addMinutes($this->getCooldownPeriod());
    }

    public function isDueForCheck(): bool
    {
        $nextTrigger = $this->getNextTriggerTime();
        return $nextTrigger && $nextTrigger->isPast();
    }

    public function enable(): void
    {
        $this->update(['is_active' => true]);
    }

    public function disable(): void
    {
        $this->update(['is_active' => false]);
    }

    public function trigger(): void
    {
        $this->update(['last_triggered_at' => now()]);
    }

    public function reset(): void
    {
        $this->update(['last_triggered_at' => null]);
    }

    public function getValidationRules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'metric_name' => 'required|string|max:255',
            'condition' => 'required|string|in:greater_than,less_than,equals,percentage_change',
            'threshold_value' => 'required|numeric|min:0',
            'severity' => 'required|string|in:low,medium,high,critical',
            'notification_channels' => 'array',
            'notification_channels.*' => 'string|in:email,sms,webhook,in_app',
            'recipients' => 'array',
            'recipients.*.email' => 'required|email',
            'recipients.*.name' => 'nullable|string|max:255',
        ];
    }

    public static function findByMetric(string $metricName): \Illuminate\Database\Eloquent\Collection
    {
        return static::active()->byMetric($metricName)->get();
    }

    public static function findCriticalAlerts(): \Illuminate\Database\Eloquent\Collection
    {
        return static::active()->bySeverity('critical')->get();
    }

    public static function findRecentlyTriggered(int $hours = 24): \Illuminate\Database\Eloquent\Collection
    {
        return static::whereNotNull('last_triggered_at')
            ->where('last_triggered_at', '>=', now()->subHours($hours))
            ->get();
    }

    public function getEvaluationSummary(): array
    {
        return [
            'name' => $this->name,
            'metric' => $this->metric_name,
            'condition' => $this->getConditionLabel(),
            'threshold' => $this->getFormattedThreshold(),
            'severity' => $this->severity,
            'severity_color' => $this->getSeverityColor(),
            'is_active' => $this->is_active,
            'has_recipients' => $this->hasRecipients(),
            'last_triggered' => $this->last_triggered_at?->toISOString(),
            'can_be_triggered' => $this->canBeTriggered(),
            'next_trigger_time' => $this->getNextTriggerTime()?->toISOString(),
        ];
    }

    public function duplicate(string $newName): AnalyticsAlert
    {
        $newAlert = $this->replicate([
            'name',
            'description',
            'metric_name',
            'condition',
            'threshold_value',
            'comparison_period',
            'notification_channels',
            'recipients',
            'severity',
        ]);

        $newAlert->name = $newName;
        $newAlert->last_triggered_at = null;
        $newAlert->created_by = auth()->id();
        $newAlert->save();

        return $newAlert;
    }
}
