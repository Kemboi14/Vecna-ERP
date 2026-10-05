<?php

namespace Modules\POS\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Finance\Models\Account;
use Modules\Finance\Models\MpesaTransaction;

class SalePayment extends Model
{
    public const METHOD_CASH = 'cash';
    public const METHOD_MPESA = 'mpesa';
    public const METHOD_CARD = 'card';
    public const METHOD_BANK = 'bank';

    public const METHODS = [
        self::METHOD_CASH => 'Cash',
        self::METHOD_MPESA => 'M-Pesa',
        self::METHOD_CARD => 'Card',
        self::METHOD_BANK => 'Bank transfer',
    ];

    public const STATUS_COMPLETED = 'completed';
    public const STATUS_REVERSED = 'reversed';

    protected $table = 'sale_payments';

    protected $attributes = ['status' => self::STATUS_COMPLETED];

    protected $fillable = [
        'method', 'amount', 'tendered', 'reference', 'phone', 'account_id', 'mpesa_transaction_id', 'mpesa_request_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'tendered' => 'decimal:2',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function mpesaTransaction(): BelongsTo
    {
        return $this->belongsTo(MpesaTransaction::class);
    }

    public function mpesaRequest(): BelongsTo
    {
        return $this->belongsTo(PosMpesaRequest::class, 'mpesa_request_id');
    }

    public function getMethodLabelAttribute(): string
    {
        return self::METHODS[$this->method] ?? ucfirst((string) $this->method);
    }
}
