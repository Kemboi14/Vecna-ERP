<?php

namespace Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * Central: a Vecna subscription plan.
 *
 * features: {"modules": ["inventory", ...], "limits": {"max_users": 5, ...}}
 */
class SubscriptionPlan extends Model
{
    use CentralConnection;

    protected $fillable = [
        'name', 'slug', 'description', 'price', 'yearly_price', 'currency', 'billing_period',
        'features', 'highlights', 'stripe_price_id', 'is_featured', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'features' => 'array',
        'highlights' => 'array',
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'price' => 'decimal:2',
        'yearly_price' => 'decimal:2',
    ];

    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class, 'plan_id');
    }

    /** @return list<string> */
    public function modules(): array
    {
        return array_values($this->features['modules'] ?? []);
    }

    public function includesModule(string $module): bool
    {
        return in_array($module, $this->modules(), true);
    }

    /** -1 = unlimited, null = not set (treated as unlimited). */
    public function limit(string $key): ?int
    {
        $value = $this->features['limits'][$key] ?? null;

        return $value === null ? null : (int) $value;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('price');
    }
}
