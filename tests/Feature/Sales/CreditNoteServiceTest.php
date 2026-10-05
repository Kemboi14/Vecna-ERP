<?php

namespace Tests\Feature\Sales;

use Modules\Finance\Models\VatTransaction;
use Modules\Sales\Exceptions\SalesException;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Services\CreditNoteService;
use Modules\Sales\Services\PaymentService;
use Tests\TestCase;

class CreditNoteServiceTest extends TestCase
{
    use SalesTestHelpers;

    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM', 'Sales'];

    public function test_partial_credit_with_restock_reverses_revenue_vat_and_cost(): void
    {
        $this->enterTenant();
        $customer = $this->customer();
        $tv = $this->stockProduct('TV-32', 23200, 'standard', 10, 15000);
        $invoice = $this->issuedInvoice($customer, [
            ['product_id' => $tv->id, 'quantity' => 4],                              // 92,800 gross
            ['description' => 'Installation', 'quantity' => 1, 'unit_price' => 5800],
        ]);
        $tvLine = $invoice->items->firstWhere('product_id', $tv->id);

        $note = app(CreditNoteService::class)->create($invoice, 'goods_returned',
            [['invoice_item_id' => $tvLine->id, 'quantity' => 1]], restockLocationId: $this->main()->id);

        $this->assertSame('CN-' . now()->year . '-00001', $note->number);
        $this->assertEqualsWithDelta(20000.0, (float) $note->subtotal, 0.001);
        $this->assertEqualsWithDelta(3200.0, (float) $note->vat_total, 0.001);
        $this->assertEqualsWithDelta(23200.0, (float) $note->total, 0.001);
        $this->assertEqualsWithDelta(15000.0, (float) $note->cost_total, 0.001);

        $this->assertEqualsWithDelta(98600.0 - 23200.0, $this->balance('accounts_receivable'), 0.001);
        $this->assertEqualsWithDelta(20000.0, $this->balance('sales_returns'), 0.001);
        $this->assertEqualsWithDelta(13600.0 - 3200.0, $this->balance('vat_output'), 0.001);
        $this->assertEqualsWithDelta(45000.0, $this->balance('cogs'), 0.001);
        $this->assertEqualsWithDelta(7.0, $tv->quantityAt($this->main()->id), 0.001);
        $this->assertLedgerBalanced();

        $fresh = $invoice->fresh();
        $this->assertEqualsWithDelta(75400.0, (float) $fresh->balance_due, 0.001);
        $this->assertSame(Invoice::STATUS_PARTIALLY_PAID, $fresh->status);

        $vat = VatTransaction::query()->where('document_number', $note->number)->firstOrFail();
        $this->assertEqualsWithDelta(-20000.0, (float) $vat->taxable_amount, 0.001);
        $this->assertEqualsWithDelta(-3200.0, (float) $vat->vat_amount, 0.001);

        // Over-crediting the line is rejected.
        try {
            app(CreditNoteService::class)->create($invoice, 'goods_returned', [['invoice_item_id' => $tvLine->id, 'quantity' => 4]]);
            $this->fail('Over-credit accepted');
        } catch (SalesException $e) {
            $this->assertStringContainsString('only 3 of 4 can still be credited', $e->getMessage());
        }

        // Crediting everything left closes the invoice exactly.
        app(CreditNoteService::class)->create($invoice, 'pricing_error');
        $this->assertEqualsWithDelta(0.0, (float) $invoice->fresh()->balance_due, 0.001);
        $this->assertSame(Invoice::STATUS_CREDITED, $invoice->fresh()->status);
        $this->assertEqualsWithDelta(0.0, $this->balance('accounts_receivable'), 0.001);
        $this->assertEqualsWithDelta(0.0, $this->balance('vat_output'), 0.001);

        $this->expectException(SalesException::class);
        app(CreditNoteService::class)->create($invoice, 'other');
    }

    public function test_credit_on_paid_invoice_leaves_customer_credit_and_void_restores(): void
    {
        $this->enterTenant();
        $customer = $this->customer();
        $invoice = $this->issuedInvoice($customer, [['description' => 'Consulting', 'quantity' => 2, 'unit_price' => 5800]]);
        app(PaymentService::class)->receive($customer, 11600, 'bank', today()->toDateString());

        $note = app(CreditNoteService::class)->create($invoice->fresh(), 'discount', [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => 1]]);

        $this->assertEqualsWithDelta(0.0, (float) $note->amount_applied, 0.001);
        $this->assertEqualsWithDelta(-5800.0, $customer->balance(), 0.001);
        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);

        app(CreditNoteService::class)->void($note, 'Discount not approved');
        $this->assertEqualsWithDelta(0.0, $customer->balance(), 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $invoice->items->first()->fresh()->quantity_credited, 0.001);
        $this->assertEqualsWithDelta(1600.0, $this->balance('vat_output'), 0.001);
        $this->assertLedgerBalanced();
    }
}
