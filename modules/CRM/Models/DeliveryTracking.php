<?php

namespace Modules\CRM\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryTracking extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'tracking_number',
        'purchase_order_id',
        'status',
        'estimated_delivery_time',
        'actual_delivery_time',
        'current_location',
        'delivery_notes',
        'tracking_events',
        'courier_name',
        'driver_name',
        'driver_phone',
        'proof_of_delivery',
        'delivery_cost',
        'created_by',
        'tenant_id',
    ];

    protected $casts = [
        'estimated_delivery_time' => 'datetime',
        'actual_delivery_time' => 'datetime',
        'tracking_events' => 'array',
        'delivery_cost' => 'decimal:2',
    ];

    protected $hidden = [
        'created_by',
        'tenant_id',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopeByPurchaseOrder($query, $purchaseOrderId)
    {
        return $query->where('purchase_order_id', $purchaseOrderId);
    }

    public function scopeByCourier($query, $courier)
    {
        return $query->where('courier_name', $courier);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isInTransit(): bool
    {
        return $this->status === 'in_transit';
    }

    public function isDelivered(): bool
    {
        return $this->status === 'delivered';
    }

    public function isReturned(): bool
    {
        return $this->status === 'returned';
    }

    public function isOverdue(): bool
    {
        return $this->estimated_delivery_time && 
               $this->estimated_delivery_time->isPast() && 
               !in_array($this->status, ['delivered', 'returned']);
    }

    public function updateStatus(string $status, array $event = []): void
    {
        $this->update([
            'status' => $status,
            'tracking_events' => array_merge($this->tracking_events ?? [], [
                ...$event,
                'timestamp' => now()->toISOString(),
                'status' => $status,
            ]),
        ]);

        if ($status === 'delivered') {
            $this->update(['actual_delivery_time' => now()]);
        }
    }

    public function addTrackingEvent(string $description, ?string $location = null): void
    {
        $events = $this->tracking_events ?? [];
        $events[] = [
            'description' => $description,
            'location' => $location,
            'timestamp' => now()->toISOString(),
        ];

        $this->update(['tracking_events' => $events]);
    }

    public function getTrackingEvents(): array
    {
        return $this->tracking_events ?? [];
    }

    public function getLatestEvent(): ?array
    {
        $events = $this->getTrackingEvents();
        return empty($events) ? null : end($events);
    }

    public function calculateDeliveryTime(): int
    {
        if (!$this->estimated_delivery_time || !$this->actual_delivery_time) {
            return 0;
        }

        return $this->estimated_delivery_time->diffInHours($this->actual_delivery_time);
    }

    public function getEstimatedTimeRemaining(): int
    {
        if (!$this->estimated_delivery_time) {
            return 0;
        }

        return now()->diffInHours($this->estimated_delivery_time, false);
    }
}
