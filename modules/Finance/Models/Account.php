<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ledger account. Balances are computed from posted journal lines.
 */
class Account extends Model
{
    public const TYPES = [
        'asset' => 'Asset',
        'liability' => 'Liability',
        'equity' => 'Equity',
        'revenue' => 'Revenue',
        'expense' => 'Expense',
    ];

    public const SUBTYPES = [
        'header' => 'Header (group)',
        'cash' => 'Cash / bank',
        'current_asset' => 'Current asset',
        'inventory' => 'Inventory',
        'fixed_asset' => 'Fixed asset',
        'current_liability' => 'Current liability',
        'tax_liability' => 'Tax liability',
        'statutory_liability' => 'Statutory deduction',
        'long_term_liability' => 'Long-term liability',
        'equity' => 'Equity',
        'operating_revenue' => 'Operating revenue',
        'other_revenue' => 'Other revenue',
        'cost_of_sales' => 'Cost of sales',
        'operating_expense' => 'Operating expense',
        'other_expense' => 'Other expense',
        'finance_cost' => 'Finance cost',
        'income_tax' => 'Income tax',
    ];

    protected $attributes = ['is_postable' => true, 'is_cash_account' => false, 'is_system' => false, 'is_active' => true];

    protected $fillable = [
        'code', 'name', 'type', 'subtype', 'normal_balance', 'parent_id', 'system_key',
        'is_postable', 'is_cash_account', 'is_system', 'is_active', 'description',
    ];

    protected $casts = [
        'is_postable' => 'boolean',
        'is_cash_account' => 'boolean',
        'is_system' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (Account $account) {
            $account->normal_balance ??= in_array($account->type, ['asset', 'expense'], true) ? 'debit' : 'credit';
        });

        static::deleting(function (Account $account) {
            if (! $account->canBeDeleted()) {
                throw new \RuntimeException("Account {$account->code} cannot be deleted: it is a system account or has postings/sub-accounts.");
            }
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopePostable(Builder $query): Builder
    {
        return $query->where('is_postable', true)->where('is_active', true);
    }

    public function scopeCashAccounts(Builder $query): Builder
    {
        return $query->postable()->where('is_cash_account', true);
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    public function isDebitNormal(): bool
    {
        return $this->normal_balance === 'debit';
    }

    /**
     * Balance in the account's normal direction (positive = normal).
     */
    public function balance(?string $from = null, ?string $to = null): float
    {
        $query = JournalEntryLine::query()
            ->where('account_id', $this->id)
            ->whereHas('journalEntry', function (Builder $q) use ($from, $to) {
                $q->whereIn('status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED]);
                $from && $q->whereDate('entry_date', '>=', $from);
                $to && $q->whereDate('entry_date', '<=', $to);
            });

        $debit = (float) (clone $query)->sum('debit');
        $credit = (float) (clone $query)->sum('credit');

        return round($this->isDebitNormal() ? $debit - $credit : $credit - $debit, 2);
    }

    public function getFullNameAttribute(): string
    {
        return "{$this->code} · {$this->name}";
    }

    public function canBeDeleted(): bool
    {
        return ! $this->is_system && ! $this->children()->exists() && ! $this->lines()->exists();
    }
}
