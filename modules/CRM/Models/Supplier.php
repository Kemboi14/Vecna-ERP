<?php

namespace Modules\CRM\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Services\DocumentNumber;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Supplier master. The amount owed to the supplier is its sub-ledger balance on Accounts Payable.
 */
class Supplier extends Model
{
    use SoftDeletes, LogsActivity;

    protected $fillable = [
        'code', 'name', 'contact_person', 'email', 'phone', 'kra_pin', 'address', 'city', 'country',
        'payment_terms_days', 'bank_name', 'bank_account_name', 'bank_account_number', 'mpesa_paybill',
        'mpesa_account', 'is_active', 'notes', 'created_by',
    ];

    protected $casts = [
        'payment_terms_days' => 'integer',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Supplier $supplier) {
            $supplier->code ??= DocumentNumber::code('SUP');
            $supplier->created_by ??= auth()->id();
        });

        static::saving(function (Supplier $supplier) {
            $supplier->kra_pin = filled($supplier->kra_pin) ? strtoupper(trim($supplier->kra_pin)) : null;
            $supplier->email = filled($supplier->email) ? strtolower(trim($supplier->email)) : null;
        });
    }

    public function bills(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\Modules\Purchasing\Models\Bill::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Amount owed to the supplier (positive) or prepaid (negative). */
    public function balance(?string $asOf = null): float
    {
        return Customer::partyBalance($this, ['accounts_payable'], $asOf, debitPositive: false);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'kra_pin', 'payment_terms_days', 'bank_account_number', 'mpesa_paybill', 'is_active'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
