<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Support\Facades\Log;

class BillingWebhooksTest extends TestCase
{
    /** @test */
    public function stripe_webhook_returns_500_if_secret_not_set()
    {
        config(['services.stripe.webhook_secret' => null]);

        $response = $this->post('/webhooks/stripe', [], [
            'Stripe-Signature' => 'fake-signature',
        ]);

        $response->assertStatus(500);
        $response->assertJson(['error' => 'Webhook secret not configured']);
    }

    /** @test */
    public function stripe_webhook_returns_403_on_invalid_signature()
    {
        config(['services.stripe.webhook_secret' => 'whsec_test']);

        $response = $this->post('/webhooks/stripe', [], [
            'Stripe-Signature' => 'invalid-signature',
        ]);

        $response->assertStatus(403);
        $response->assertJson(['error' => 'Invalid signature']);
    }

    /** @test */
    public function mpesa_webhook_returns_400_if_required_fields_missing()
    {
        $response = $this->post('/webhooks/mpesa', []);

        $response->assertStatus(400);
        $response->assertJson(['ResultCode' => 1, 'ResultDesc' => 'Invalid payload']);
    }

    /** @test */
    public function mpesa_webhook_returns_404_if_tenant_not_found()
    {
        $payload = [
            'ResultCode' => 0,
            'TransactionID' => 'TX123',
            'MerchantRequestID' => 'nonexistent',
        ];

        $response = $this->post('/webhooks/mpesa', $payload);

        $response->assertStatus(404);
        $response->assertJson(['ResultCode' => 1, 'ResultDesc' => 'Tenant not found']);
    }

    /** @test */
    public function mpesa_webhook_accepts_valid_payload_and_updates_tenant()
    {
        // Create tenant using direct DB insert to avoid tenancy hooks
        \DB::table('tenants')->insert([
            'id' => 'demo-tenant-mpesa',
            'name' => 'Demo',
            'subscription_status' => 'past_due',
            'data' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payload = [
            'ResultCode' => 0,
            'TransactionID' => 'TX123',
            'MerchantRequestID' => 'demo-tenant-mpesa',
        ];

        $response = $this->post('/webhooks/mpesa', $payload);

        $response->assertOk();
        $response->assertJson(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);

        $tenant = \DB::table('tenants')->where('id', 'demo-tenant-mpesa')->first();
        $this->assertEquals('active', $tenant->subscription_status);
        $this->assertNull($tenant->grace_ends_at);
    }
}
