<?php

namespace Modules\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MpesaTransaction extends Model
{
    protected $fillable = [
        'transaction_id',
        'originator_conversation_id',
        'conversation_id',
        'third_party_trans_id',
        'transaction_type',
        'phone_number',
        'full_name',
        'amount',
        'transaction_fee',
        'net_amount',
        'business_shortcode',
        'account_reference',
        'transaction_reference',
        'transaction_date',
        'status',
        'reconciliation_status',
        'reference_type',
        'reference_id',
        'metadata',
        'notes',
        'reconciled_by',
        'reconciled_at',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'transaction_fee' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'transaction_date' => 'datetime',
        'reconciled_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function reconciledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeFailed($query)
    {
        return $query->where('status', 'failed');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeUnmatched($query)
    {
        return $query->where('reconciliation_status', 'unmatched');
    }

    public function scopeMatched($query)
    {
        return $query->where('reconciliation_status', 'matched');
    }

    public function scopeReconciled($query)
    {
        return $query->where('reconciliation_status', 'reconciled');
    }

    public function scopeByDateRange($query, $startDate, $endDate)
    {
        return $query->where('transaction_date', '>=', $startDate)
                    ->where('transaction_date', '<=', $endDate);
    }

    public function scopeByPhoneNumber($query, string $phoneNumber)
    {
        return $query->where('phone_number', $phoneNumber);
    }

    public function scopeByTransactionType($query, string $type)
    {
        return $query->where('transaction_type', $type);
    }

    public function canBeReconciled(): bool
    {
        return $this->status === 'completed' && 
               in_array($this->reconciliation_status, ['unmatched', 'partially_matched']);
    }

    public function reconcile(User $reconciledBy, string $referenceType, $referenceId): void
    {
        $this->update([
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'reconciliation_status' => 'matched',
            'reconciled_by' => $reconciledBy->id,
            'reconciled_at' => now(),
        ]);
    }

    public function markAsReconciled(User $reconciledBy): void
    {
        $this->update([
            'reconciliation_status' => 'reconciled',
            'reconciled_by' => $reconciledBy->id,
            'reconciled_at' => now(),
        ]);
    }

    public function unreconcile(): void
    {
        $this->update([
            'reference_type' => null,
            'reference_id' => null,
            'reconciliation_status' => 'unmatched',
            'reconciled_by' => null,
            'reconciled_at' => null,
        ]);
    }

    public function getFormattedAmount(): string
    {
        return 'KES ' . number_format($this->amount, 2);
    }

    public function getFormattedFee(): string
    {
        return 'KES ' . number_format($this->transaction_fee, 2);
    }

    public function getFormattedNetAmount(): string
    {
        return 'KES ' . number_format($this->net_amount, 2);
    }

    public function getTransactionTypeDescription(): string
    {
        return match($this->transaction_type) {
            'C2B' => 'Customer to Business',
            'B2C' => 'Business to Customer',
            'B2B' => 'Business to Business',
            'C2C' => 'Customer to Customer',
            default => $this->transaction_type,
        };
    }

    public static function createFromApiResponse(array $responseData, User $createdBy): MpesaTransaction
    {
        return static::create([
            'transaction_id' => $responseData['TransactionID'] ?? null,
            'originator_conversation_id' => $responseData['OriginatorConversationID'] ?? null,
            'conversation_id' => $responseData['ConversationID'] ?? null,
            'third_party_trans_id' => $responseData['ThirdPartyTransID'] ?? null,
            'transaction_type' => $responseData['TransactionType'] ?? 'C2B',
            'phone_number' => $responseData['MSISDN'] ?? null,
            'full_name' => $responseData['FirstName'] . ' ' . ($responseData['MiddleName'] ?? '') . ' ' . ($responseData['LastName'] ?? ''),
            'amount' => $responseData['TransAmount'] ?? 0,
            'transaction_fee' => $responseData['TransTime'] ? 0 : 0, // Fee calculation logic needed
            'net_amount' => $responseData['TransAmount'] ?? 0,
            'business_shortcode' => $responseData['BusinessShortCode'] ?? null,
            'account_reference' => $responseData['AccountReference'] ?? null,
            'transaction_reference' => $responseData['TransactionRef'] ?? null,
            'transaction_date' => isset($responseData['TransTime']) ? 
                \DateTime::createFromFormat('YmdHis', $responseData['TransTime']) : now(),
            'status' => 'completed',
            'reconciliation_status' => 'unmatched',
            'metadata' => $responseData,
            'created_by' => $createdBy->id,
        ]);
    }

    public static function getUnreconciledTransactions(): \Illuminate\Database\Eloquent\Collection
    {
        return static::completed()
            ->unmatched()
            ->orderBy('transaction_date', 'desc')
            ->get();
    }

    public static function getReconciliationSummary(\DateTime $startDate, \DateTime $endDate): array
    {
        $total = static::completed()
            ->byDateRange($startDate, $endDate)
            ->sum('amount');

        $reconciled = static::completed()
            ->byDateRange($startDate, $endDate)
            ->reconciled()
            ->sum('amount');

        $unreconciled = static::completed()
            ->byDateRange($startDate, $endDate)
            ->unmatched()
            ->sum('amount');

        $totalFees = static::completed()
            ->byDateRange($startDate, $endDate)
            ->sum('transaction_fee');

        return [
            'total_transactions' => static::completed()->byDateRange($startDate, $endDate)->count(),
            'total_amount' => $total,
            'reconciled_amount' => $reconciled,
            'unreconciled_amount' => $unreconciled,
            'total_fees' => $totalFees,
            'reconciliation_rate' => $total > 0 ? ($reconciled / $total) * 100 : 0,
        ];
    }
}
