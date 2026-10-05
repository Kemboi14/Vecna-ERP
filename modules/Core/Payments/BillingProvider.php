<?php

namespace Modules\Core\Payments;

use Modules\Core\Models\SubscriptionPayment;
use Modules\Core\Models\SubscriptionPlan;
use Modules\Core\Models\Tenant;

interface BillingProvider
{
    public function providerKey(): string;

    /**
     * Start a subscription charge for one billing period. Returns the pending payment record.
     *
     * @param array<string, mixed> $options e.g. ['phone' => '0712...'] for M-Pesa
     */
    public function charge(Tenant $tenant, SubscriptionPlan $plan, array $options = []): SubscriptionPayment;
}
