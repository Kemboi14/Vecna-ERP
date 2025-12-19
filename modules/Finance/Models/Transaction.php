<?php

namespace Modules\Finance\Models;

use App\Models\User;
use App\Traits\BranchAware;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Inventory\Models\Location;

class Transaction extends Model
{
    use BranchAware;

    protected $fillable = [
        'type',
        'amount',
        'location_id',
        'branch_id',
        'reference_type',
        'reference_id',
        'description',
        'user_id',
        'transaction_date',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'transaction_date' => 'date',
    ];

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reference()
    {
        return $this->morphTo();
    }
}
