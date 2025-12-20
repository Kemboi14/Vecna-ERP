<?php

namespace Modules\CRM\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'supplier_code',
        'company_name',
        'contact_person',
        'email',
        'phone',
        'mobile',
        'address',
        'city',
        'postal_code',
        'country',
        'supplier_type',
        'status',
        'tax_pin',
        'payment_terms',
        'credit_limit',
        'delivery_lead_time_days',
        'rating',
        'notes',
        'certifications',
        'created_by',
        'tenant_id',
    ];

    protected $casts = [
        'credit_limit' => 'decimal:2',
        'rating' => 'decimal:1',
        'certifications' => 'array',
    ];

    protected $hidden = [
        'created_by',
        'tenant_id',
    ];

    protected static function newFactory()
    {
        return \Database\Factories\SupplierFactory::new();
    }

    public function createdBy()
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    public function catalogItems(): HasMany
    {
        return $this->hasMany(SupplierCatalog::class);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeByType($query, $type)
    {
        return $query->where('supplier_type', $type);
    }

    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopeByRating($query, $minRating)
    {
        return $query->where('rating', '>=', $minRating);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isBlacklisted(): bool
    {
        return $this->status === 'blacklisted';
    }

    public function updateRating(float $newRating): void
    {
        $this->update(['rating' => $newRating]);
    }

    public function calculateSupplierScore(): int
    {
        $score = 0;

        // Status scoring
        switch ($this->status) {
            case 'active':
                $score += 40;
                break;
            case 'inactive':
                $score += 20;
                break;
            case 'suspended':
                $score += 5;
                break;
        }

        // Rating scoring
        if ($this->rating) {
            $score += $this->rating * 10;
        }

        // Credit limit bonus
        if ($this->credit_limit > 0) {
            $score += min(20, $this->credit_limit / 50000);
        }

        // Certifications bonus
        if ($this->certifications && count($this->certifications) > 0) {
            $score += 10;
        }

        return min(100, $score);
    }

    public function getAverageDeliveryTime(): int
    {
        return $this->purchaseOrders()
            ->where('status', 'delivered')
            ->avg(\DB::raw('julianday(actual_delivery_date) - julianday(expected_delivery_date)')) ?? 
            $this->delivery_lead_time_days;
    }

    public function getOnTimeDeliveryRate(): float
    {
        $deliveredOrders = $this->purchaseOrders()->where('status', 'delivered')->count();
        $onTimeOrders = $this->purchaseOrders()
            ->where('status', 'delivered')
            ->whereRaw('actual_delivery_date <= expected_delivery_date')
            ->count();

        return $deliveredOrders > 0 ? ($onTimeOrders / $deliveredOrders) * 100 : 0;
    }
}
