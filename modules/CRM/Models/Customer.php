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
        'customer_category',
        'status',
        'credit_limit',
        'last_contact_date',
        'notes',
        'social_media',
        'custom_fields',
        'assigned_to',
        'created_by',
        'tenant_id',
        // Loyalty fields
        'loyalty_points',
        'lifetime_points',
        'loyalty_tier',
        'tier_discount_percentage',
        'tier_achieved_at',
        'last_points_earned_at',
        // Subscription fields
        'subscription_plan',
        'subscription_status',
        'subscription_amount',
        'subscription_frequency',
        'subscription_start_date',
        'subscription_end_date',
        'next_payment_due',
        'payment_grace_days',
        'suspended_at',
        'suspension_reason',
    ];

    protected $casts = [
        'credit_limit' => 'decimal:2',
        'last_contact_date' => 'date',
        'social_media' => 'array',
        'custom_fields' => 'array',
        'loyalty_points' => 'decimal:2',
        'lifetime_points' => 'decimal:2',
        'tier_discount_percentage' => 'decimal:2',
        'tier_achieved_at' => 'datetime',
        'last_points_earned_at' => 'datetime',
        'subscription_amount' => 'decimal:2',
        'subscription_start_date' => 'date',
        'subscription_end_date' => 'date',
        'next_payment_due' => 'date',
        'suspended_at' => 'datetime',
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

    public function loyaltyTransactions(): HasMany
    {
        return $this->hasMany(LoyaltyPointsTransaction::class);
    }

    public function subscriptionPayments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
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

    /**
     * Check if customer is eligible for loyalty points
     */
    public function isLoyaltyEligible(): bool
    {
        return $this->customer_category === 'retail' && $this->status === 'active';
    }

    /**
     * Check if customer has active subscription
     */
    public function hasActiveSubscription(): bool
    {
        return in_array($this->subscription_status, ['active', 'trial']);
    }

    /**
     * Check if subscription is overdue
     */
    public function isSubscriptionOverdue(): bool
    {
        if (!$this->next_payment_due) {
            return false;
        }

        $gracePeriodEnd = $this->next_payment_due->copy()->addDays($this->payment_grace_days);
        return now()->isAfter($gracePeriodEnd) && $this->subscription_status === 'active';
    }

    /**
     * Get loyalty tier display name
     */
    public function getLoyaltyTierNameAttribute(): string
    {
        return ucfirst($this->loyalty_tier ?? 'bronze');
    }

    /**
     * Get subscription plan display name
     */
    public function getSubscriptionPlanNameAttribute(): string
    {
        return ucfirst($this->subscription_plan ?? 'none');
    }
}
