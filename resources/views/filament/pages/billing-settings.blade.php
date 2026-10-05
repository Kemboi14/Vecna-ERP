<x-filament-panels::page>
    <div class="grid gap-6 md:grid-cols-2">
        <x-filament::section>
            <x-slot name="heading">M-Pesa (Daraja STK Push)</x-slot>
            <x-filament::badge :color="$mpesaConfigured ? 'success' : 'danger'">{{ $mpesaConfigured ? 'Configured' : 'Not configured' }}</x-filament::badge>
            <p class="mt-3 text-sm">Callback URL (generated automatically for each payment):</p>
            <code class="mt-1 block break-all text-xs">{{ $mpesaWebhookUrl }}</code>
            <p class="mt-3 text-sm text-gray-500">Set MPESA_ENV, MPESA_CONSUMER_KEY, MPESA_CONSUMER_SECRET, MPESA_SHORTCODE, MPESA_PASSKEY and MPESA_CALLBACK_SECRET in .env.</p>
        </x-filament::section>
        <x-filament::section>
            <x-slot name="heading">Stripe (cards)</x-slot>
            <x-filament::badge :color="$stripeConfigured ? 'success' : 'gray'">{{ $stripeConfigured ? 'Configured' : 'Optional · not configured' }}</x-filament::badge>
            <p class="mt-3 text-sm">Webhook endpoint to add in the Stripe dashboard:</p>
            <code class="mt-1 block break-all text-xs">{{ $stripeWebhookUrl }}</code>
            <p class="mt-3 text-sm text-gray-500">Events: checkout.session.completed, invoice.paid, invoice.payment_failed, customer.subscription.deleted. Set STRIPE_KEY, STRIPE_SECRET and STRIPE_WEBHOOK_SECRET.</p>
        </x-filament::section>
    </div>
</x-filament-panels::page>
