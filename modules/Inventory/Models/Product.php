<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Item sold or bought. Stock items carry quantities per location; services do not.
 *
 * cost_price is the moving average unit cost excluding VAT and is maintained only by
 * Modules\Inventory\Services\InventoryService. selling_price is the customer price;
 * whether it includes VAT follows the "finance.prices_include_vat" setting.
 */
class Product extends Model
{
    use SoftDeletes, LogsActivity;

    public const TYPE_STOCK = 'stock';
    public const TYPE_SERVICE = 'service';

    public const TYPES = [
        self::TYPE_STOCK => 'Stock item',
        self::TYPE_SERVICE => 'Service / non-stock',
    ];

    protected $attributes = ['type' => self::TYPE_STOCK, 'tax_category' => 'standard', 'cost_price' => 0, 'is_active' => true];

    protected $fillable = [
        'name', 'sku', 'barcode', 'description', 'category_id', 'unit_id', 'type',
        'selling_price', 'tax_category', 'reorder_level', 'reorder_quantity', 'is_active',
        'image_path', 'metadata',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'cost_price' => 'decimal:4',
        'selling_price' => 'decimal:2',
        'reorder_level' => 'decimal:3',
        'reorder_quantity' => 'decimal:3',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (Product $product) {
            $product->sku = strtoupper(trim((string) $product->sku));
            $product->barcode = filled($product->barcode) ? trim((string) $product->barcode) : null;
            $product->type ??= self::TYPE_STOCK;
            $product->tax_category ??= 'standard';
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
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

    public function scopeStockItems(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_STOCK);
    }

    /** Products at or below their reorder level (across all locations visible to the user). */
    public function scopeLowStock(Builder $query): Builder
    {
        return $query->stockItems()->where('reorder_level', '>', 0)
            ->whereRaw('(select coalesce(sum(quantity), 0) from stocks where stocks.product_id = products.id) <= products.reorder_level');
    }

    public function isStockItem(): bool
    {
        return $this->type === self::TYPE_STOCK;
    }

    public function quantityAt(int $locationId): float
    {
        return (float) $this->stocks()->where('location_id', $locationId)->value('quantity');
    }

    public function getTotalStockAttribute(): float
    {
        return (float) $this->stocks()->sum('quantity');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'sku', 'selling_price', 'cost_price', 'tax_category', 'is_active'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
