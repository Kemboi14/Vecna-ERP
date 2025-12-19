<?php

namespace Modules\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalEntryLine extends Model
{
    protected $fillable = [
        'journal_entry_id',
        'account_id',
        'type',
        'amount',
        'description',
        'vat_amount',
        'vat_rate',
        'net_amount',
        'gross_amount',
        'tax_type',
        'tax_code',
        'reference_document',
        'reference_date',
        'is_reconciled',
        'reconciled_at',
        'reconciled_by',
        'cost_center',
        'project_code',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'vat_rate' => 'decimal:4',
        'net_amount' => 'decimal:2',
        'gross_amount' => 'decimal:2',
        'reference_date' => 'date',
        'is_reconciled' => 'boolean',
        'reconciled_at' => 'datetime',
    ];

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function reconciledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by');
    }

    public function scopeDebit($query)
    {
        return $query->where('type', 'debit');
    }

    public function scopeCredit($query)
    {
        return $query->where('type', 'credit');
    }

    public function scopeReconciled($query)
    {
        return $query->where('is_reconciled', true);
    }

    public function scopeUnreconciled($query)
    {
        return $query->where('is_reconciled', false);
    }

    public function scopeByTaxType($query, string $taxType)
    {
        return $query->where('tax_type', $taxType);
    }

    public function scopeByCostCenter($query, string $costCenter)
    {
        return $query->where('cost_center', $costCenter);
    }

    public function scopeByProject($query, string $projectCode)
    {
        return $query->where('project_code', $projectCode);
    }

    public function reconcile(User $reconciledBy): void
    {
        $this->update([
            'is_reconciled' => true,
            'reconciled_by' => $reconciledBy->id,
            'reconciled_at' => now(),
        ]);
    }

    public function unreconcile(): void
    {
        $this->update([
            'is_reconciled' => false,
            'reconciled_by' => null,
            'reconciled_at' => null,
        ]);
    }

    public function getEffectiveAmount(): float
    {
        return $this->gross_amount ?: $this->amount;
    }

    public function getVatAmount(): float
    {
        return $this->vat_amount ?? 0;
    }

    public function getNetAmount(): float
    {
        return $this->net_amount ?? $this->amount;
    }

    public function hasVat(): bool
    {
        return $this->tax_type === 'vat' && $this->vat_amount > 0;
    }

    public function getTaxDescription(): string
    {
        return match($this->tax_type) {
            'vat' => 'VAT @ ' . ($this->vat_rate * 100) . '%',
            'withholding_tax' => 'Withholding Tax',
            'excise_duty' => 'Excise Duty',
            default => 'No Tax',
        };
    }
}
