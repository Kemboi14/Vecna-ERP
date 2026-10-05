<?php

namespace Modules\POS\Models;

use App\Traits\BranchAware;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Inventory\Models\Location;

/**
 * A till at a location. Stock sold on it is issued from the register's location.
 */
class PosRegister extends Model
{
    use BranchAware;

    protected $table = 'pos_registers';

    protected $attributes = ['is_active' => true];

    protected $fillable = ['name', 'code', 'location_id', 'branch_id', 'is_active', 'notes'];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (PosRegister $register) {
            $register->code = strtoupper(trim((string) $register->code));

            if ($register->location_id && $register->isDirty('location_id')) {
                $register->branch_id = Location::find($register->location_id)?->branchId();
            }
        });
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(PosShift::class, 'register_id');
    }

    public function openShift(): HasOne
    {
        return $this->hasOne(PosShift::class, 'register_id')->where('status', PosShift::STATUS_OPEN);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function getLabelAttribute(): string
    {
        return "{$this->name} ({$this->code})";
    }
}
