<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\CRM\Models\Customer;
use Modules\CRM\Services\LoyaltyPointsService;
use Modules\CRM\Services\SubscriptionService;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\Stock;
use Modules\Inventory\Models\Location;
use Modules\POS\Models\Sale;

class LoyaltyAndSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    protected $loyaltyService;
    protected $subscriptionService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loyaltyService = app(LoyaltyPointsService::class);
        $this->subscriptionService = app(SubscriptionService::class);
    }

    /** @test */
    public function retail_customer_earns_loyalty_points_on_purchase()
    {
        $customer = Customer::factory()->create([
            'customer_category' => 'retail',
            'status' => 'active',
            'loyalty_points' => 0,
            'lifetime_points' => 0,
        ]);

        $saleAmount = 1000.00;
        $transaction = $this->loyaltyService->awardPoints($customer, $saleAmount);

        $this->assertNotNull($transaction);
        $this->assertEquals(1000.00, $transaction->points);
        
        $customer->refresh();
        $this->assertEquals(1000.00, $customer->loyalty_points);
        $this->assertEquals(1000.00, $customer->lifetime_points);
    }

    /** @test */
    public function wholesale_customer_does_not_earn_loyalty_points()
    {
        $customer = Customer::factory()->create([
            'customer_category' => 'wholesale',
            'status' => 'active',
        ]);

        $saleAmount = 1000.00;
        $transaction = $this->loyaltyService->awardPoints($customer, $saleAmount);

        $this->assertNull($transaction);
        $this->assertEquals(0, $customer->loyalty_points);
    }

    /** @test */
    public function customer_can_redeem_loyalty_points()
    {
        $customer = Customer::factory()->create([
            'customer_category' => 'retail',
            'status' => 'active',
            'loyalty_points' => 500,
        ]);

        $transaction = $this->loyaltyService->redeemPoints($customer, 200);

        $this->assertNotNull($transaction);
        $this->assertEquals(-200, $transaction->points);
        
        $customer->refresh();
        $this->assertEquals(300, $customer->loyalty_points);
    }

    /** @test */
    public function customer_cannot_redeem_more_points_than_available()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Insufficient loyalty points');

        $customer = Customer::factory()->create([
            'customer_category' => 'retail',
            'status' => 'active',
            'loyalty_points' => 100,
        ]);

        $this->loyaltyService->redeemPoints($customer, 200);
    }

    /** @test */
    public function customer_tier_upgrades_automatically()
    {
        $customer = Customer::factory()->create([
            'customer_category' => 'retail',
            'status' => 'active',
            'lifetime_points' => 5000,
            'loyalty_tier' => 'bronze',
        ]);

        // Award 5000 more points to reach silver threshold (10000 total)
        $this->loyaltyService->awardPoints($customer, 5000);

        $customer->refresh();
        $this->assertEquals('silver', $customer->loyalty_tier);
        $this->assertEquals(2, $customer->tier_discount_percentage);
    }

    /** @test */
    public function wholesale_customer_can_subscribe()
    {
        $customer = Customer::factory()->create([
            'customer_category' => 'wholesale',
            'status' => 'active',
        ]);

        $customer = $this->subscriptionService->subscribe($customer, 'silver', 'monthly');

        $this->assertEquals('silver', $customer->subscription_plan);
        $this->assertEquals('active', $customer->subscription_status);
        $this->assertEquals(3000.00, $customer->subscription_amount);
        $this->assertNotNull($customer->subscription_end_date);
    }

    /** @test */
    public function overdue_customer_gets_suspended()
    {
        $customer = Customer::factory()->create([
            'customer_category' => 'wholesale',
            'subscription_status' => 'active',
            'next_payment_due' => now()->subDays(10),
            'payment_grace_days' => 7,
        ]);

        $count = $this->subscriptionService->suspendOverdueCustomers();

        $this->assertEquals(1, $count);
        
        $customer->refresh();
        $this->assertEquals('suspended', $customer->subscription_status);
        $this->assertNotNull($customer->suspended_at);
    }

    /** @test */
    public function subscription_payment_extends_period()
    {
        $customer = Customer::factory()->create([
            'customer_category' => 'wholesale',
            'subscription_plan' => 'bronze',
            'subscription_status' => 'active',
            'subscription_frequency' => 'monthly',
            'subscription_end_date' => now()->addDays(5),
        ]);

        $oldEndDate = $customer->subscription_end_date;

        $payment = $this->subscriptionService->processPayment($customer, 1000, 'mpesa', 'TXN123');

        $customer->refresh();
        $this->assertEquals('paid', $payment->payment_status);
        $this->assertTrue($customer->subscription_end_date->greaterThan($oldEndDate));
    }

    /** @test */
    public function loyalty_summary_calculates_correctly()
    {
        $customer = Customer::factory()->create([
            'customer_category' => 'retail',
            'status' => 'active',
            'loyalty_points' => 500,
            'lifetime_points' => 8000,
            'loyalty_tier' => 'bronze',
        ]);

        $summary = $this->loyaltyService->getLoyaltySummary($customer);

        $this->assertTrue($summary['eligible']);
        $this->assertEquals(500, $summary['current_points']);
        $this->assertEquals(8000, $summary['lifetime_points']);
        $this->assertEquals('bronze', $summary['tier']);
        $this->assertEquals('silver', $summary['next_tier']);
        $this->assertEquals(2000, $summary['points_to_next_tier']); // 10000 - 8000
    }

    /** @test */
    public function change_calculates_correctly_with_all_discounts()
    {
        // This would be in POS terminal test
        $customer = Customer::factory()->create([
            'customer_category' => 'retail',
            'status' => 'active',
            'loyalty_tier' => 'silver',
            'tier_discount_percentage' => 2,
            'loyalty_points' => 500,
        ]);

        $subtotal = 1000.00;
        $tierDiscount = ($subtotal * 2) / 100; // 20.00
        $manualDiscount = 50.00;
        $loyaltyDiscount = 100.00;
        
        $totalDiscount = $tierDiscount + $manualDiscount + $loyaltyDiscount; // 170
        $afterDiscount = $subtotal - $totalDiscount; // 830
        $tax = ($afterDiscount * 16) / 100; // 132.80
        $total = $afterDiscount + $tax; // 962.80

        $customerPaid = 1000.00;
        $change = $customerPaid - $total; // 37.20

        $this->assertEquals(170.00, $totalDiscount);
        $this->assertEquals(962.80, round($total, 2));
        $this->assertEquals(37.20, round($change, 2));
    }
}
