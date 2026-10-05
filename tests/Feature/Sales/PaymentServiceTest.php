<?php

namespace Tests\Feature\Sales;

use Modules\Sales\Exceptions\SalesException;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\Receipt;
use Modules\Sales\Services\PaymentService;
use Tests\TestCase;

class PaymentServiceTest extends TestCase
{
    use SalesTestHelpers;

    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM', 'Sales'];

    public function test_auto_allocation_pays_oldest_due_invoices_first(): void
    {
        $this->enterTenant();
        $customer = $this->customer();
        $older = $this->issuedInvoice($customer, [['description' => 'June work', 'quantity' => 1, 'unit_price' => 11600]], [
            'issue_date' => today()->subDays(40)->toDateString(), 'due_date' => today()->subDays(10)->toDateString(),
        ]);
        $newer = $this->issuedInvoice($customer, [['description' => 'July work', 'quantity' => 1, 'unit_price' => 5800]]);

        // Partial payment: all of it to the older invoice.
        $first = app(PaymentService::class)->receive($customer, 6000, 'mpesa', today()->toDateString(), 'SGH7KQ12AB');

        $this->assertSame('RCT-' . now()->year . '-00001', $first->number);
        $this->assertSame(Invoice::STATUS_OVERDUE, $older->fresh()->status);
        $this->assertEqualsWithDelta(5600.0, (float) $older->fresh()->balance_due, 0.001);
        $this->assertEqualsWithDelta(6000.0, (float) $first->amount_allocated, 0.001);
        $this->assertEqualsWithDelta(6000.0, $this->balance('mpesa'), 0.001);

        // Second payment clears the older invoice and part-pays the newer one, the rest stays as credit.
        $second = app(PaymentService::class)->receive($customer, 12000, 'bank', today()->toDateString(), 'EFT-889');

        $this->assertSame(Invoice::STATUS_PAID, $older->fresh()->status);
        $this->assertNotNull($older->fresh()->paid_at);
        $this->assertSame(Invoice::STATUS_PAID, $newer->fresh()->status);
        $this->assertEqualsWithDelta(11400.0, (float) $second->amount_allocated, 0.001);
        $this->assertEqualsWithDelta(600.0, (float) $second->amount_unallocated, 0.001);

        $this->assertEqualsWithDelta(-600.0, $this->balance('accounts_receivable'), 0.001);
        $this->assertEqualsWithDelta(-600.0, $customer->balance(), 0.001);
        $this->assertEqualsWithDelta(12000.0, $this->balance('bank'), 0.001);
        $this->assertLedgerBalanced();

        // Credit applied to a later invoice.
        $third = $this->issuedInvoice($customer, [['description' => 'August work', 'quantity' => 1, 'unit_price' => 1160]]);
        app(PaymentService::class)->allocate($second, $third, 600);
        $this->assertEqualsWithDelta(560.0, (float) $third->fresh()->balance_due, 0.001);
        $this->assertSame(Invoice::STATUS_PARTIALLY_PAID, $third->fresh()->status);
        $this->assertEqualsWithDelta(0.0, (float) $second->fresh()->amount_unallocated, 0.001);
    }

    public function test_explicit_over_allocation_is_rejected(): void
    {
        $this->enterTenant();
        $customer = $this->customer();
        $invoice = $this->issuedInvoice($customer, [['description' => 'Work', 'quantity' => 1, 'unit_price' => 1160]]);

        try {
            app(PaymentService::class)->receive($customer, 2000, 'cash', today()->toDateString(), null, [$invoice->id => 1500]);
            $this->fail('Over-allocation was accepted');
        } catch (SalesException $e) {
            $this->assertStringContainsString('only KES 1,160.00 is outstanding', $e->getMessage());
        }

        $this->assertSame(0, Receipt::query()->count());
        $this->assertEqualsWithDelta(0.0, $this->balance('cash_on_hand'), 0.001);

        $this->expectException(SalesException::class);
        app(PaymentService::class)->receive($customer, 500, 'cash', today()->toDateString(), null, [$invoice->id => 800]);
    }

    public function test_allocate_rejects_more_than_unallocated_or_invoice_balance(): void
    {
        $this->enterTenant();
        $customer = $this->customer();
        $receipt = app(PaymentService::class)->receive($customer, 1000, 'cash', today()->toDateString());
        $invoice = $this->issuedInvoice($customer, [['description' => 'Work', 'quantity' => 1, 'unit_price' => 500]]);

        $this->expectException(SalesException::class);
        app(PaymentService::class)->allocate($receipt, $invoice, 600);
    }

    public function test_void_receipt_reverses_and_releases_allocations(): void
    {
        $this->enterTenant();
        $customer = $this->customer();
        $invoice = $this->issuedInvoice($customer, [['description' => 'Work', 'quantity' => 1, 'unit_price' => 2320]]);
        $receipt = app(PaymentService::class)->receive($customer, 2320, 'mpesa', today()->toDateString(), 'QWE123RTY');
        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);

        app(PaymentService::class)->void($receipt, 'M-Pesa reversal by Safaricom');

        $this->assertSame(Receipt::STATUS_VOID, $receipt->fresh()->status);
        $this->assertSame(Invoice::STATUS_ISSUED, $invoice->fresh()->status);
        $this->assertEqualsWithDelta(2320.0, (float) $invoice->fresh()->balance_due, 0.001);
        $this->assertEqualsWithDelta(0.0, $this->balance('mpesa'), 0.001);
        $this->assertEqualsWithDelta(2320.0, $customer->balance(), 0.001);
        $this->assertLedgerBalanced();
    }

    public function test_duplicate_mpesa_code_is_rejected(): void
    {
        $this->enterTenant();
        $customer = $this->customer();
        app(PaymentService::class)->receive($customer, 100, 'mpesa', today()->toDateString(), 'SAME123');

        $this->expectException(SalesException::class);
        app(PaymentService::class)->receive($customer, 100, 'mpesa', today()->toDateString(), 'SAME123');
    }
}
