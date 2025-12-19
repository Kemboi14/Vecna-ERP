<?php

namespace Modules\Finance\Models;

use App\Models\User;
use App\Traits\BranchAware;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Modules\Inventory\Models\Location;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Expense extends Model
{
    use BranchAware, LogsActivity;

    protected $fillable = [
        'expense_category_id',
        'location_id',
        'branch_id',
        'amount',
        'expense_date',
        'ref_no',
        'notes',
        'user_id',
        'approval_status',
        'approved_by',
        'approved_at',
        'rejected_by',
        'rejected_at',
        'rejection_reason',
        'paid_date',
        'payment_method',
        'payment_reference',
        'bank_account',
        'vat_amount',
        'vat_rate',
        'vat_applicable',
        'net_amount',
        'gross_amount',
        'attachments',
        'receipt_verified',
        'receipt_verified_by',
        'receipt_verified_at',
        'cost_center',
        'project_code',
        'department',
        'supplier_name',
        'supplier_tax_id',
        'supplier_address',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'expense_date' => 'date',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'receipt_verified_at' => 'datetime',
        'paid_date' => 'date',
        'vat_amount' => 'decimal:2',
        'vat_rate' => 'decimal:4',
        'vat_applicable' => 'boolean',
        'net_amount' => 'decimal:2',
        'gross_amount' => 'decimal:2',
        'receipt_verified' => 'boolean',
        'attachments' => 'array',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function receiptVerifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receipt_verified_by');
    }

    public function journalEntries(): MorphMany
    {
        return $this->morphMany(JournalEntry::class, 'reference');
    }

    public function scopeDraft($query)
    {
        return $query->where('approval_status', 'draft');
    }

    public function scopePendingApproval($query)
    {
        return $query->where('approval_status', 'pending_approval');
    }

    public function scopeApproved($query)
    {
        return $query->where('approval_status', 'approved');
    }

    public function scopeRejected($query)
    {
        return $query->where('approval_status', 'rejected');
    }

    public function scopePaid($query)
    {
        return $query->where('approval_status', 'paid');
    }

    public function scopeByDateRange($query, $startDate, $endDate)
    {
        return $query->where('expense_date', '>=', $startDate)
                    ->where('expense_date', '<=', $endDate);
    }

    public function scopeByCostCenter($query, string $costCenter)
    {
        return $query->where('cost_center', $costCenter);
    }

    public function scopeByProject($query, string $projectCode)
    {
        return $query->where('project_code', $projectCode);
    }

    public function scopeUnverifiedReceipts($query)
    {
        return $query->where('receipt_verified', false);
    }

    public function canBeEdited(): bool
    {
        return in_array($this->approval_status, ['draft']);
    }

    public function canBeSubmitted(): bool
    {
        return in_array($this->approval_status, ['draft']);
    }

    public function canBeApproved(): bool
    {
        return in_array($this->approval_status, ['pending_approval']);
    }

    public function canBeRejected(): bool
    {
        return in_array($this->approval_status, ['pending_approval']);
    }

    public function canBePaid(): bool
    {
        return $this->approval_status === 'approved';
    }

    public function canBeVerified(): bool
    {
        return !$this->receipt_verified && $this->attachments;
    }

    public function submitForApproval(): void
    {
        $this->update(['approval_status' => 'pending_approval']);
    }

    public function approve(User $approvedBy): void
    {
        $this->update([
            'approval_status' => 'approved',
            'approved_by' => $approvedBy->id,
            'approved_at' => now(),
        ]);
    }

    public function reject(User $rejectedBy, string $reason): void
    {
        $this->update([
            'approval_status' => 'rejected',
            'rejected_by' => $rejectedBy->id,
            'rejected_at' => now(),
            'rejection_reason' => $reason,
        ]);
    }

    public function markAsPaid(string $paymentMethod, string $paymentReference = null): void
    {
        $this->update([
            'approval_status' => 'paid',
            'paid_date' => now()->toDateString(),
            'payment_method' => $paymentMethod,
            'payment_reference' => $paymentReference,
        ]);
    }

    public function verifyReceipt(User $verifiedBy): void
    {
        $this->update([
            'receipt_verified' => true,
            'receipt_verified_by' => $verifiedBy->id,
            'receipt_verified_at' => now(),
        ]);
    }

    public function calculateVat(): void
    {
        if (!$this->vat_applicable) {
            $this->update([
                'vat_amount' => 0,
                'net_amount' => $this->amount,
                'gross_amount' => $this->amount,
            ]);
            return;
        }

        $vatAmount = $this->amount * $this->vat_rate;
        $netAmount = $this->amount;
        $grossAmount = $this->amount + $vatAmount;

        $this->update([
            'vat_amount' => $vatAmount,
            'net_amount' => $netAmount,
            'gross_amount' => $grossAmount,
        ]);
    }

    public function addAttachment(string $filePath): void
    {
        $attachments = $this->attachments ?? [];
        $attachments[] = $filePath;
        
        $this->update(['attachments' => $attachments]);
    }

    public function removeAttachment(string $filePath): void
    {
        $attachments = $this->attachments ?? [];
        $attachments = array_filter($attachments, fn($path) => $path !== $filePath);
        
        $this->update(['attachments' => array_values($attachments)]);
    }

    public function getFormattedAmount(): string
    {
        return 'KES ' . number_format($this->amount, 2);
    }

    public function getFormattedVatAmount(): string
    {
        return 'KES ' . number_format($this->vat_amount, 2);
    }

    public function getFormattedGrossAmount(): string
    {
        return 'KES ' . number_format($this->gross_amount, 2);
    }

    public function getTaxDescription(): string
    {
        if (!$this->vat_applicable) {
            return 'VAT Exempt';
        }
        
        return 'VAT @ ' . ($this->vat_rate * 100) . '%';
    }

    public function getStatusDescription(): string
    {
        return match($this->approval_status) {
            'draft' => 'Draft',
            'pending_approval' => 'Pending Approval',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
            'paid' => 'Paid',
            default => ucfirst($this->approval_status),
        };
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty();
    }

    protected static function booted()
    {
        static::created(function ($expense) {
            // Create journal entry when expense is approved
            if ($expense->approval_status === 'approved') {
                JournalEntry::createForExpense($expense);
            }
        });

        static::updated(function ($expense) {
            // Create journal entry when expense becomes approved
            if ($expense->wasChanged('approval_status') && 
                $expense->approval_status === 'approved' && 
                $expense->getOriginal('approval_status') !== 'approved') {
                JournalEntry::createForExpense($expense);
            }
        });
    }
}
