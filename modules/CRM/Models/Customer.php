<?php

namespace Modules\CRM\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'customer_code',
        'company_name',
        'contact_person',
        'email',
        'phone',
        'mobile',
        'address',
        'city',
        'postal_code',
        'country',
        'industry',
        'customer_type',
        'status',
        'credit_limit',
        'last_contact_date',
        'notes',
        'social_media',
        'custom_fields',
        'assigned_to',
        'created_by',
        'tenant_id',
    ];

    protected $casts = [
        'credit_limit' => 'decimal:2',
        'last_contact_date' => 'date',
        'social_media' => 'array',
        'custom_fields' => 'array',
    ];

    protected $hidden = [
        'created_by',
        'tenant_id',
    ];

    protected static function newFactory()
    {
        return \Database\Factories\CustomerFactory::new();
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'assigned_to');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function salesPipelines(): HasMany
    {
        return $this->hasMany(SalesPipeline::class);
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
        return $query->where('customer_type', $type);
    }

    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopeByIndustry($query, $industry)
    {
        return $query->where('industry', $industry);
    }

    public function getFullNameAttribute(): string
    {
        return $this->company_name ?? $this->contact_person;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isLead(): bool
    {
        return $this->status === 'lead';
    }

    public function isProspect(): bool
    {
        return $this->status === 'prospect';
    }

    public function updateLastContactDate(): void
    {
        $this->update(['last_contact_date' => now()]);
    }

    public function calculateCustomerScore(): int
    {
        $score = 0;
        
        // Base score for status
        switch ($this->status) {
            case 'active':
                $score += 50;
                break;
            case 'prospect':
                $score += 30;
                break;
            case 'lead':
                $score += 10;
                break;
        }

        // Credit limit bonus
        if ($this->credit_limit > 0) {
            $score += min(20, $this->credit_limit / 10000);
        }

        // Recent contact bonus
        if ($this->last_contact_date && $this->last_contact_date->diffInDays(now()) <= 30) {
            $score += 10;
        }

        return min(100, $score);
    }
}
