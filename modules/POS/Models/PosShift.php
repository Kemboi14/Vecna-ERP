<?php

namespace Modules\POS\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Inventory\Models\Location;

class PosShift extends Model
{
    protected $fillable = [
        'user_id',
        'location_id',
        'started_at',
        'ended_at',
        'opening_cash',
        'closing_cash',
        'expected_cash',
        'cash_difference',
        'total_sales',
        'transactions_count',
        'notes',
        'status',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'opening_cash' => 'decimal:2',
        'closing_cash' => 'decimal:2',
        'expected_cash' => 'decimal:2',
        'cash_difference' => 'decimal:2',
        'total_sales' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'shift_id');
    }

    public function closeShift(float $closingCash, ?string $notes = null): void
    {
        $cashSales = $this->sales()
            ->where('payment_method', 'cash')
            ->sum('payable_amount');

        $expectedCash = $this->opening_cash + $cashSales;

        $this->update([
            'ended_at' => now(),
            'closing_cash' => $closingCash,
            'expected_cash' => $expectedCash,
            'cash_difference' => $closingCash - $expectedCash,
            'total_sales' => $this->sales()->sum('payable_amount'),
            'transactions_count' => $this->sales()->count(),
            'notes' => $notes,
            'status' => 'closed',
        ]);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }
}
