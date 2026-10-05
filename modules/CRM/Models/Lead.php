<?php

namespace Modules\CRM\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\DocumentNumber;

class Lead extends Model
{
    public const SOURCES = [
        'walk_in' => 'Walk-in',
        'referral' => 'Referral',
        'website' => 'Website',
        'phone' => 'Phone call',
        'social_media' => 'Social media',
        'event' => 'Event / exhibition',
        'other' => 'Other',
    ];

    public const STATUSES = [
        'new' => 'New',
        'contacted' => 'Contacted',
        'qualified' => 'Qualified',
        'proposal' => 'Proposal sent',
        'won' => 'Won',
        'lost' => 'Lost',
    ];

    protected $fillable = [
        'number', 'name', 'company_name', 'email', 'phone', 'source', 'status', 'estimated_value',
        'next_follow_up', 'notes', 'lost_reason', 'customer_id', 'assigned_to', 'created_by', 'converted_at',
    ];

    protected $casts = [
        'estimated_value' => 'decimal:2',
        'next_follow_up' => 'date',
        'converted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Lead $lead) {
            $lead->number ??= DocumentNumber::code('LEAD');
            $lead->created_by ??= auth()->id();
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(LeadActivity::class)->latest('occurred_at');
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, ['won', 'lost'], true);
    }

    /** Create (or return the linked) customer for this lead and mark it won. */
    public function convert(): Customer
    {
        if ($this->customer_id) {
            return $this->customer;
        }

        return DB::transaction(function () {
            $customer = Customer::create([
                'type' => $this->company_name ? 'business' : 'individual',
                'name' => $this->company_name ?: $this->name,
                'contact_person' => $this->company_name ? $this->name : null,
                'email' => $this->email,
                'phone' => $this->phone,
                'assigned_to' => $this->assigned_to,
                'notes' => $this->notes,
            ]);

            $this->forceFill(['customer_id' => $customer->id, 'status' => 'won', 'converted_at' => now()])->save();

            return $customer;
        });
    }
}
