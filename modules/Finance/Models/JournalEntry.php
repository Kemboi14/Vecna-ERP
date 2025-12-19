<?php

namespace Modules\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalEntry extends Model
{
    protected $fillable = [
        'reference_number',
        'reference',
        'transaction_date',
        'description',
        'reference_type',
        'reference_id',
        'user_id',
        'status',
        'approval_status',
        'approved_by',
        'approved_at',
        'period_start_date',
        'period_end_date',
        'fiscal_year',
        'total_debit',
        'total_credit',
        'total_vat_amount',
        'total_net_amount',
        'total_gross_amount',
        'attachments',
        'void_reason',
        'voided_by',
        'voided_at',
    ];

    protected $casts = [
        'transaction_date' => 'date',
        'approved_at' => 'datetime',
        'voided_at' => 'datetime',
        'period_start_date' => 'date',
        'period_end_date' => 'date',
        'total_debit' => 'decimal:2',
        'total_credit' => 'decimal:2',
        'total_vat_amount' => 'decimal:2',
        'total_net_amount' => 'decimal:2',
        'total_gross_amount' => 'decimal:2',
        'attachments' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class);
    }

    public function reference()
    {
        return $this->morphTo();
    }

    public function scopePosted($query)
    {
        return $query->where('status', 'posted');
    }

    public function scopeApproved($query)
    {
        return $query->where('approval_status', 'approved');
    }

    public function scopeByDate($query, $date)
    {
        return $query->whereDate('transaction_date', $date);
    }

    public function scopeByFiscalYear($query, $year)
    {
        return $query->where('fiscal_year', $year);
    }

    public function scopeByPeriod($query, $startDate, $endDate)
    {
        return $query->where('transaction_date', '>=', $startDate)
                    ->where('transaction_date', '<=', $endDate);
    }

    public function isBalanced(): bool
    {
        return abs($this->total_debit - $this->total_credit) < 0.01;
    }

    public function canBeEdited(): bool
    {
        return $this->approval_status === 'draft';
    }

    public function canBeApproved(): bool
    {
        return in_array($this->approval_status, ['draft', 'pending_approval']);
    }

    public function canBePosted(): bool
    {
        return $this->approval_status === 'approved' && $this->isBalanced();
    }

    public function canBeVoided(): bool
    {
        return $this->status === 'posted' && !$this->voided_at;
    }

    public function approve(User $approvedBy): void
    {
        $this->update([
            'approval_status' => 'approved',
            'approved_by' => $approvedBy->id,
            'approved_at' => now(),
        ]);
    }

    public function post(): void
    {
        if (!$this->canBePosted()) {
            throw new \Exception('Journal entry cannot be posted');
        }

        $this->update(['status' => 'posted']);
    }

    public function void(User $voidedBy, string $reason): void
    {
        if (!$this->canBeVoided()) {
            throw new \Exception('Journal entry cannot be voided');
        }

        $this->update([
            'status' => 'void',
            'void_reason' => $reason,
            'voided_by' => $voidedBy->id,
            'voided_at' => now(),
        ]);
    }

    public static function generateReferenceNumber(): string
    {
        $prefix = 'JE';
        $year = date('Y');
        $sequence = static::whereYear('created_at', $year)->count() + 1;
        
        return sprintf('%s-%s-%04d', $prefix, $year, $sequence);
    }

    public static function createForSale($sale): JournalEntry
    {
        $referenceNumber = static::generateReferenceNumber();
        $transactionDate = $sale->created_at->toDateString();
        $fiscalYear = date('Y', strtotime($transactionDate));
        
        // Calculate fiscal period (assuming calendar year for now)
        $periodStart = $fiscalYear . '-01-01';
        $periodEnd = $fiscalYear . '-12-31';
        
        $journalEntry = static::create([
            'reference_number' => $referenceNumber,
            'reference' => 'JE-' . date('Y') . '-' . str_pad(static::count() + 1, 4, '0', STR_PAD_LEFT),
            'transaction_date' => $transactionDate,
            'description' => "POS Sale - Invoice #{$sale->invoice_no}",
            'reference_type' => get_class($sale),
            'reference_id' => $sale->id,
            'user_id' => $sale->user_id,
            'status' => 'posted',
            'approval_status' => 'approved',
            'approved_by' => $sale->user_id,
            'approved_at' => now(),
            'period_start_date' => $periodStart,
            'period_end_date' => $periodEnd,
            'fiscal_year' => $fiscalYear,
            'total_debit' => $sale->payable_amount,
            'total_credit' => $sale->payable_amount,
        ]);

        // Get VAT-applicable cash account
        $cashAccount = Account::cashAccounts()->first();
        if ($cashAccount) {
            $journalEntry->lines()->create([
                'account_id' => $cashAccount->id,
                'type' => 'debit',
                'amount' => $sale->payable_amount,
                'net_amount' => $sale->payable_amount,
                'gross_amount' => $sale->payable_amount,
                'description' => "Cash received from sale #{$sale->invoice_no}",
                'reference_document' => $sale->invoice_no,
                'reference_date' => $sale->created_at->toDateString(),
                'tax_type' => 'none',
            ]);
        }

        // Get VAT-applicable sales account
        $salesAccount = Account::where('subtype', 'sales_revenue')->vatApplicable()->first();
        if ($salesAccount) {
            $netAmount = $sale->total_amount - $sale->discount_amount;
            $vatAmount = $salesAccount->vat_rate > 0 ? $netAmount * $salesAccount->vat_rate : 0;
            $grossAmount = $netAmount + $vatAmount;

            $journalEntry->lines()->create([
                'account_id' => $salesAccount->id,
                'type' => 'credit',
                'amount' => $grossAmount,
                'net_amount' => $netAmount,
                'vat_amount' => $vatAmount,
                'vat_rate' => $salesAccount->vat_rate,
                'gross_amount' => $grossAmount,
                'description' => "Sales revenue from invoice #{$sale->invoice_no}",
                'reference_document' => $sale->invoice_no,
                'reference_date' => $sale->created_at->toDateString(),
                'tax_type' => $salesAccount->vat_applicable ? 'vat' : 'none',
                'tax_code' => $salesAccount->vat_applicable ? 'VAT-16' : null,
            ]);

            // Create VAT output entry if applicable
            if ($salesAccount->vat_applicable && $vatAmount > 0) {
                $vatAccount = Account::where('name', 'VAT Payable')->first();
                if ($vatAccount) {
                    $journalEntry->lines()->create([
                        'account_id' => $vatAccount->id,
                        'type' => 'credit',
                        'amount' => $vatAmount,
                        'net_amount' => $vatAmount,
                        'gross_amount' => $vatAmount,
                        'vat_amount' => $vatAmount,
                        'vat_rate' => $salesAccount->vat_rate,
                        'description' => "Output VAT for sale #{$sale->invoice_no}",
                        'reference_document' => $sale->invoice_no,
                        'reference_date' => $sale->created_at->toDateString(),
                        'tax_type' => 'vat',
                        'tax_code' => 'VAT-16',
                    ]);
                }
            }
        }

        return $journalEntry;
    }

    public static function createForExpense($expense): JournalEntry
    {
        $referenceNumber = static::generateReferenceNumber();
        $transactionDate = $expense->date->toDateString();
        $fiscalYear = date('Y', strtotime($transactionDate));
        
        $periodStart = $fiscalYear . '-01-01';
        $periodEnd = $fiscalYear . '-12-31';
        
        $journalEntry = static::create([
            'reference_number' => $referenceNumber,
            'reference' => 'JE-' . date('Y') . '-' . str_pad(static::count() + 1, 4, '0', STR_PAD_LEFT),
            'transaction_date' => $transactionDate,
            'description' => "Expense - {$expense->category->name}",
            'reference_type' => get_class($expense),
            'reference_id' => $expense->id,
            'user_id' => $expense->user_id,
            'status' => 'posted',
            'approval_status' => 'approved',
            'approved_by' => $expense->user_id,
            'approved_at' => now(),
            'period_start_date' => $periodStart,
            'period_end_date' => $periodEnd,
            'fiscal_year' => $fiscalYear,
            'total_debit' => $expense->amount,
            'total_credit' => $expense->amount,
        ]);

        // Debit expense account
        $expenseAccount = Account::where('id', $expense->account_id)->first();
        if ($expenseAccount) {
            $journalEntry->lines()->create([
                'account_id' => $expenseAccount->id,
                'type' => 'debit',
                'amount' => $expense->amount,
                'net_amount' => $expense->amount,
                'gross_amount' => $expense->amount,
                'description' => "Expense: {$expense->description}",
                'reference_document' => $expense->receipt_number,
                'reference_date' => $expense->date->toDateString(),
                'tax_type' => 'none',
            ]);
        }

        // Credit cash/bank account
        $cashAccount = Account::cashAccounts()->first();
        if ($cashAccount) {
            $journalEntry->lines()->create([
                'account_id' => $cashAccount->id,
                'type' => 'credit',
                'amount' => $expense->amount,
                'net_amount' => $expense->amount,
                'gross_amount' => $expense->amount,
                'description' => "Payment for expense: {$expense->description}",
                'reference_document' => $expense->receipt_number,
                'reference_date' => $expense->date->toDateString(),
                'tax_type' => 'none',
            ]);
        }

        return $journalEntry;
    }
}
