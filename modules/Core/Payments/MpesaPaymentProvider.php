<?php

namespace Modules\Core\Payments;

use Modules\Core\Models\SubscriptionPayment;
use Modules\Core\Models\SubscriptionPlan;
use Modules\Core\Models\Tenant;

/**
 * Collects Vecna subscription fees through M-Pesa STK Push. The callback
 * (MpesaWebhookController) is matched by CheckoutRequestID.
 */
class MpesaPaymentProvider implements BillingProvider
{
    public function __construct(protected ?Daraja $daraja = null)
    {
    }

    public function providerKey(): string
    {
        return 'mpesa';
    }

    public function charge(Tenant $tenant, SubscriptionPlan $plan, array $options = []): SubscriptionPayment
    {
        $phone = (string) ($options['phone'] ?? '');
        $amount = (float) $plan->price;

        $result = ($this->daraja ?? Daraja::fromConfig())->stkPush(
            phone: $phone,
            amount: $amount,
            accountReference: strtoupper(substr($tenant->id, 0, 12)),
            description: 'Vecna ' . $plan->name,
            callbackUrl: route('webhooks.mpesa', ['secret' => config('vecna.billing.mpesa_callback_secret')]),
        );

        return SubscriptionPayment::create([
            'tenant_id' => $tenant->id,
            'plan_id' => $plan->id,
            'provider' => 'mpesa',
            'reference' => $result['CheckoutRequestID'],
            'merchant_request_id' => $result['MerchantRequestID'] ?? null,
            'phone_number' => Daraja::normalizePhone($phone),
            'amount' => $amount,
            'currency' => $plan->currency ?? 'KES',
            'status' => SubscriptionPayment::STATUS_PENDING,
            'period_start' => now()->toDateString(),
            'period_end' => ($plan->billing_period === 'yearly' ? now()->addYear() : now()->addMonth())->toDateString(),
        ]);
    }
}
