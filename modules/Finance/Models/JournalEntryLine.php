<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class JournalEntryLine extends Model
{
    protected $fillable = [
        'journal_entry_id', 'account_id', 'description', 'debit', 'credit',
        'party_type', 'party_id', 'branch_id', 'cost_center', 'line_no',
    ];

    protected $casts = [
        'debit' => 'decimal:2',
        'credit' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::updating(function (JournalEntryLine $line) {
            if ($line->journalEntry && $line->journalEntry->status !== JournalEntry::STATUS_DRAFT) {
                throw new \RuntimeException('Lines of a posted journal entry cannot be edited.');
            }
        });
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function party(): MorphTo
    {
        return $this->morphTo();
    }

    /** The bank / M-Pesa statement line this ledger line was reconciled with, if any. */
    public function statementLine(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Transaction::class);
    }

    public function amount(): float
    {
        return (float) $this->debit - (float) $this->credit;
    }
}
