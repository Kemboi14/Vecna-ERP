<?php

namespace Modules\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    protected $fillable = [
        'code',
        'name',
        'type',
        'subtype',
        'parent_id',
        'opening_balance',
        'current_balance',
        'opening_balance_fy',
        'fy_start_date',
        'fy_end_date',
        'vat_applicable',
        'vat_rate',
        'is_contra',
        'is_cash_account',
        'is_system_account',
        'is_active',
        'description',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'opening_balance' => 'decimal:2',
        'current_balance' => 'decimal:2',
        'opening_balance_fy' => 'decimal:2',
        'vat_rate' => 'decimal:4',
        'is_active' => 'boolean',
        'vat_applicable' => 'boolean',
        'is_contra' => 'boolean',
        'is_cash_account' => 'boolean',
        'is_system_account' => 'boolean',
        'fy_start_date' => 'date',
        'fy_end_date' => 'date',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Account::class, 'parent_id');
    }

    public function journalEntryLines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function getDebitTotalAttribute(): float
    {
        return $this->journalEntryLines()->where('type', 'debit')->sum('amount');
    }

    public function getCreditTotalAttribute(): float
    {
        return $this->journalEntryLines()->where('type', 'credit')->sum('amount');
    }

    public function getBalanceAttribute(): float
    {
        $debitTotal = $this->debit_total;
        $creditTotal = $this->credit_total;

        // Handle contra accounts (reverse normal balance calculation)
        if ($this->is_contra) {
            // Contra asset accounts: credit increases balance
            if (in_array($this->type, ['asset'])) {
                return $creditTotal - $debitTotal;
            }
            // Contra liability/equity/revenue accounts: debit increases balance
            return $debitTotal - $creditTotal;
        }

        // Normal accounts
        if (in_array($this->type, ['asset'])) {
            return $debitTotal - $creditTotal;
        }
        
        // For liability, equity, revenue accounts: credit increases balance
        return $creditTotal - $debitTotal;
    }

    public function getFullCodeAttribute(): string
    {
        if ($this->parent) {
            return $this->parent->full_code . '.' . $this->code;
        }
        return $this->code;
    }

    public function getFullNameAttribute(): string
    {
        if ($this->parent) {
            return $this->parent->full_name . ' > ' . $this->name;
        }
        return $this->name;
    }

    public function getLevelAttribute(): int
    {
        if ($this->parent) {
            return $this->parent->level + 1;
        }
        return 1;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByType($query, string $type)
    {
        return $query->where('type', $type);
    }

    public function scopeBySubtype($query, string $subtype)
    {
        return $query->where('subtype', $subtype);
    }

    public function scopeVatApplicable($query)
    {
        return $query->where('vat_applicable', true);
    }

    public function scopeCashAccounts($query)
    {
        return $query->where('is_cash_account', true);
    }

    public function scopeSystemAccounts($query)
    {
        return $query->where('is_system_account', true);
    }

    public function scopeRoot($query)
    {
        return $query->whereNull('parent_id');
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('code');
    }

    public function canBeDeleted(): bool
    {
        // Cannot delete if has children
        if ($this->children()->count() > 0) {
            return false;
        }

        // Cannot delete if has journal entries
        if ($this->journalEntryLines()->count() > 0) {
            return false;
        }

        // Cannot delete if system account
        if ($this->is_system_account) {
            return false;
        }

        return true;
    }

    public static function generateCode(string $type, string $subtype, ?Account $parent = null): string
    {
        $baseCodes = [
            'asset' => [
                'current_asset' => '1000',
                'fixed_asset' => '1500',
                'inventory' => '1300',
                'accounts_receivable' => '1200',
                'cash' => '1000',
            ],
            'liability' => [
                'current_liability' => '2000',
                'long_term_liability' => '2500',
                'accounts_payable' => '2000',
            ],
            'equity' => [
                'share_capital' => '3000',
                'retained_earnings' => '3100',
            ],
            'revenue' => [
                'sales_revenue' => '4000',
                'service_revenue' => '4100',
                'other_revenue' => '4200',
            ],
            'expense' => [
                'cost_of_goods_sold' => '5000',
                'operating_expense' => '6000',
                'other_expense' => '7000',
            ],
        ];

        $baseCode = $baseCodes[$type][$subtype] ?? '0000';

        if ($parent) {
            // Get existing siblings to generate next number
            $lastSibling = Account::where('parent_id', $parent->id)
                ->orderBy('code', 'desc')
                ->first();

            if ($lastSibling) {
                $lastNumber = intval(substr($lastSibling->code, -3));
                $nextNumber = $lastNumber + 1;
            } else {
                $nextNumber = 1;
            }

            return $parent->code . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
        }

        return $baseCode;
    }
}
