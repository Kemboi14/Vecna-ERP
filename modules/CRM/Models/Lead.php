<?php

namespace Modules\CRM\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lead extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'lead_number',
        'first_name',
        'last_name',
        'company_name',
        'email',
        'phone',
        'mobile',
        'address',
        'city',
        'source',
        'status',
        'estimated_value',
        'follow_up_date',
        'notes',
        'requirements',
        'customer_id',
        'assigned_to',
        'created_by',
        'tenant_id',
    ];

    protected $casts = [
        'estimated_value' => 'decimal:2',
        'follow_up_date' => 'date',
        'requirements' => 'array',
    ];

    protected $hidden = [
        'created_by',
        'tenant_id',
    ];

    protected static function newFactory()
    {
        return \Database\Factories\LeadFactory::new();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'assigned_to');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopeBySource($query, $source)
    {
        return $query->where('source', $source);
    }

    public function scopeByAssignedTo($query, $userId)
    {
        return $query->where('assigned_to', $userId);
    }

    public function scopeNeedsFollowUp($query)
    {
        return $query->where('follow_up_date', '<=', now())
                    ->whereIn('status', ['new', 'contacted', 'qualified']);
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->company_name ?? $this->full_name;
    }

    public function isNew(): bool
    {
        return $this->status === 'new';
    }

    public function isQualified(): bool
    {
        return $this->status === 'qualified';
    }

    public function isWon(): bool
    {
        return $this->status === 'won';
    }

    public function isLost(): bool
    {
        return $this->status === 'lost';
    }

    public function needsFollowUp(): bool
    {
        return $this->follow_up_date && $this->follow_up_date->isPast() && 
               in_array($this->status, ['new', 'contacted', 'qualified']);
    }

    public function convertToCustomer(Customer $customer = null): Customer
    {
        if (!$customer) {
            $customer = Customer::create([
                'customer_code' => 'CUST-' . $this->id,
                'company_name' => $this->company_name,
                'contact_person' => $this->full_name,
                'email' => $this->email,
                'phone' => $this->phone,
                'mobile' => $this->mobile,
                'address' => $this->address,
                'city' => $this->city,
                'customer_type' => 'business',
                'status' => 'active',
                'assigned_to' => $this->assigned_to,
                'created_by' => $this->created_by,
                'tenant_id' => $this->tenant_id,
            ]);
        }

        $this->update([
            'status' => 'won',
            'customer_id' => $customer->id,
        ]);

        return $customer;
    }

    public function calculateLeadScore(): int
    {
        $score = 0;

        // Source scoring
        $sourceScores = [
            'referral' => 30,
            'website' => 20,
            'trade_show' => 25,
            'social_media' => 15,
            'cold_call' => 5,
            'walk_in' => 10,
            'advertisement' => 10,
        ];

        $score += $sourceScores[$this->source] ?? 0;

        // Value scoring
        if ($this->estimated_value) {
            $score += min(40, $this->estimated_value / 10000);
        }

        // Status scoring
        $statusScores = [
            'qualified' => 20,
            'proposal_sent' => 15,
            'negotiation' => 25,
        ];

        $score += $statusScores[$this->status] ?? 0;

        return min(100, $score);
    }
}
