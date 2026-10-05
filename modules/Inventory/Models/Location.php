<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place that holds stock. Top-level locations are branches; shops and stores
 * can sit under a branch. Branch-scoped records use the top-level location id.
 */
class Location extends Model
{
    public const TYPES = [
        'branch' => 'Branch',
        'shop' => 'Shop / outlet',
        'warehouse' => 'Warehouse / store',
    ];

    protected $fillable = ['name', 'code', 'type', 'parent_id', 'address', 'phone', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (Location $location) {
            $location->code = strtoupper((string) $location->code);

            if ($location->parent_id && $location->exists && $location->parent_id === $location->id) {
                throw new \InvalidArgumentException('A location cannot be its own parent.');
            }
        });

        static::deleting(function (Location $location) {
            if ($location->stocks()->where('quantity', '!=', 0)->exists() || $location->movements()->exists()) {
                throw new \RuntimeException('This location has stock history. Deactivate it instead of deleting it.');
            }
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isBranch(): bool
    {
        return $this->parent_id === null;
    }

    /** Id of the top-level location (branch) this location belongs to. */
    public function branchId(): int
    {
        $location = $this;
        $guard = 0;

        while ($location->parent_id && $guard++ < 10) {
            $parent = static::query()->find($location->parent_id);

            if (! $parent) {
                break;
            }

            $location = $parent;
        }

        return (int) $location->id;
    }

    public function getLabelAttribute(): string
    {
        return "{$this->name} ({$this->code})";
    }
}
