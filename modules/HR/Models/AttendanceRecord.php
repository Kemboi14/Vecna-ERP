<?php

namespace Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceRecord extends Model
{
    protected $fillable = [
        'employee_id',
        'date',
        'check_in',
        'check_out',
        'hours_worked',
        'status',
        'notes',
    ];

    protected $casts = [
        'date' => 'date',
        'check_in' => 'datetime',
        'check_out' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function calculateHoursWorked(): int
    {
        if (!$this->check_in || !$this->check_out) {
            return 0;
        }

        return $this->check_in->diffInMinutes($this->check_out);
    }

    public function markCheckOut(): void
    {
        $this->update([
            'check_out' => now(),
            'hours_worked' => $this->calculateHoursWorked(),
        ]);
    }

    public function isLate(string $expectedTime = '09:00'): bool
    {
        if (!$this->check_in) {
            return false;
        }

        $expected = \Carbon\Carbon::parse($this->date->format('Y-m-d') . ' ' . $expectedTime);
        return $this->check_in->greaterThan($expected);
    }
}
