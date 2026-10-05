<?php

namespace Modules\Sales\Support;

use Illuminate\Support\Carbon;
use Modules\Core\Services\Settings;
use Modules\CRM\Models\Customer;
use Modules\Inventory\Models\Location;
use Modules\Sales\Exceptions\SalesException;

/**
 * Defaults and header validation shared by the sales document services.
 */
final class SalesDefaults
{
    public static function pricesIncludeVat(): bool
    {
        return (bool) app(Settings::class)->get('finance.prices_include_vat', true);
    }

    /** The user's branch, otherwise the first active top-level location. */
    public static function locationId(): ?int
    {
        $branch = auth()->user()?->branch_id;

        return $branch ?: Location::query()->whereNull('parent_id')->where('is_active', true)->orderBy('id')->value('id');
    }

    public static function customer(mixed $id): Customer
    {
        $customer = filled($id) ? Customer::query()->find($id) : null;

        if (! $customer) {
            throw new SalesException('Choose a customer.');
        }

        if (! $customer->is_active) {
            throw new SalesException("Customer {$customer->name} is inactive. Reactivate the customer before creating documents for them.");
        }

        return $customer;
    }

    public static function location(mixed $id): ?int
    {
        if (! filled($id)) {
            return null;
        }

        $location = Location::query()->find($id);

        if (! $location) {
            throw new SalesException('The selected stock location does not exist.');
        }

        return $location->id;
    }

    public static function date(mixed $value, ?Carbon $fallback = null): Carbon
    {
        return filled($value) ? Carbon::parse($value)->startOfDay() : ($fallback ?? today());
    }
}
