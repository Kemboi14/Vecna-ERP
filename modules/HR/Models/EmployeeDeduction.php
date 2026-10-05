<?php

namespace Modules\HR\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A recurring post-tax deduction (SACCO, union dues, loan/advance recovery...).
 * 'ledger_account' is the system account credited when the amount is withheld.
 */
class EmployeeDeduction extends Model
{
    public const LEDGER_ACCOUNTS = [
        'other_deductions_payable' => 'Payable to a third party (SACCO, union, insurer)',
        'staff_advances' => 'Recovery of a staff advance or loan',
    ];

    protected $fillable = ['employee_id', 'name', 'amount', 'ledger_account', 'is_active', 'effective_from', 'effective_to', 'notes'];

    protected $attributes = ['ledger_account' => 'other_deductions_payable', 'is_active' => true];

    protected $casts = [
        'amount' => 'decimal:2',
        'is_active' => 'boolean',
        'effective_from' => 'date',
        'effective_to' => 'date',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function scopeEffectiveBetween(Builder $query, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('effective_from')->orWhereDate('effective_from', '<=', $end->toDateString()))
            ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $start->toDateString()));
    }
}
