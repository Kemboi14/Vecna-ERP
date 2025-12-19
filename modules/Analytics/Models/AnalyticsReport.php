<?php

namespace Modules\Analytics\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalyticsReport extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'category',
        'report_config',
        'data_sources',
        'filters',
        'export_options',
        'schedule_type',
        'schedule_config',
        'recipients',
        'is_public',
        'is_active',
        'created_by',
        'tenant_id',
    ];

    protected $casts = [
        'report_config' => 'array',
        'data_sources' => 'array',
        'filters' => 'array',
        'export_options' => 'array',
        'schedule_config' => 'array',
        'recipients' => 'array',
        'is_public' => 'boolean',
        'is_active' => 'boolean',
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

    public function scopePublic($query)
    {
        return $query->where('is_public', true);
    }

    public function scopeByCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    public function scopeScheduled($query)
    {
        return $query->whereNotNull('schedule_type');
    }

    public function scopeForTenant($query)
    {
        return $query->where('tenant_id', tenant()?->id);
    }

    public static function findBySlug(string $slug): ?AnalyticsReport
    {
        return static::where('slug', $slug)->active()->first();
    }

    public function isScheduled(): bool
    {
        return !empty($this->schedule_type);
    }

    public function getScheduleType(): string
    {
        return $this->schedule_type ?? 'manual';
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

    public function getExportFormats(): array
    {
        $exportOptions = $this->export_options ?? [];
        return $exportOptions['formats'] ?? ['pdf', 'excel', 'csv'];
    }

    public function canExport(string $format): bool
    {
        return in_array($format, $this->getExportFormats());
    }

    public function getReportConfig(): array
    {
        return $this->report_config ?? [];
    }

    public function getDataSources(): array
    {
        return $this->data_sources ?? [];
    }

    public function getFilters(): array
    {
        return $this->filters ?? [];
    }

    public function hasFilters(): bool
    {
        return !empty($this->getFilters());
    }

    public function getScheduleConfig(): array
    {
        return $this->schedule_config ?? [];
    }

    public function duplicate(string $newName, string $newSlug): AnalyticsReport
    {
        $newReport = $this->replicate([
            'name',
            'description',
            'category',
            'report_config',
            'data_sources',
            'filters',
            'export_options',
        ]);

        $newReport->name = $newName;
        $newReport->slug = $newSlug;
        $newReport->schedule_type = null;
        $newReport->schedule_config = null;
        $newReport->recipients = [];
        $newReport->created_by = auth()->id();
        $newReport->save();

        return $newReport;
    }

    public function generateReport(array $parameters = []): array
    {
        $reportService = app(\Modules\Analytics\Services\ReportService::class);
        return $reportService->generateReport($this, $parameters);
    }

    public function exportReport(string $format, array $parameters = []): string
    {
        $reportService = app(\Modules\Analytics\Services\ReportService::class);
        return $reportService->exportReport($this, $format, $parameters);
    }

    public function scheduleReport(): void
    {
        if (!$this->isScheduled()) {
            return;
        }

        $reportService = app(\Modules\Analytics\Services\ReportService::class);
        $reportService->scheduleReport($this);
    }

    public function getLastRun(): ?Carbon
    {
        // This would come from a report execution log table
        return null;
    }

    public function getNextRun(): ?Carbon
    {
        if (!$this->isScheduled()) {
            return null;
        }

        $scheduleConfig = $this->getScheduleConfig();
        $lastRun = $this->getLastRun();

        if (!$lastRun) {
            return now();
        }

        switch ($this->schedule_type) {
            case 'daily':
                return $lastRun->addDay();
            case 'weekly':
                return $lastRun->addWeek();
            case 'monthly':
                return $lastRun->addMonth();
            default:
                return null;
        }
    }

    public function isDue(): bool
    {
        $nextRun = $this->getNextRun();
        return $nextRun && $nextRun->isPast();
    }

    public function getExecutionHistory(int $limit = 10): array
    {
        // This would come from a report execution log table
        return [];
    }
}
