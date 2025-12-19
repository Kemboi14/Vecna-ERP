<?php

namespace Tests\Feature;

use Tests\TestCase;
use Modules\CRM\Services\CRMService;
use Modules\CRM\Models\Customer;
use Modules\CRM\Models\Lead;
use Modules\CRM\Models\Supplier;
use Modules\CRM\Models\PurchaseOrder;
use Carbon\Carbon;

class CRMTest extends TestCase
{
    protected CRMService $crmService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crmService = app(CRMService::class);
        
        // Create a test tenant for multi-tenant functionality
        $this->tenant = \App\Models\Tenant::factory()->create();
        tenant()->forget(); // Clear any cached tenant
        
        // Create a test user for foreign key constraints
        $this->user = \App\Models\User::factory()->create();
        $this->actingAs($this->user);
        
        // Set the tenant context
        tenancy()->initialize($this->tenant);
    }

    public function test_can_create_customer()
    {
        $customerData = [
            'company_name' => 'Test Company Ltd',
            'contact_person' => 'John Doe',
            'email' => 'john@testcompany.com',
            'phone' => '+254712345678',
            'address' => '123 Test Street',
            'city' => 'Nairobi',
            'customer_type' => 'business',
        ];

        $customer = $this->crmService->createCustomer($customerData);

        $this->assertInstanceOf(Customer::class, $customer);
        $this->assertEquals('Test Company Ltd', $customer->company_name);
        $this->assertStringStartsWith('CUST', $customer->customer_code);
    }

    public function test_can_create_lead()
    {
        $leadData = [
            'first_name' => 'Jane',
            'last_name' => 'Smith',
            'email' => 'jane.smith@example.com',
            'source' => 'website',
        ];

        $lead = $this->crmService->createLead($leadData);

        $this->assertInstanceOf(Lead::class, $lead);
        $this->assertEquals('Jane Smith', $lead->full_name);
        $this->assertStringStartsWith('LEAD', $lead->lead_number);
    }

    public function test_can_create_supplier()
    {
        $supplierData = [
            'company_name' => 'Supplier Ltd',
            'contact_person' => 'Supplier Contact',
            'email' => 'info@supplier.com',
            'supplier_type' => 'goods',
        ];

        $supplier = $this->crmService->createSupplier($supplierData);

        $this->assertInstanceOf(Supplier::class, $supplier);
        $this->assertEquals('Supplier Ltd', $supplier->company_name);
        $this->assertStringStartsWith('SUP', $supplier->supplier_code);
    }

    public function test_can_create_purchase_order()
    {
        $supplier = Supplier::create([
            'company_name' => 'Test Supplier',
            'supplier_code' => 'SUP00001',
        ]);

        $purchaseOrderData = [
            'supplier_id' => $supplier->id,
            'total_amount' => 150000,
        ];

        $purchaseOrder = $this->crmService->createPurchaseOrder($purchaseOrderData);

        $this->assertInstanceOf(PurchaseOrder::class, $purchaseOrder);
        $this->assertEquals($supplier->id, $purchaseOrder->supplier_id);
        $this->assertStringStartsWith('PO', $purchaseOrder->order_number);
    }

    public function test_customer_model_scopes()
    {
        Customer::create(['company_name' => 'Active Customer', 'status' => 'active']);
        Customer::create(['company_name' => 'Inactive Customer', 'status' => 'inactive']);

        $activeCustomers = Customer::active()->get();
        $this->assertEquals(1, $activeCustomers->count());
        $this->assertEquals('Active Customer', $activeCustomers->first()->company_name);
    }

    public function test_lead_scoring()
    {
        $lead = Lead::create([
            'first_name' => 'Qualified Lead',
            'source' => 'referral',
            'estimated_value' => 500000,
            'status' => 'qualified',
        ]);

        $score = $lead->calculateLeadScore();
        $this->assertIsInt($score);
        $this->assertGreaterThan(0, $score);
        $this->assertLessThanOrEqual(100, $score);
    }

    public function test_supplier_scoring()
    {
        $supplier = Supplier::create([
            'company_name' => 'Top Supplier',
            'status' => 'active',
            'rating' => 4.5,
        ]);

        $score = $supplier->calculateSupplierScore();
        $this->assertIsInt($score);
        $this->assertGreaterThan(0, $score);
        $this->assertLessThanOrEqual(100, $score);
    }
}