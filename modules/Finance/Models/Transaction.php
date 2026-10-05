<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A bank / M-Pesa statement line, matched against the ledger during reconciliation.
 */
class Transaction extends Model
{
    public const STATUS_UNRECONCILED = 'unreconciled';
    public const STATUS_RECONCILED = 'reconciled';
    public const STATUS_IGNORED = 'ignored';

    protected $attributes = ['status' => self::STATUS_UNRECONCILED, 'source' => 'manual', 'money_in' => 0, 'money_out' => 0];

    protected $fillable = [
        'account_id', 'transaction_date', 'description', 'reference', 'money_in', 'money_out',
        'running_balance', 'journal_entry_line_id', 'status', 'reconciled_at', 'reconciled_by', 'source',
    ];

    protected $casts = [
        'transaction_date' => 'date',
        'reconciled_at' => 'datetime',
        'money_in' => 'decimal:2',
        'money_out' => 'decimal:2',
        'running_balance' => 'decimal:2',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function journalEntryLine(): BelongsTo
    {
        return $this->belongsTo(JournalEntryLine::class);
    }

    public function reconciler(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'reconciled_by');
    }

    public function scopeUnreconciled(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('status', self::STATUS_UNRECONCILED);
    }

    public function amount(): float
    {
        return round((float) $this->money_in - (float) $this->money_out, 2);
    }
}
