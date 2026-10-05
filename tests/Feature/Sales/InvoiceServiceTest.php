<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use Modules\Core\Services\DocumentNumber;
use Modules\Finance\Models\VatTransaction;
use Modules\Inventory\Exceptions\InsufficientStockException;
use Modules\Sales\Exceptions\SalesException;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Services\InvoiceService;
use Tests\TestCase;

class InvoiceServiceTest extends TestCase
{
    use SalesTestHelpers;

    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM', 'Sales'];

    public function test_issuing_an_invoice_posts_revenue_vat_cogs_stock_and_vat_register(): void
    {
        $this->enterTenant();
        $customer = $this->customer();
        $tv = $this->stockProduct('TV-32', 23200, 'standard', 10, 15000);   // 16% VAT, inclusive price
        $flour = $this->stockProduct('MF-2KG', 230, 'zero_rated', 100, 150);
        $service = $this->serviceProduct();

        $invoice = $this->issuedInvoice($customer, [
            ['product_id' => $tv->id, 'quantity' => 2],                          // 46,400 gross: 40,000 net + 6,400 VAT
            ['product_id' => $flour->id, 'quantity' => 10],                      // 2,300 zero-rated
            ['product_id' => $service->id, 'quantity' => 1],                     // 5,800 gross: 5,000 + 800
            ['description' => 'Delivery to Thika', 'quantity' => 1, 'unit_price' => 1160], // free text: 1,000 + 160
        ]);

        $this->assertSame(Invoice::STATUS_ISSUED, $invoice->status);
        $this->assertSame('INV-' . now()->year . '-00001', $invoice->number);
        $this->assertSame('P051234567X', $invoice->customer_kra_pin);
        $this->assertEqualsWithDelta(48300.0, (float) $invoice->subtotal, 0.001);
        $this->assertEqualsWithDelta(7360.0, (float) $invoice->vat_total, 0.001);
        $this->assertEqualsWithDelta(55660.0, (float) $invoice->total, 0.001);
        $this->assertEqualsWithDelta(55660.0, (float) $invoice->balance_due, 0.001);
        $this->assertEqualsWithDelta(31500.0, (float) $invoice->cost_total, 0.001);
        $this->assertEquals(today()->addDays(30)->toDateString(), $invoice->due_date->toDateString());

        $tvLine = $invoice->items->firstWhere('product_id', $tv->id);
        $this->assertEqualsWithDelta(15000.0, (float) $tvLine->unit_cost, 0.0001);
        $this->assertEqualsWithDelta(30000.0, (float) $tvLine->cost_total, 0.001);

        $this->assertEqualsWithDelta(55660.0, $this->balance('accounts_receivable'), 0.001);
        $this->assertEqualsWithDelta(42300.0, $this->balance('sales_revenue'), 0.001);
        $this->assertEqualsWithDelta(6000.0, $this->balance('service_revenue'), 0.001);
        $this->assertEqualsWithDelta(7360.0, $this->balance('vat_output'), 0.001);
        $this->assertEqualsWithDelta(31500.0, $this->balance('cogs'), 0.001);
        $this->assertEqualsWithDelta(-31500.0, $this->balance('inventory'), 0.001); // opening stock was not posted in this test
        $this->assertEqualsWithDelta(55660.0, $customer->balance(), 0.001);
        $this->assertLedgerBalanced();

        $this->assertEqualsWithDelta(8.0, $tv->quantityAt($this->main()->id), 0.001);
        $this->assertEqualsWithDelta(90.0, $flour->quantityAt($this->main()->id), 0.001);

        $vat = VatTransaction::query()->where('document_number', $invoice->number)->get()->keyBy('tax_category');
        $this->assertCount(2, $vat);
        $this->assertEqualsWithDelta(46000.0, (float) $vat['standard']->taxable_amount, 0.001);
        $this->assertEqualsWithDelta(7360.0, (float) $vat['standard']->vat_amount, 0.001);
        $this->assertEqualsWithDelta(2300.0, (float) $vat['zero_rated']->taxable_amount, 0.001);
        $this->assertSame('P051234567X', $vat['standard']->counterparty_pin);
    }

    public function test_exclusive_prices_add_vat_on_top(): void
    {
        $this->enterTenant();
        $invoice = app(InvoiceService::class)->saveDraft(
            ['customer_id' => $this->customer()->id, 'prices_include_vat' => false],
            [['description' => 'Consulting', 'quantity' => 2, 'unit_price' => 1000, 'discount_percent' => 10]],
        );

        $this->assertEqualsWithDelta(1800.0, (float) $invoice->subtotal, 0.001);
        $this->assertEqualsWithDelta(288.0, (float) $invoice->vat_total, 0.001);
        $this->assertEqualsWithDelta(2088.0, (float) $invoice->total, 0.001);
        $this->assertEqualsWithDelta(200.0, (float) $invoice->discount_total, 0.001);
        $this->assertNull($invoice->number);
    }

    public function test_issued_invoice_cannot_be_edited_or_issued_twice(): void
    {
        $this->enterTenant();
        $invoice = $this->issuedInvoice($this->customer(), [['description' => 'Service', 'quantity' => 1, 'unit_price' => 1160]]);

        try {
            app(InvoiceService::class)->saveDraft(['customer_id' => $invoice->customer_id], [['description' => 'X', 'quantity' => 1, 'unit_price' => 1]], $invoice);
            $this->fail('Issued invoice was edited');
        } catch (SalesException $e) {
            $this->assertStringContainsString('can no longer be edited', $e->getMessage());
        }

        $this->expectException(SalesException::class);
        app(InvoiceService::class)->issue($invoice);
    }

    public function test_void_reverses_ledger_vat_and_stock(): void
    {
        $this->enterTenant();
        $customer = $this->customer();
        $tv = $this->stockProduct('TV-32', 23200, 'standard', 10, 15000);
        $invoice = $this->issuedInvoice($customer, [
            ['product_id' => $tv->id, 'quantity' => 3],
            ['description' => 'Wall mounting', 'quantity' => 1, 'unit_price' => 2320],
        ]);

        $voided = app(InvoiceService::class)->void($invoice, 'Raised for the wrong customer');

        $this->assertSame(Invoice::STATUS_VOID, $voided->status);
        $this->assertTrialBalanceZero(['accounts_receivable', 'sales_revenue', 'service_revenue', 'vat_output', 'cogs', 'inventory']);
        $this->assertEqualsWithDelta(0.0, $customer->balance(), 0.001);
        $this->assertEqualsWithDelta(10.0, $tv->quantityAt($this->main()->id), 0.001);
        $this->assertEqualsWithDelta(0.0, (float) VatTransaction::query()->sum('vat_amount'), 0.001);
        $this->assertEqualsWithDelta(0.0, (float) VatTransaction::query()->sum('taxable_amount'), 0.001);
        $this->assertLedgerBalanced();

        $this->expectException(SalesException::class);
        app(InvoiceService::class)->void($voided, 'again');
    }

    public function test_invoice_with_payment_cannot_be_voided(): void
    {
        $this->enterTenant();
        $customer = $this->customer();
        $invoice = $this->issuedInvoice($customer, [['description' => 'Service', 'quantity' => 1, 'unit_price' => 1160]]);
        app(\Modules\Sales\Services\PaymentService::class)->receive($customer, 500, 'cash', today()->toDateString());

        $this->expectException(SalesException::class);
        $this->expectExceptionMessage('payments allocated');
        app(InvoiceService::class)->void($invoice->fresh(), 'Mistake');
    }

    public function test_credit_limit_blocks_users_without_approval_rights(): void
    {
        $this->enterTenant();
        $customer = $this->customer(['credit_limit' => 10000]);
        $first = $this->issuedInvoice($customer, [['description' => 'Supplies', 'quantity' => 1, 'unit_price' => 8000]]);
        $this->assertSame(Invoice::STATUS_ISSUED, $first->status);

        $officer = User::create(['name' => 'Sales Officer', 'email' => 'so@example.test', 'password' => 'secret-password']);
        $officer->assignRole('Sales Officer');
        $this->actingAs($officer);

        $draft = app(InvoiceService::class)->saveDraft(['customer_id' => $customer->id], [['description' => 'More', 'quantity' => 1, 'unit_price' => 3000]]);

        try {
            app(InvoiceService::class)->issue($draft);
            $this->fail('Credit limit was not enforced');
        } catch (SalesException $e) {
            $this->assertStringContainsString('credit limit of KES 10,000.00', $e->getMessage());
        }

        $this->assertSame(Invoice::STATUS_DRAFT, $draft->fresh()->status);
        $this->assertNull($draft->fresh()->number);

        // An approver (owner) can issue it; the override is audit-logged.
        $this->actingAs(User::query()->where('email', 'like', 'owner@%')->firstOrFail());
        $issued = app(InvoiceService::class)->issue($draft);
        $this->assertSame(Invoice::STATUS_ISSUED, $issued->status);
        $this->assertTrue(\Modules\Finance\Models\AuditLog::query()->where('event', 'credit_limit_override')->exists());
    }

    public function test_invoice_numbers_are_gapless_when_an_issue_fails(): void
    {
        $this->enterTenant();
        $customer = $this->customer();
        $scarce = $this->stockProduct('SCARCE', 1160, 'standard', 1, 500);
        $service = app(InvoiceService::class);

        $failing = $service->saveDraft(['customer_id' => $customer->id], [['product_id' => $scarce->id, 'quantity' => 5]]);

        try {
            $service->issue($failing);
            $this->fail('Insufficient stock was not detected');
        } catch (InsufficientStockException) {
            // expected
        }

        $this->assertNull($failing->fresh()->number);

        $a = $this->issuedInvoice($customer, [['description' => 'A', 'quantity' => 1, 'unit_price' => 100]]);
        $draftB = $service->saveDraft(['customer_id' => $customer->id], [['description' => 'B', 'quantity' => 1, 'unit_price' => 100]]);
        $c = $this->issuedInvoice($customer, [['description' => 'C', 'quantity' => 1, 'unit_price' => 100]]);
        $b = $service->issue($draftB);

        $year = now()->year;
        $this->assertSame("INV-{$year}-00001", $a->number);
        $this->assertSame("INV-{$year}-00002", $c->number);
        $this->assertSame("INV-{$year}-00003", $b->number);
        $this->assertSame(0.0, $this->balance('cogs'));
    }

    public function test_overdue_status_is_derived(): void
    {
        $this->enterTenant();
        $invoice = $this->issuedInvoice($this->customer(), [['description' => 'Old work', 'quantity' => 1, 'unit_price' => 1160]], [
            'issue_date' => today()->subDays(45)->toDateString(),
            'due_date' => today()->subDays(15)->toDateString(),
        ]);

        $this->assertSame(Invoice::STATUS_OVERDUE, $invoice->status);
        $this->assertSame(1, Invoice::query()->overdue()->count());
        $this->assertSame(15, $invoice->daysOverdue());
    }
}
