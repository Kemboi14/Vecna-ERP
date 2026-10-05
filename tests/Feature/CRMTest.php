<?php

namespace Tests\Feature;

use Modules\CRM\Models\Customer;
use Modules\CRM\Models\Lead;
use Modules\CRM\Models\Supplier;
use Modules\Finance\Services\PostingService;
use Tests\TestCase;

class CRMTest extends TestCase
{
    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM'];

    public function test_customer_codes_pins_and_ledger_balance(): void
    {
        $this->enterTenant();

        $customer = Customer::create(['name' => 'Kamau Hardware', 'kra_pin' => 'p051234567x', 'email' => 'INFO@Kamau.test', 'credit_limit' => 50000]);
        $other = Customer::create(['name' => 'Other']);

        $this->assertSame('CUS-00001', $customer->code);
        $this->assertSame('CUS-00002', $other->code);
        $this->assertSame('P051234567X', $customer->kra_pin);
        $this->assertSame('info@kamau.test', $customer->email);

        $posting = app(PostingService::class);
        $posting->post(today(), 'Opening balance', [
            ['account' => 'accounts_receivable', 'debit' => 12000, 'party' => $customer],
            ['account' => 'opening_balance_equity', 'credit' => 12000],
        ]);
        $posting->post(today(), 'Payment', [
            ['account' => 'cash_on_hand', 'debit' => 2000],
            ['account' => 'accounts_receivable', 'credit' => 2000, 'party' => $customer],
        ]);

        $this->assertEqualsWithDelta(10000, $customer->balance(), 0.001);
        $this->assertEqualsWithDelta(40000, $customer->availableCredit(), 0.001);
        $this->assertEqualsWithDelta(0, $other->balance(), 0.001);
        $this->assertSame(30, $customer->termsDays());
    }

    public function test_supplier_balance_is_what_we_owe(): void
    {
        $this->enterTenant();
        $supplier = Supplier::create(['name' => 'Bidco Distributors']);

        app(PostingService::class)->post(today(), 'Bill', [
            ['account' => 'general_expense', 'debit' => 5000],
            ['account' => 'accounts_payable', 'credit' => 5000, 'party' => $supplier],
        ]);

        $this->assertSame('SUP-00001', $supplier->code);
        $this->assertEqualsWithDelta(5000, $supplier->balance(), 0.001);
    }

    public function test_lead_converts_to_a_customer_once(): void
    {
        $this->enterTenant();
        $lead = Lead::create(['name' => 'Wanjiru Mwangi', 'company_name' => 'Mwangi Traders', 'phone' => '0722000000']);

        $customer = $lead->convert();
        $again = $lead->fresh()->convert();

        $this->assertSame('LEAD-00001', $lead->number);
        $this->assertSame('Mwangi Traders', $customer->name);
        $this->assertSame('Wanjiru Mwangi', $customer->contact_person);
        $this->assertSame('won', $lead->fresh()->status);
        $this->assertTrue($customer->is($again));
        $this->assertSame(1, Customer::query()->count());
    }
}
