<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseCategory extends Model
{
    protected $attributes = ['default_tax_category' => 'exempt', 'is_active' => true];

    protected $fillable = ['name', 'slug', 'account_id', 'default_tax_category', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (ExpenseCategory $category) {
            if (blank($category->slug)) {
                $base = \Illuminate\Support\Str::slug($category->name) ?: 'category';
                $slug = $base;
                $i = 2;

                while (static::query()->where('slug', $slug)->whereKeyNot($category->getKey())->exists()) {
                    $slug = $base . '-' . $i++;
                }

                $category->slug = $slug;
            }
        });
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
