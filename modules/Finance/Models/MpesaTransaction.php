<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Customer M-Pesa payment received on the tenant's shortcode.
 */
class MpesaTransaction extends Model
{
    public const STATUS_UNMATCHED = 'unmatched';
    public const STATUS_MATCHED = 'matched';
    public const STATUS_IGNORED = 'ignored';

    protected $attributes = ['status' => self::STATUS_UNMATCHED, 'source' => 'c2b'];

    protected $fillable = [
        'trans_id', 'transaction_type', 'amount', 'shortcode', 'bill_ref_number', 'msisdn', 'payer_name',
        'transaction_time', 'source', 'status', 'matched_type', 'matched_id', 'matched_at', 'matched_by',
        'notes', 'payload',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'transaction_time' => 'datetime',
        'matched_at' => 'datetime',
        'payload' => 'array',
    ];

    public function matched(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopeUnmatched(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_UNMATCHED);
    }

    /**
     * Build (or update) a record from a Daraja C2B confirmation payload. Idempotent on TransID.
     */
    public static function fromC2bPayload(array $payload): self
    {
        $name = trim(implode(' ', array_filter([
            $payload['FirstName'] ?? null, $payload['MiddleName'] ?? null, $payload['LastName'] ?? null,
        ])));

        $time = isset($payload['TransTime'])
            ? \Carbon\Carbon::createFromFormat('YmdHis', (string) $payload['TransTime'], 'Africa/Nairobi')->setTimezone(config('app.timezone'))
            : now();

        return static::firstOrCreate(
            ['trans_id' => (string) $payload['TransID']],
            [
                'transaction_type' => $payload['TransactionType'] ?? null,
                'amount' => (float) ($payload['TransAmount'] ?? 0),
                'shortcode' => isset($payload['BusinessShortCode']) ? (string) $payload['BusinessShortCode'] : null,
                'bill_ref_number' => isset($payload['BillRefNumber']) ? trim((string) $payload['BillRefNumber']) : null,
                'msisdn' => isset($payload['MSISDN']) ? (string) $payload['MSISDN'] : null,
                'payer_name' => $name ?: null,
                'transaction_time' => $time,
                'source' => 'c2b',
                'status' => self::STATUS_UNMATCHED,
                'payload' => $payload,
            ],
        );
    }
}
