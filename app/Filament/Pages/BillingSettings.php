<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

/** Shows which billing integrations are configured and the webhook URLs to register. */
class BillingSettings extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationGroup = 'Billing';

    protected static ?string $navigationLabel = 'Integrations';

    protected static string $view = 'filament.pages.billing-settings';

    public function getViewData(): array
    {
        $secret = (string) config('vecna.billing.mpesa_callback_secret');

        return [
            'stripeConfigured' => filled(config('services.stripe.secret')) && filled(config('services.stripe.webhook_secret')),
            'mpesaConfigured' => filled(config('services.mpesa.key')) && filled(config('services.mpesa.secret')) && filled(config('services.mpesa.shortcode')) && $secret !== '',
            'stripeWebhookUrl' => route('webhooks.stripe'),
            'mpesaWebhookUrl' => $secret !== '' ? route('webhooks.mpesa', ['secret' => '••••' . substr($secret, -4)]) : 'Set MPESA_CALLBACK_SECRET first',
        ];
    }
}
