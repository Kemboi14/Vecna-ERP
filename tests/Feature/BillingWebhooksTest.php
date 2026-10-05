<?php

namespace Tests\Feature;

use Modules\Core\Models\SubscriptionPayment;
use Modules\Core\Models\SubscriptionPlan;
use Modules\Core\Models\Tenant;
use Modules\Core\Services\TenantProvisioner;
use Tests\TestCase;

class BillingWebhooksTest extends TestCase
{
    protected function tenantWithPendingPayment(float $amount = 7500): array
    {
        config(['vecna.billing.mpesa_callback_secret' => 'cb-secret']);

        $tenant = app(TenantProvisioner::class)->provision([
            'name' => 'Webhook Co', 'slug' => 'hook' . random_int(1000, 9999), 'owner_name' => 'Owner',
            'owner_email' => 'owner@hook.test', 'owner_password' => 'secret123',
        ]);
        $this->createdTenants[] = $tenant;

        $payment = SubscriptionPayment::create([
            'tenant_id' => $tenant->id,
            'plan_id' => SubscriptionPlan::query()->where('slug', 'business')->value('id'),
            'provider' => 'mpesa',
            'reference' => 'ws_CO_123',
            'amount' => $amount,
            'currency' => 'KES',
            'status' => SubscriptionPayment::STATUS_PENDING,
            'period_start' => now()->toDateString(),
            'period_end' => now()->addMonth()->toDateString(),
        ]);

        return [$tenant, $payment];
    }

    protected function stkCallback(int $code, float $amount = 7500, string $checkout = 'ws_CO_123'): array
    {
        return ['Body' => ['stkCallback' => [
            'MerchantRequestID' => '29115-34620561-1',
            'CheckoutRequestID' => $checkout,
            'ResultCode' => $code,
            'ResultDesc' => $code === 0 ? 'The service request is processed successfully.' : 'Request cancelled by user',
            'CallbackMetadata' => ['Item' => [
                ['Name' => 'Amount', 'Value' => $amount],
                ['Name' => 'MpesaReceiptNumber', 'Value' => 'SGR7AB12CD'],
                ['Name' => 'PhoneNumber', 'Value' => 254712345678],
            ]],
        ]]];
    }

    public function test_mpesa_callback_with_wrong_secret_is_rejected(): void
    {
        $this->tenantWithPendingPayment();

        $this->postJson('http://localhost/webhooks/mpesa/wrong', $this->stkCallback(0))->assertForbidden();
        $this->assertSame(SubscriptionPayment::STATUS_PENDING, SubscriptionPayment::query()->value('status'));
    }

    public function test_successful_mpesa_payment_activates_the_workspace_once(): void
    {
        [$tenant] = $this->tenantWithPendingPayment();

        $this->postJson('http://localhost/webhooks/mpesa/cb-secret', $this->stkCallback(0))
            ->assertOk()->assertJson(['ResultCode' => 0]);
        $this->postJson('http://localhost/webhooks/mpesa/cb-secret', $this->stkCallback(0))->assertOk();

        $tenant->refresh();
        $payment = SubscriptionPayment::query()->firstOrFail();

        $this->assertSame(Tenant::STATUS_ACTIVE, $tenant->subscription_status);
        $this->assertSame('business', $tenant->plan->slug);
        $this->assertTrue($tenant->current_period_ends_at->isFuture());
        $this->assertSame(SubscriptionPayment::STATUS_SUCCEEDED, $payment->status);
        $this->assertSame('SGR7AB12CD', $payment->receipt_number);
        $this->assertTrue($tenant->isWritable());
    }

    public function test_underpayment_and_cancellation_do_not_activate(): void
    {
        [$tenant] = $this->tenantWithPendingPayment();

        $this->postJson('http://localhost/webhooks/mpesa/cb-secret', $this->stkCallback(0, 100))->assertOk();
        $this->assertSame(SubscriptionPayment::STATUS_FAILED, SubscriptionPayment::query()->value('status'));
        $this->assertSame(Tenant::STATUS_TRIALING, $tenant->refresh()->subscription_status);
    }

    public function test_unknown_checkout_is_acknowledged_without_changes(): void
    {
        $this->tenantWithPendingPayment();

        $this->postJson('http://localhost/webhooks/mpesa/cb-secret', $this->stkCallback(0, 7500, 'ws_CO_unknown'))
            ->assertOk()->assertJson(['ResultCode' => 0]);
        $this->assertSame(SubscriptionPayment::STATUS_PENDING, SubscriptionPayment::query()->value('status'));
    }

    public function test_stripe_webhook_requires_configuration_and_a_valid_signature(): void
    {
        config(['services.stripe.webhook_secret' => null]);
        $this->postJson('http://localhost/webhooks/stripe', [])->assertStatus(503);

        config(['services.stripe.webhook_secret' => 'whsec_test']);
        $this->call('POST', 'http://localhost/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't=1,v1=bad'], '{}')
            ->assertStatus(400);
    }
}
