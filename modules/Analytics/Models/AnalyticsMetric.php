<?php

namespace Modules\Analytics\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalyticsMetric extends Model
{
    protected $fillable = [
        'name',
        'display_name',
        'description',
        'category',
        'data_type',
        'aggregation',
        'calculation_formula',
        'frequency',
        'is_kpi',
        'target_values',
        'dimensions',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'calculation_formula' => 'array',
        'target_values' => 'array',
        'dimensions' => 'array',
        'is_kpi' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeKPI($query)
    {
        return $query->where('is_kpi', true);
    }

    public function scopeByCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    public function scopeByDataType($query, string $dataType)
    {
        return $query->where('data_type', $dataType);
    }

    public static function findByCategory(string $category): \Illuminate\Database\Eloquent\Collection
    {
        return static::active()->byCategory($category)->get();
    }

    public static function findKPIs(): \Illuminate\Database\Eloquent\Collection
    {
        return static::active()->kpi()->get();
    }

    public function getTargetValue(string $period = 'default'): float
    {
        $targets = $this->target_values ?? [];
        return $targets[$period] ?? 0;
    }

    public function hasTarget(string $period = 'default'): bool
    {
        $targets = $this->target_values ?? [];
        return isset($targets[$period]) && $targets[$period] > 0;
    }

    public function getFormattedValue(float $value): string
    {
        switch ($this->data_type) {
            case 'currency':
                return 'KES ' . number_format($value, 2);
            case 'percentage':
                return number_format($value, 2) . '%';
            case 'count':
                return number_format($value, 0);
            case 'numeric':
            default:
                return number_format($value, 2);
        }
    }

    public function getUnit(): string
    {
        switch ($this->data_type) {
            case 'currency':
                return 'KES';
            case 'percentage':
                return '%';
            case 'count':
                return 'count';
            case 'numeric':
            default:
                return '';
        }
    }

    public function isRealTime(): bool
    {
        return $this->frequency === 'real-time';
    }

    public function isScheduled(): bool
    {
        return in_array($this->frequency, ['hourly', 'daily', 'weekly', 'monthly']);
    }

    public function getScheduleInterval(): ?string
    {
        return $this->isScheduled() ? $this->frequency : null;
    }

    public function canBeCalculated(): bool
    {
        return !empty($this->calculation_formula) || $this->name;
    }

    public function getAvailableDimensions(): array
    {
        return $this->dimensions ?? [];
    }

    public function hasDimension(string $dimension): bool
    {
        return in_array($dimension, $this->getAvailableDimensions());
    }

    public function getCalculationMethod(): string
    {
        return $this->aggregation ?? 'sum';
    }

    public function isAggregatable(): bool
    {
        return in_array($this->aggregation, ['sum', 'avg', 'count', 'min', 'max']);
    }

    public function getValidationRules(): array
    {
        $rules = [
            'name' => 'required|string|max:255|unique:analytics_metrics,name,' . $this->id,
            'display_name' => 'required|string|max:255',
            'category' => 'required|string|in:financial,sales,inventory,customer,operational',
            'data_type' => 'required|string|in:numeric,percentage,currency,count',
            'aggregation' => 'required|string|in:sum,avg,count,min,max',
            'frequency' => 'required|string|in:real-time,hourly,daily,weekly,monthly',
        ];

        return $rules;
    }

    public function getPerformanceAgainstTarget(float $actualValue, string $period = 'default'): array
    {
        if (!$this->hasTarget($period)) {
            return [
                'has_target' => false,
                'performance' => 0,
                'status' => 'no_target',
            ];
        }

        $target = $this->getTargetValue($period);
        $performance = $target > 0 ? ($actualValue / $target) * 100 : 0;

        $status = 'unknown';
        if ($performance >= 100) {
            $status = 'exceeded';
        } elseif ($performance >= 90) {
            $status = 'on_track';
        } elseif ($performance >= 75) {
            $status = 'warning';
        } else {
            $status = 'critical';
        }

        return [
            'has_target' => true,
            'target' => $target,
            'actual' => $actualValue,
            'performance' => $performance,
            'status' => $status,
            'variance' => $actualValue - $target,
        ];
    }
}
