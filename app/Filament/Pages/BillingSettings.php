<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

class BillingSettings extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationGroup = 'SaaS Management';

    protected static ?string $navigationLabel = 'Billing Settings';

    protected static string $view = 'filament.pages.billing-settings';

    public string $stripeWebhookUrl;

    public string $mpesaWebhookUrl;

    public bool $stripeConfigured;

    public bool $mpesaConfigured;

    public function mount(): void
    {
        $this->stripeWebhookUrl = url('/webhooks/stripe');
        $this->mpesaWebhookUrl = url('/webhooks/mpesa');

        $this->stripeConfigured = (bool) config('services.stripe.secret') && (bool) config('services.stripe.webhook_secret');
        $this->mpesaConfigured = (bool) config('services.mpesa.key') && (bool) config('services.mpesa.secret') && (bool) config('services.mpesa.shortcode');
    }
}
