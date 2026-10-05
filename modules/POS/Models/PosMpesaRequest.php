<?php

namespace Modules\POS\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Finance\Models\MpesaTransaction;

/**
 * STK Push request from the terminal. Final states are set by the Daraja callback.
 */
class PosMpesaRequest extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';

    /** Daraja result code when the customer dismisses the prompt. */
    public const RESULT_CANCELLED_BY_USER = '1032';

    protected $table = 'pos_mpesa_requests';

    protected $attributes = ['status' => self::STATUS_PENDING];

    protected $fillable = ['shift_id', 'user_id', 'client_uuid', 'phone', 'amount', 'account_reference'];

    protected $casts = [
        'amount' => 'decimal:2',
        'transaction_date' => 'datetime',
        'completed_at' => 'datetime',
        'raw_callback' => 'array',
    ];

    public function shift(): BelongsTo
    {
        return $this->belongsTo(PosShift::class, 'shift_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function mpesaTransaction(): BelongsTo
    {
        return $this->belongsTo(MpesaTransaction::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isSuccessful(): bool
    {
        return $this->status === self::STATUS_SUCCESS;
    }

    public function isUsable(): bool
    {
        return $this->isSuccessful() && $this->sale_id === null;
    }
}
