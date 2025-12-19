<?php

namespace Modules\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VatTransaction extends Model
{
    protected $fillable = [
        'journal_entry_line_id',
        'vat_type',
        'vat_amount',
        'vat_rate',
        'net_amount',
        'gross_amount',
        'tax_period',
        'tax_date',
        'reference_document',
        'status',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'vat_amount' => 'decimal:2',
        'vat_rate' => 'decimal:4',
        'net_amount' => 'decimal:2',
        'gross_amount' => 'decimal:2',
        'tax_date' => 'date',
    ];

    public function journalEntryLine(): BelongsTo
    {
        return $this->belongsTo(JournalEntryLine::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeInputVat($query)
    {
        return $query->where('vat_type', 'input');
    }

    public function scopeOutputVat($query)
    {
        return $query->where('vat_type', 'output');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeClaimed($query)
    {
        return $query->where('status', 'claimed');
    }

    public function scopeReversed($query)
    {
        return $query->where('status', 'reversed');
    }

    public function scopeByTaxPeriod($query, string $period)
    {
        return $query->where('tax_period', $period);
    }

    public function scopeByDateRange($query, $startDate, $endDate)
    {
        return $query->where('tax_date', '>=', $startDate)
                    ->where('tax_date', '<=', $endDate);
    }

    public function claim(): void
    {
        $this->update(['status' => 'claimed']);
    }

    public function reverse(): void
    {
        $this->update(['status' => 'reversed']);
    }

    public function getTaxPeriodFormatted(): string
    {
        // Format "2025-Q1" or "2025-01" to readable format
        if (str_contains($this->tax_period, 'Q')) {
            $parts = explode('-', $this->tax_period);
            return "Quarter " . substr($parts[1], 1) . " " . $parts[0];
        }
        
        return date('F Y', strtotime($this->tax_period . '-01'));
    }

    public static function generateTaxPeriod(\DateTime $date): string
    {
        $year = $date->format('Y');
        $month = (int)$date->format('m');
        
        // KRA VAT periods are quarterly
        $quarter = ceil($month / 3);
        return $year . '-Q' . $quarter;
    }

    public static function getVatLiabilityForPeriod(string $period): array
    {
        $outputVat = static::outputVat()
            ->byTaxPeriod($period)
            ->sum('vat_amount');

        $inputVat = static::inputVat()
            ->byTaxPeriod($period)
            ->sum('vat_amount');

        return [
            'output_vat' => $outputVat,
            'input_vat' => $inputVat,
            'net_vat_payable' => $outputVat - $inputVat,
            'period' => $period,
        ];
    }

    public static function createFromJournalLine(JournalEntryLine $line): ?VatTransaction
    {
        if (!$line->hasVat()) {
            return null;
        }

        $taxDate = $line->reference_date ?? $line->journalEntry->transaction_date;
        $taxPeriod = static::generateTaxPeriod(\DateTime::createFromFormat('Y-m-d', $taxDate));

        return static::create([
            'journal_entry_line_id' => $line->id,
            'vat_type' => $line->account->type === 'revenue' ? 'output' : 'input',
            'vat_amount' => $line->vat_amount,
            'vat_rate' => $line->vat_rate,
            'net_amount' => $line->net_amount,
            'gross_amount' => $line->gross_amount,
            'tax_period' => $taxPeriod,
            'tax_date' => $taxDate,
            'reference_document' => $line->reference_document,
            'status' => 'pending',
            'created_by' => $line->journalEntry->user_id,
        ]);
    }
}
