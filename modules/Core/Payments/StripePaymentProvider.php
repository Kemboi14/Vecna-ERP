<?php

namespace Modules\Core\Payments;

use Modules\Core\Models\SubscriptionPayment;
use Modules\Core\Models\SubscriptionPlan;
use Modules\Core\Models\Tenant;
use RuntimeException;
use Stripe\StripeClient;

/**
 * Card billing through Stripe Checkout (subscription mode). The tenant is linked to
 * Stripe by billing_provider_customer_id, which webhooks use for matching.
 */
class StripePaymentProvider implements BillingProvider
{
    public function providerKey(): string
    {
        return 'stripe';
    }

    protected function client(): StripeClient
    {
        $secret = config('services.stripe.secret');

        if (! $secret) {
            throw new RuntimeException('Stripe is not configured: STRIPE_SECRET is missing.');
        }

        return new StripeClient($secret);
    }

    public function ensureCustomer(Tenant $tenant, ?string $email = null): string
    {
        if ($tenant->billing_provider_customer_id && $tenant->billing_provider === 'stripe') {
            return $tenant->billing_provider_customer_id;
        }

        $customer = $this->client()->customers->create([
            'name' => $tenant->name,
            'email' => $email,
            'metadata' => ['tenant_id' => $tenant->id],
        ]);

        $tenant->forceFill([
            'billing_provider' => 'stripe',
            'billing_provider_customer_id' => $customer->id,
        ])->save();

        return $customer->id;
    }

    /**
     * Creates a Checkout session; options['success_url'], options['cancel_url'], options['email'].
     * The returned payment's payload contains the hosted checkout URL.
     */
    public function charge(Tenant $tenant, SubscriptionPlan $plan, array $options = []): SubscriptionPayment
    {
        if (! $plan->stripe_price_id) {
            throw new RuntimeException("Plan {$plan->name} has no Stripe price id.");
        }

        $session = $this->client()->checkout->sessions->create([
            'mode' => 'subscription',
            'customer' => $this->ensureCustomer($tenant, $options['email'] ?? null),
            'line_items' => [['price' => $plan->stripe_price_id, 'quantity' => 1]],
            'success_url' => $options['success_url'] ?? $tenant->url('/app'),
            'cancel_url' => $options['cancel_url'] ?? $tenant->url('/app'),
            'metadata' => ['tenant_id' => $tenant->id, 'plan_id' => $plan->id],
        ]);

        return SubscriptionPayment::create([
            'tenant_id' => $tenant->id,
            'plan_id' => $plan->id,
            'provider' => 'stripe',
            'reference' => $session->id,
            'amount' => (float) $plan->price,
            'currency' => $plan->currency ?? 'KES',
            'status' => SubscriptionPayment::STATUS_PENDING,
            'payload' => ['checkout_url' => $session->url],
        ]);
    }
}
