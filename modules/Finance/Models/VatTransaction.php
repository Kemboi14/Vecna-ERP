<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * VAT register row (output VAT on sales, input VAT on purchases). Written by VatCalculationService::record().
 */
class VatTransaction extends Model
{
    public const OUTPUT = 'output';
    public const INPUT = 'input';

    public const STATUS_OPEN = 'open';
    public const STATUS_FILED = 'filed';

    protected $attributes = ['status' => self::STATUS_OPEN, 'rate' => 0];

    protected $fillable = [
        'direction', 'period', 'document_date', 'document_number', 'source_type', 'source_id',
        'counterparty_name', 'counterparty_pin', 'tax_category', 'rate', 'taxable_amount', 'vat_amount',
        'journal_entry_id', 'status', 'filed_reference', 'filed_at',
    ];

    protected $casts = [
        'document_date' => 'date',
        'filed_at' => 'datetime',
        'rate' => 'decimal:4',
        'taxable_amount' => 'decimal:2',
        'vat_amount' => 'decimal:2',
    ];

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopeForPeriod(Builder $query, string $period): Builder
    {
        return $query->where('period', $period);
    }

    public function scopeOutput(Builder $query): Builder
    {
        return $query->where('direction', self::OUTPUT);
    }

    public function scopeInput(Builder $query): Builder
    {
        return $query->where('direction', self::INPUT);
    }
}
