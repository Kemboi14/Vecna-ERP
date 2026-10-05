<?php

namespace Modules\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A filed monthly VAT return. Created by KraVatReportingService::markFiled().
 */
class VatReturn extends Model
{
    public const STATUS_FILED = 'filed';

    protected $attributes = [
        'status' => self::STATUS_FILED,
        'output_vat' => 0,
        'input_vat' => 0,
        'credit_brought_forward' => 0,
        'net_payable' => 0,
        'credit_carried_forward' => 0,
    ];

    protected $fillable = [
        'period', 'output_vat', 'input_vat', 'credit_brought_forward', 'net_payable',
        'credit_carried_forward', 'figures', 'status', 'filed_reference', 'filed_on', 'filed_by',
    ];

    protected $casts = [
        'output_vat' => 'decimal:2',
        'input_vat' => 'decimal:2',
        'credit_brought_forward' => 'decimal:2',
        'net_payable' => 'decimal:2',
        'credit_carried_forward' => 'decimal:2',
        'figures' => 'array',
        'filed_on' => 'date',
    ];

    public function filer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'filed_by');
    }
}
