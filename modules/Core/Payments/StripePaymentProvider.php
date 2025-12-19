<?php

namespace Modules\Core\Payments;

use Modules\Core\Models\Tenant;

class StripePaymentProvider implements BillingProvider
{
    public function providerKey(): string
    {
        return 'stripe';
    }

    public function createCustomer(Tenant $tenant): array
    {
        return [
            'success' => false,
            'message' => 'Stripe integration not implemented yet.',
        ];
    }

    public function createSubscription(Tenant $tenant, int $planId): array
    {
        return [
            'success' => false,
            'message' => 'Stripe integration not implemented yet.',
        ];
    }

    public function cancelSubscription(Tenant $tenant): array
    {
        return [
            'success' => false,
            'message' => 'Stripe integration not implemented yet.',
        ];
    }
}
