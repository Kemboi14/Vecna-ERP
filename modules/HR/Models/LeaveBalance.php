<?php

namespace Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Leave position of one employee for one leave type and calendar year.
 * available = entitled + carried_forward - taken - pending.
 * Balances are maintained by LeaveService only.
 */
class LeaveBalance extends Model
{
    protected $fillable = ['employee_id', 'leave_type_id', 'year'];

    protected $attributes = ['entitled' => 0, 'carried_forward' => 0, 'taken' => 0, 'pending' => 0];

    protected $casts = [
        'year' => 'integer',
        'entitled' => 'decimal:2',
        'carried_forward' => 'decimal:2',
        'taken' => 'decimal:2',
        'pending' => 'decimal:2',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function available(): float
    {
        return round((float) $this->entitled + (float) $this->carried_forward - (float) $this->taken - (float) $this->pending, 2);
    }

    public function getAvailableAttribute(): float
    {
        return $this->available();
    }
}
