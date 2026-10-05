<?php

namespace Modules\POS\Models;

use App\Models\User;
use App\Traits\BranchAware;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Finance\Models\JournalEntry;
use Modules\Inventory\Models\Location;

/**
 * A cashier's session on a register. Opened and closed only through ShiftService.
 */
class PosShift extends Model
{
    use BranchAware;

    public const STATUS_OPEN = 'open';
    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [
        self::STATUS_OPEN => 'Open',
        self::STATUS_CLOSED => 'Closed',
    ];

    protected $table = 'pos_shifts';

    protected $attributes = ['status' => self::STATUS_OPEN, 'opening_float' => 0];

    protected $fillable = ['register_id', 'user_id', 'location_id', 'branch_id', 'opening_float', 'opening_notes'];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'opening_float' => 'decimal:2',
        'cash_sales' => 'decimal:2',
        'cash_refunds' => 'decimal:2',
        'expected_cash' => 'decimal:2',
        'counted_cash' => 'decimal:2',
        'variance' => 'decimal:2',
        'z_report' => 'array',
    ];

    public function register(): BelongsTo
    {
        return $this->belongsTo(PosRegister::class, 'register_id');
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'shift_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(PosRefund::class, 'shift_id');
    }

    public function varianceEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'variance_journal_entry_id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    /** Open shift of a cashier (any register), if any. */
    public static function openFor(User|int $user): ?self
    {
        return static::query()->withoutGlobalScopes()->open()
            ->where('user_id', $user instanceof User ? $user->id : $user)
            ->latest('id')
            ->first();
    }
}
