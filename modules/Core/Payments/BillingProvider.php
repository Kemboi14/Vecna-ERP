<?php

namespace Modules\Core\Payments;

use Modules\Core\Models\Tenant;

interface BillingProvider
{
    public function providerKey(): string;

    public function createCustomer(Tenant $tenant): array;

    public function createSubscription(Tenant $tenant, int $planId): array;

    public function cancelSubscription(Tenant $tenant): array;
}
