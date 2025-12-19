<?php

namespace App\Http\Controllers\Billing;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Stripe\Webhook;
use Stripe\Exception\SignatureVerificationException;
use Modules\Core\Models\Tenant;

class StripeWebhookController
{
    public function __invoke(Request $request): Response
    {
        $payload = $request->getContent();
        $signature = $request->header('Stripe-Signature');
        $secret = config('services.stripe.webhook_secret');

        if (! $secret) {
            Log::warning('Stripe webhook received but STRIPE_WEBHOOK_SECRET is not set.', [
                'payload' => $payload,
            ]);
            return response()->json(['error' => 'Webhook secret not configured'], 500);
        }

        try {
            $event = Webhook::constructEvent($payload, $signature, $secret);
        } catch (SignatureVerificationException $e) {
            Log::warning('Stripe webhook signature verification failed.', [
                'error' => $e->getMessage(),
            ]);
            return response()->json(['error' => 'Invalid signature'], 403);
        }

        Log::info('Stripe webhook verified', [
            'type' => $event->type,
            'id' => $event->id,
        ]);

        $this->handleEvent($event);

        return response()->noContent();
    }

    protected function handleEvent(\Stripe\Event $event): void
    {
        switch ($event->type) {
            case 'invoice.payment_succeeded':
                $customer = $event->data->object->customer;
                $this->updateTenantByStripeCustomer($customer, 'active');
                break;

            case 'invoice.payment_failed':
                $customer = $event->data->object->customer;
                $this->updateTenantByStripeCustomer($customer, 'past_due', now()->addDays(7));
                break;

            case 'customer.subscription.deleted':
                $customer = $event->data->object->customer;
                $this->updateTenantByStripeCustomer($customer, 'canceled');
                break;

            default:
                Log::debug('Unhandled Stripe webhook event', ['type' => $event->type]);
        }
    }

    protected function updateTenantByStripeCustomer(string $customerId, string $status, ?\Carbon\Carbon $graceEndsAt = null): void
    {
        // For now, we map Stripe customer_id to tenant via a simple convention:
        // tenant.id = customer_id (or you can store stripe_customer_id on tenant later)
        $tenant = Tenant::find($customerId);

        if (! $tenant) {
            Log::warning('Tenant not found for Stripe customer', ['customer_id' => $customerId]);
            return;
        }

        $tenant->update([
            'subscription_status' => $status,
            'grace_ends_at' => $graceEndsAt,
            'suspended_at' => $status === 'suspended' ? now() : null,
        ]);

        Log::info('Tenant subscription updated via Stripe webhook', [
            'tenant_id' => $tenant->id,
            'status' => $status,
            'grace_ends_at' => $graceEndsAt,
        ]);
    }
}
