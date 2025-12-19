<?php

namespace Modules\Analytics\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dashboard extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'category',
        'layout',
        'widgets',
        'filters',
        'refresh_interval',
        'is_public',
        'is_active',
        'created_by',
        'tenant_id',
    ];

    protected $casts = [
        'layout' => 'array',
        'widgets' => 'array',
        'filters' => 'array',
        'is_public' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(\Modules\Core\Models\Tenant::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopePublic($query)
    {
        return $query->where('is_public', true);
    }

    public function scopeByCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    public function scopeForTenant($query)
    {
        return $query->where('tenant_id', tenant()?->id);
    }

    public function getWidgets(): array
    {
        return $this->widgets ?? [];
    }

    public function addWidget(array $widget): void
    {
        $widgets = $this->getWidgets();
        $widgets[] = $widget;
        $this->update(['widgets' => $widgets]);
    }

    public function removeWidget(string $widgetId): void
    {
        $widgets = $this->getWidgets();
        $widgets = array_filter($widgets, fn($widget) => $widget['id'] !== $widgetId);
        $this->update(['widgets' => array_values($widgets)]);
    }

    public function updateWidget(string $widgetId, array $widgetData): void
    {
        $widgets = $this->getWidgets();
        $widgets = array_map(function($widget) use ($widgetId, $widgetData) {
            if ($widget['id'] === $widgetId) {
                return array_merge($widget, $widgetData);
            }
            return $widget;
        }, $widgets);
        $this->update(['widgets' => $widgets]);
    }

    public function duplicate(string $newName, string $newSlug): Dashboard
    {
        $newDashboard = $this->replicate([
            'name',
            'description',
            'category',
            'layout',
            'widgets',
            'filters',
            'refresh_interval',
            'is_public',
        ]);

        $newDashboard->name = $newName;
        $newDashboard->slug = $newSlug;
        $newDashboard->created_by = auth()->id();
        $newDashboard->save();

        return $newDashboard;
    }

    public static function findBySlug(string $slug): ?Dashboard
    {
        return static::where('slug', $slug)->active()->first();
    }

    public function getWidgetCount(): int
    {
        return count($this->getWidgets());
    }

    public function hasWidget(string $widgetId): bool
    {
        return collect($this->getWidgets())->contains('id', $widgetId);
    }

    public function getWidget(string $widgetId): ?array
    {
        return collect($this->getWidgets())->firstWhere('id', $widgetId);
    }
}
