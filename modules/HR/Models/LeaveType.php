<?php

namespace Modules\HR\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveType extends Model
{
    public const BASIS_WORKING = 'working';
    public const BASIS_CALENDAR = 'calendar';

    public const BASES = [
        self::BASIS_WORKING => 'Working days (excl. weekends and public holidays)',
        self::BASIS_CALENDAR => 'Calendar days',
    ];

    protected $fillable = [
        'code', 'name', 'days_per_year', 'basis', 'is_paid', 'accrues_monthly', 'monthly_accrual',
        'allow_carry_forward', 'gender', 'description', 'is_active',
    ];

    protected $attributes = [
        'basis' => self::BASIS_WORKING,
        'is_paid' => true,
        'accrues_monthly' => false,
        'allow_carry_forward' => false,
        'is_active' => true,
        'days_per_year' => 0,
    ];

    protected $casts = [
        'days_per_year' => 'decimal:2',
        'monthly_accrual' => 'decimal:2',
        'is_paid' => 'boolean',
        'accrues_monthly' => 'boolean',
        'allow_carry_forward' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (LeaveType $type) {
            $type->code = strtolower(trim((string) $type->code));
        });

        static::deleting(function (LeaveType $type) {
            if ($type->requests()->exists()) {
                throw new \Modules\HR\Exceptions\HRException('This leave type has requests on record. Deactivate it instead.');
            }
        });
    }

    public function requests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function balances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function countsWorkingDays(): bool
    {
        return $this->basis !== self::BASIS_CALENDAR;
    }
}
