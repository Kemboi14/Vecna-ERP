<?php

namespace Modules\HR\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A recurring monthly allowance (house, transport, commuter...). */
class EmployeeAllowance extends Model
{
    protected $fillable = ['employee_id', 'name', 'amount', 'is_taxable', 'is_active', 'effective_from', 'effective_to', 'notes'];

    protected $attributes = ['is_taxable' => true, 'is_active' => true];

    protected $casts = [
        'amount' => 'decimal:2',
        'is_taxable' => 'boolean',
        'is_active' => 'boolean',
        'effective_from' => 'date',
        'effective_to' => 'date',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** Active and effective at some point within the period. */
    public function scopeEffectiveBetween(Builder $query, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('effective_from')->orWhereDate('effective_from', '<=', $end->toDateString()))
            ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $start->toDateString()));
    }
}
