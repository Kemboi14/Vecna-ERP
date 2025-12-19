<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-6">
            <div class="text-lg font-semibold">Webhook Endpoints</div>
            <div class="mt-4 grid gap-4">
                <div>
                    <div class="text-sm font-medium text-gray-700">Stripe</div>
                    <div class="mt-1 font-mono text-sm text-gray-900">{{ $this->stripeWebhookUrl }}</div>
                    <div class="mt-1 text-sm {{ $this->stripeConfigured ? 'text-green-600' : 'text-red-600' }}">
                        {{ $this->stripeConfigured ? 'Configured' : 'Missing STRIPE_SECRET and/or STRIPE_WEBHOOK_SECRET' }}
                    </div>
                </div>

                <div>
                    <div class="text-sm font-medium text-gray-700">M-Pesa</div>
                    <div class="mt-1 font-mono text-sm text-gray-900">{{ $this->mpesaWebhookUrl }}</div>
                    <div class="mt-1 text-sm {{ $this->mpesaConfigured ? 'text-green-600' : 'text-red-600' }}">
                        {{ $this->mpesaConfigured ? 'Configured' : 'Missing MPESA_CONSUMER_KEY / MPESA_CONSUMER_SECRET / MPESA_SHORTCODE' }}
                    </div>
                </div>
            </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-6">
            <div class="text-lg font-semibold">Notes</div>
            <div class="mt-2 text-sm text-gray-700">
                Webhook routes are CSRF-exempt and intended for server-to-server callbacks.
            </div>
        </div>
    </div>
</x-filament-panels::page>
