<?php

namespace Modules\CRM\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Services\DocumentNumber;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\JournalEntryLine;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Customer master. The amount owed is the customer's sub-ledger balance on the
 * Accounts Receivable account (journal lines tagged with this customer as party).
 */
class Customer extends Model
{
    use SoftDeletes, LogsActivity;

    public const TYPES = [
        'individual' => 'Individual',
        'business' => 'Business',
        'government' => 'Government',
        'ngo' => 'NGO / non-profit',
    ];

    protected $fillable = [
        'code', 'type', 'name', 'contact_person', 'email', 'phone', 'kra_pin', 'address', 'city',
        'country', 'credit_limit', 'payment_terms_days', 'is_active', 'notes', 'assigned_to', 'created_by',
    ];

    protected $casts = [
        'credit_limit' => 'decimal:2',
        'payment_terms_days' => 'integer',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Customer $customer) {
            $customer->code ??= DocumentNumber::code('CUS');
            $customer->created_by ??= auth()->id();
        });

        static::saving(function (Customer $customer) {
            $customer->kra_pin = filled($customer->kra_pin) ? strtoupper(trim($customer->kra_pin)) : null;
            $customer->email = filled($customer->email) ? strtolower(trim($customer->email)) : null;
        });
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Amount the customer owes (positive) or has in credit (negative). */
    public function balance(?string $asOf = null): float
    {
        return self::partyBalance($this, ['accounts_receivable', 'customer_deposits'], $asOf, debitPositive: true);
    }

    public function availableCredit(): ?float
    {
        return $this->credit_limit === null ? null : round((float) $this->credit_limit - $this->balance(), 2);
    }

    public function termsDays(): int
    {
        return $this->payment_terms_days ?? (int) app(\Modules\Core\Services\Settings::class)->get('sales.invoice_terms_days', 30);
    }

    /**
     * Sub-ledger balance of a party over one or more control accounts.
     *
     * @internal shared by Customer and Supplier
     * @param list<string> $systemKeys
     */
    public static function partyBalance(Model $party, array $systemKeys, ?string $asOf, bool $debitPositive): float
    {
        $query = JournalEntryLine::query()
            ->where('party_type', $party->getMorphClass())
            ->where('party_id', $party->getKey())
            ->whereHas('account', fn (Builder $q) => $q->whereIn('system_key', $systemKeys))
            ->whereHas('journalEntry', function (Builder $q) use ($asOf) {
                $q->whereIn('status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED]);
                $asOf && $q->whereDate('entry_date', '<=', $asOf);
            });

        $debit = (float) (clone $query)->sum('debit');
        $credit = (float) (clone $query)->sum('credit');

        return round($debitPositive ? $debit - $credit : $credit - $debit, 2);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'kra_pin', 'credit_limit', 'payment_terms_days', 'is_active'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
