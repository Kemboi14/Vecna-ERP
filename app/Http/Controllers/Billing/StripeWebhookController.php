<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Modules\Core\Models\SubscriptionPayment;
use Modules\Core\Models\Tenant;
use Modules\Core\Services\SubscriptionService;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stripe webhooks for card subscriptions. Every event is signature-verified.
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, SubscriptionService $subscriptions): Response
    {
        $secret = (string) config('services.stripe.webhook_secret');

        if ($secret === '') {
            return response('Stripe webhooks are not configured.', 503);
        }

        try {
            $event = Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'), $secret);
        } catch (SignatureVerificationException|\UnexpectedValueException) {
            return response('Invalid signature.', 400);
        }

        $object = $event->data->object;

        match ($event->type) {
            'checkout.session.completed' => $this->checkoutCompleted($object, $subscriptions),
            'invoice.paid' => $this->invoicePaid($object, $subscriptions),
            'invoice.payment_failed' => $this->tenantForCustomer($object->customer ?? null)?->markPastDue(),
            'customer.subscription.deleted' => $this->tenantForCustomer($object->customer ?? null)?->cancel(),
            default => null,
        };

        return response('ok');
    }

    protected function checkoutCompleted(object $session, SubscriptionService $subscriptions): void
    {
        $payment = SubscriptionPayment::query()->where('provider', 'stripe')->where('reference', $session->id)->first();

        if (! $payment) {
            Log::warning('Stripe checkout completed for an unknown session.', ['session' => $session->id]);

            return;
        }

        $payment->tenant?->forceFill(['billing_provider_subscription_id' => $session->subscription ?? null])->save();

        if (($session->payment_status ?? null) === 'paid') {
            $subscriptions->paymentSucceeded($payment, [
                'receipt_number' => $session->invoice ?? null,
                'period_start' => now()->toDateString(),
                'period_end' => now()->addMonth()->toDateString(),
            ]);
        }
    }

    /** Renewals: each paid invoice extends the subscription to the invoiced period end. */
    protected function invoicePaid(object $invoice, SubscriptionService $subscriptions): void
    {
        $tenant = $this->tenantForCustomer($invoice->customer ?? null);

        if (! $tenant || ($invoice->billing_reason ?? null) === 'subscription_create') {
            return; // The first invoice is handled by checkout.session.completed.
        }

        $line = $invoice->lines->data[0] ?? null;

        $payment = SubscriptionPayment::query()->firstOrCreate(
            ['provider' => 'stripe', 'reference' => $invoice->id],
            [
                'tenant_id' => $tenant->id,
                'plan_id' => $tenant->plan_id,
                'amount' => round(((int) ($invoice->amount_paid ?? 0)) / 100, 2),
                'currency' => strtoupper((string) ($invoice->currency ?? 'kes')),
                'status' => SubscriptionPayment::STATUS_PENDING,
                'period_start' => $line ? Carbon::createFromTimestamp($line->period->start)->toDateString() : now()->toDateString(),
                'period_end' => $line ? Carbon::createFromTimestamp($line->period->end)->toDateString() : now()->addMonth()->toDateString(),
            ],
        );

        $subscriptions->paymentSucceeded($payment, ['receipt_number' => $invoice->number ?? $invoice->id]);
    }

    protected function tenantForCustomer(?string $customerId): ?Tenant
    {
        return $customerId
            ? Tenant::query()->where('billing_provider_customer_id', $customerId)->first()
            : null;
    }
}
