<?php

namespace Modules\Sales\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\CRM\Models\Customer;
use Modules\Inventory\Models\Location;

/**
 * Shared header behaviour of sales documents (quotation, order, invoice, credit note, receipt).
 */
trait HasDocumentLines
{
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusLabel(): string
    {
        return static::STATUSES[$this->status] ?? ucfirst(str_replace('_', ' ', (string) $this->status));
    }

    public static function statusColor(?string $status): string
    {
        return static::STATUS_COLORS[$status] ?? 'gray';
    }

    /** Number to show on screens (drafts have no number yet). */
    public function displayNumber(): string
    {
        return $this->number ?: 'Draft #' . $this->getKey();
    }

    /** Customer name as printed: the snapshot when captured, otherwise the live record. */
    public function billToName(): string
    {
        return (string) ($this->customer_name ?: $this->customer?->name);
    }

    public function billToPin(): ?string
    {
        return $this->customer_kra_pin ?: $this->customer?->kra_pin;
    }

    public function billToAddress(): ?string
    {
        return $this->customer_address ?: static::addressOf($this->customer);
    }

    public static function addressOf(?Customer $customer): ?string
    {
        if (! $customer) {
            return null;
        }

        $parts = array_filter([$customer->address, $customer->city, $customer->country !== 'Kenya' ? $customer->country : null]);

        return $parts ? mb_substr(implode(', ', $parts), 0, 255) : null;
    }
}
