<?php

namespace Tests\Feature\Purchasing;

use Modules\CRM\Models\Supplier;
use Modules\Finance\Models\Account;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\JournalEntryLine;
use Modules\Finance\Models\VatTransaction;
use Modules\Finance\Services\Ledger;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Services\InventoryService;
use Modules\Purchasing\Exceptions\PurchasingException;
use Modules\Purchasing\Models\Bill;
use Modules\Purchasing\Models\BillPayment;
use Modules\Purchasing\Models\GoodsReceived;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Services\BillService;
use Modules\Purchasing\Services\GoodsReceiptService;
use Modules\Purchasing\Services\PurchaseOrderService;
use Modules\Purchasing\Services\PurchasingPdf;
use Modules\Purchasing\Services\SupplierAgingService;
use Modules\Purchasing\Services\SupplierPaymentService;
use Tests\TestCase;

class ProcureToPayTest extends TestCase
{
    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM', 'Purchasing'];

    protected Location $main;

    protected Supplier $supplier;

    protected Product $sugar;

    protected function setUpWorkspace(): void
    {
        $this->enterTenant();
        $this->main = Location::query()->where('code', 'MAIN')->firstOrFail();
        $this->supplier = Supplier::create(['name' => 'Mumias Distributors Ltd', 'kra_pin' => 'p051234567x', 'payment_terms_days' => 30, 'is_active' => true]);
        $this->sugar = Product::create(['name' => 'Sugar 1kg', 'sku' => 'sug-1kg', 'selling_price' => 200, 'tax_category' => 'standard']);
    }

    protected function balance(string $key): float
    {
        app(Ledger::class)->flush();

        return app(Ledger::class)->account($key)->balance();
    }

    protected function assertTrialBalanceBalances(): void
    {
        $debit = (float) JournalEntryLine::query()->sum('debit');
        $credit = (float) JournalEntryLine::query()->sum('credit');
        $this->assertEqualsWithDelta($debit, $credit, 0.001, 'Trial balance does not balance');

        foreach (JournalEntry::with('lines')->get() as $entry) {
            $this->assertEqualsWithDelta((float) $entry->lines->sum('debit'), (float) $entry->lines->sum('credit'), 0.001, "Entry {$entry->number} unbalanced");
        }
    }

    protected function approvedOrder(float $qty = 100, float $cost = 100): PurchaseOrder
    {
        $orders = app(PurchaseOrderService::class);
        $po = $orders->save(
            ['supplier_id' => $this->supplier->id, 'location_id' => $this->main->id, 'order_date' => today()->toDateString()],
            [['product_id' => $this->sugar->id, 'quantity' => $qty, 'unit_cost' => $cost]],
        );

        return $orders->approve($po);
    }

    protected function receive(PurchaseOrder $po, float $qty): GoodsReceived
    {
        $service = app(GoodsReceiptService::class);
        $prefill = $service->fromPurchaseOrder($po);
        $prefill['lines'][0]['quantity'] = $qty;

        return $service->receive($service->save($prefill['data'], $prefill['lines']));
    }

    public function test_full_cycle_po_partial_grn_bill_with_price_variance_and_payments(): void
    {
        $this->setUpWorkspace();
        $po = $this->approvedOrder(100, 100);

        $this->assertSame(PurchaseOrder::STATUS_APPROVED, $po->status);
        $this->assertEqualsWithDelta(11600.0, (float) $po->total, 0.001);

        $grn = $this->receive($po, 60);
        $po->refresh();

        $this->assertSame(PurchaseOrder::STATUS_PARTIALLY_RECEIVED, $po->status);
        $this->assertEqualsWithDelta(60.0, $this->sugar->quantityAt($this->main->id), 0.001);
        $this->assertEqualsWithDelta(6000.0, $this->balance('inventory'), 0.001);
        $this->assertEqualsWithDelta(6000.0, $this->balance('grni'), 0.001);
        $this->assertTrialBalanceBalances();

        // Bill 40 of the 60 received at 105 (supplier charged more than ordered).
        $bills = app(BillService::class);
        $prefill = $bills->fromGoodsReceived($grn);
        $prefill['data']['supplier_invoice_number'] = 'INV-7781';
        $prefill['lines'][0]['quantity'] = 40;
        $prefill['lines'][0]['unit_cost'] = 105;
        $bill = $bills->post($bills->save($prefill['data'], $prefill['lines']));

        $this->assertSame(Bill::STATUS_POSTED, $bill->status);
        $this->assertEqualsWithDelta(4200.0, (float) $bill->subtotal, 0.001);
        $this->assertEqualsWithDelta(672.0, (float) $bill->vat_total, 0.001);
        $this->assertEqualsWithDelta(4872.0, (float) $bill->balance_due, 0.001);
        $this->assertEqualsWithDelta(2000.0, $this->balance('grni'), 0.001, 'GRNI cleared for the 40 billed');
        $this->assertEqualsWithDelta(200.0, $this->balance('purchase_price_variance'), 0.001);
        $this->assertEqualsWithDelta(672.0, $this->balance('vat_input'), 0.001);
        $this->assertEqualsWithDelta(4872.0, $this->balance('accounts_payable'), 0.001);
        $this->assertEqualsWithDelta(4872.0, $this->supplier->balance(), 0.001);
        $this->assertSame(GoodsReceived::BILLING_PARTIAL, $grn->fresh()->billing_status);
        $this->assertSame(PurchaseOrder::BILLING_PARTIAL, $po->fresh()->billing_status);
        $this->assertTrialBalanceBalances();

        // Bill the remaining 20 at the ordered price: GRNI back to zero.
        $prefill = $bills->fromGoodsReceived($grn->fresh());
        $prefill['data']['supplier_invoice_number'] = 'INV-7790';
        $this->assertEqualsWithDelta(20.0, $prefill['lines'][0]['quantity'], 0.001);
        $second = $bills->post($bills->save($prefill['data'], $prefill['lines']));
        $this->assertEqualsWithDelta(0.0, $this->balance('grni'), 0.001);
        $this->assertSame(GoodsReceived::BILLING_BILLED, $grn->fresh()->billing_status);

        // VAT register: input rows with the supplier invoice number and PIN.
        $row = VatTransaction::query()->input()->where('document_number', 'INV-7781')->firstOrFail();
        $this->assertSame('P051234567X', $row->counterparty_pin);
        $this->assertEqualsWithDelta(4200.0, (float) $row->taxable_amount, 0.001);
        $this->assertEqualsWithDelta(672.0, (float) $row->vat_amount, 0.001);
        $this->assertSame(2, VatTransaction::query()->input()->count());

        // Partial payment, allocated explicitly, then the rest oldest-first.
        $payments = app(SupplierPaymentService::class);
        $payment = $payments->pay($this->supplier, 2000, 'mpesa', today()->toDateString(), [$bill->id => 2000], reference: 'QK12AB34');

        $this->assertSame(Bill::STATUS_PARTIALLY_PAID, $bill->fresh()->status);
        $this->assertEqualsWithDelta(2872.0, (float) $bill->fresh()->balance_due, 0.001);
        $this->assertEqualsWithDelta(-2000.0, $this->balance('mpesa'), 0.001);

        $total = 2872.0 + (float) $second->balance_due;
        $payments->pay($this->supplier, $total, 'bank', today()->toDateString());

        $this->assertSame(Bill::STATUS_PAID, $bill->fresh()->status);
        $this->assertSame(Bill::STATUS_PAID, $second->fresh()->status);
        $this->assertEqualsWithDelta(0.0, $this->supplier->balance(), 0.001);
        $this->assertEqualsWithDelta(0.0, $this->balance('accounts_payable'), 0.001);
        $this->assertTrialBalanceBalances();

        // Remittance and PO PDFs render.
        $this->assertStringStartsWith('%PDF', app(PurchasingPdf::class)->remittance($payment)->output());
        $this->assertStringStartsWith('%PDF', app(PurchasingPdf::class)->purchaseOrder($po->fresh())->output());

        // Close the short-delivered order.
        $closed = app(PurchaseOrderService::class)->close($po->fresh(), 'Supplier out of stock');
        $this->assertSame(PurchaseOrder::STATUS_CLOSED, $closed->status);

        $statement = app(SupplierAgingService::class)->statement($this->supplier, today()->subMonth(), today());
        $this->assertCount(4, $statement['lines']);
        $this->assertEqualsWithDelta(0.0, $statement['closing_balance'], 0.001);
    }

    public function test_direct_bill_with_stock_expense_and_exempt_lines_and_withholding_tax(): void
    {
        $this->setUpWorkspace();
        $rent = Account::query()->where('system_key', 'rent_expense')->firstOrFail();
        $insurance = Account::query()->where('system_key', 'insurance_expense')->firstOrFail();
        $bills = app(BillService::class);

        $bill = $bills->save([
            'supplier_id' => $this->supplier->id,
            'location_id' => $this->main->id,
            'supplier_invoice_number' => 'A-100',
            'supplier_invoice_date' => today()->toDateString(),
            'withholding_tax_amount' => 500,
        ], [
            ['line_type' => 'product', 'product_id' => $this->sugar->id, 'quantity' => 10, 'unit_cost' => 90],
            ['line_type' => 'expense', 'account_id' => $rent->id, 'description' => 'Store rent October', 'quantity' => 1, 'unit_cost' => 10000, 'tax_category' => 'standard'],
            ['line_type' => 'expense', 'account_id' => $insurance->id, 'description' => 'Stock insurance', 'quantity' => 1, 'unit_cost' => 3000, 'tax_category' => 'exempt'],
        ]);

        $this->assertEqualsWithDelta(13900.0, (float) $bill->subtotal, 0.001);
        $this->assertEqualsWithDelta(1744.0, (float) $bill->vat_total, 0.001);
        $this->assertEqualsWithDelta(15644.0, (float) $bill->total, 0.001);
        $this->assertSame(today()->addDays(30)->toDateString(), $bill->due_date->toDateString());

        $bill = $bills->post($bill);

        $this->assertEqualsWithDelta(15144.0, (float) $bill->balance_due, 0.001);
        $this->assertEqualsWithDelta(10.0, $this->sugar->quantityAt($this->main->id), 0.001);
        $this->assertEqualsWithDelta(900.0, $this->balance('inventory'), 0.001);
        $this->assertEqualsWithDelta(900.0, app(InventoryService::class)->valuation(), 0.001);
        $this->assertEqualsWithDelta(10000.0, $rent->balance(), 0.001);
        $this->assertEqualsWithDelta(3000.0, $insurance->balance(), 0.001);
        $this->assertEqualsWithDelta(1744.0, $this->balance('vat_input'), 0.001);
        $this->assertEqualsWithDelta(500.0, $this->balance('wht_payable'), 0.001);
        $this->assertEqualsWithDelta(15144.0, $this->balance('accounts_payable'), 0.001);
        $this->assertTrialBalanceBalances();

        $rows = VatTransaction::query()->input()->where('source_id', $bill->id)->get()->keyBy('tax_category');
        $this->assertEqualsWithDelta(10900.0, (float) $rows['standard']->taxable_amount, 0.001);
        $this->assertEqualsWithDelta(1744.0, (float) $rows['standard']->vat_amount, 0.001);
        $this->assertEqualsWithDelta(3000.0, (float) $rows['exempt']->taxable_amount, 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $rows['exempt']->vat_amount, 0.001);

        // Void reverses ledger, VAT and the stock received on the bill.
        $bills->void($bill, 'Entered against the wrong supplier');
        $this->assertSame(Bill::STATUS_VOID, $bill->fresh()->status);
        $this->assertEqualsWithDelta(0.0, $this->sugar->quantityAt($this->main->id), 0.001);
        foreach (['inventory', 'vat_input', 'wht_payable', 'accounts_payable'] as $key) {
            $this->assertEqualsWithDelta(0.0, $this->balance($key), 0.001, $key);
        }
        $this->assertEqualsWithDelta(0.0, (float) VatTransaction::query()->input()->sum('vat_amount'), 0.001);
        $this->assertTrialBalanceBalances();

        // After voiding, the same supplier invoice number may be entered again.
        $again = $bills->save(['supplier_id' => $this->supplier->id, 'supplier_invoice_number' => 'A-100', 'supplier_invoice_date' => today()->toDateString()],
            [['line_type' => 'expense', 'account_id' => $rent->id, 'quantity' => 1, 'unit_cost' => 100]]);
        $this->assertSame(Bill::STATUS_DRAFT, $again->status);
    }

    public function test_duplicate_supplier_invoice_is_rejected(): void
    {
        $this->setUpWorkspace();
        $rent = Account::query()->where('system_key', 'rent_expense')->firstOrFail();
        $bills = app(BillService::class);
        $line = [['line_type' => 'expense', 'account_id' => $rent->id, 'quantity' => 1, 'unit_cost' => 1000]];

        $bills->post($bills->save(['supplier_id' => $this->supplier->id, 'supplier_invoice_number' => 'INV 55', 'supplier_invoice_date' => today()->toDateString()], $line));

        $this->expectException(PurchasingException::class);
        $this->expectExceptionMessage('already recorded');
        $bills->save(['supplier_id' => $this->supplier->id, 'supplier_invoice_number' => 'inv55', 'supplier_invoice_date' => today()->toDateString()], $line);
    }

    public function test_over_receipt_is_rejected_unless_within_tolerance(): void
    {
        $this->setUpWorkspace();
        $po = $this->approvedOrder(10, 50);

        try {
            $this->receive($po, 11);
            $this->fail('Over-receipt was accepted');
        } catch (PurchasingException $e) {
            $this->assertStringContainsString('more than the 10 still outstanding', $e->getMessage());
        }

        $this->assertEqualsWithDelta(0.0, $this->sugar->quantityAt($this->main->id), 0.001);
        $this->assertEqualsWithDelta(0.0, $this->balance('inventory'), 0.001);

        app(\Modules\Core\Services\Settings::class)->set('purchasing.receipt_tolerance_percent', 10);
        $this->receive($po->fresh(), 11);
        $this->assertSame(PurchaseOrder::STATUS_RECEIVED, $po->fresh()->status);
    }

    public function test_over_billing_a_receipt_is_rejected(): void
    {
        $this->setUpWorkspace();
        $grn = $this->receive($this->approvedOrder(10, 50), 5);
        $bills = app(BillService::class);
        $prefill = $bills->fromGoodsReceived($grn);
        $prefill['data']['supplier_invoice_number'] = 'X-1';
        $prefill['lines'][0]['quantity'] = 6;
        $bill = $bills->save($prefill['data'], $prefill['lines']);

        try {
            $bills->post($bill);
            $this->fail('Over-billing was accepted');
        } catch (PurchasingException $e) {
            $this->assertStringContainsString('received and not yet billed', $e->getMessage());
        }

        $this->assertSame(Bill::STATUS_DRAFT, $bill->fresh()->status);
        $this->assertEqualsWithDelta(250.0, $this->balance('grni'), 0.001);
        $this->assertEqualsWithDelta(0.0, $this->balance('accounts_payable'), 0.001);
    }

    public function test_void_grn_bill_and_payment_reverse_everything(): void
    {
        $this->setUpWorkspace();
        $po = $this->approvedOrder(10, 50);
        $grn = $this->receive($po, 10);
        $bills = app(BillService::class);
        $prefill = $bills->fromGoodsReceived($grn);
        $prefill['data']['supplier_invoice_number'] = 'V-1';
        $bill = $bills->post($bills->save($prefill['data'], $prefill['lines']));

        // GRN cannot be voided while billed.
        try {
            app(GoodsReceiptService::class)->void($grn, 'Wrong delivery');
            $this->fail('Billed GRN was voided');
        } catch (PurchasingException $e) {
            $this->assertStringContainsString('Void the supplier bill first', $e->getMessage());
        }

        $payments = app(SupplierPaymentService::class);
        $payment = $payments->pay($this->supplier, 300, 'cash', today()->toDateString());

        // Bill cannot be voided while paid.
        try {
            $bills->void($bill, 'Duplicate');
            $this->fail('Paid bill was voided');
        } catch (PurchasingException $e) {
            $this->assertStringContainsString('Void the supplier payments first', $e->getMessage());
        }

        $payments->void($payment, 'Cheque bounced');
        $this->assertSame(BillPayment::STATUS_VOID, $payment->fresh()->status);
        $this->assertSame(Bill::STATUS_POSTED, $bill->fresh()->status);
        $this->assertEqualsWithDelta(580.0, (float) $bill->fresh()->balance_due, 0.001);
        $this->assertEqualsWithDelta(0.0, $this->balance('cash_on_hand'), 0.001);

        $bills->void($bill->fresh(), 'Duplicate');
        $this->assertEqualsWithDelta(500.0, $this->balance('grni'), 0.001);
        $this->assertSame(GoodsReceived::BILLING_NOT_BILLED, $grn->fresh()->billing_status);
        $this->assertSame(PurchaseOrder::BILLING_NOT_BILLED, $po->fresh()->billing_status);

        app(GoodsReceiptService::class)->void($grn->fresh(), 'Returned to supplier');
        $this->assertSame(GoodsReceived::STATUS_VOID, $grn->fresh()->status);
        $this->assertEqualsWithDelta(0.0, $this->sugar->quantityAt($this->main->id), 0.001);
        $this->assertSame(PurchaseOrder::STATUS_APPROVED, $po->fresh()->status);
        foreach (['inventory', 'grni', 'accounts_payable', 'vat_input', 'cash_on_hand'] as $key) {
            $this->assertEqualsWithDelta(0.0, $this->balance($key), 0.001, $key);
        }
        $this->assertTrialBalanceBalances();
    }

    public function test_over_allocation_and_unknown_bill_are_rejected_and_advance_is_kept(): void
    {
        $this->setUpWorkspace();
        $rent = Account::query()->where('system_key', 'rent_expense')->firstOrFail();
        $bills = app(BillService::class);
        $bill = $bills->post($bills->save(['supplier_id' => $this->supplier->id, 'supplier_invoice_number' => 'R-1', 'supplier_invoice_date' => today()->subDays(45)->toDateString()],
            [['line_type' => 'expense', 'account_id' => $rent->id, 'quantity' => 1, 'unit_cost' => 1000, 'tax_category' => 'exempt']]));
        $payments = app(SupplierPaymentService::class);

        try {
            $payments->pay($this->supplier, 1500, 'cash', today()->toDateString(), [$bill->id => 1200]);
            $this->fail('Over-allocation accepted');
        } catch (PurchasingException $e) {
            $this->assertStringContainsString('only KES 1,000.00 is outstanding', $e->getMessage());
        }

        try {
            $payments->pay($this->supplier, 500, 'cash', today()->toDateString(), [$bill->id => 800]);
            $this->fail('Allocations above payment accepted');
        } catch (PurchasingException $e) {
            $this->assertStringContainsString('payment is only', $e->getMessage());
        }

        $aging = app(SupplierAgingService::class)->aging();
        $this->assertEqualsWithDelta(1000.0, $aging['rows'][0]['days_1_30'], 0.001);

        $payment = $payments->pay($this->supplier, 1500, 'cash', today()->toDateString());
        $this->assertEqualsWithDelta(500.0, (float) $payment->unallocated_amount, 0.001);
        $this->assertSame(Bill::STATUS_PAID, $bill->fresh()->status);
        $this->assertEqualsWithDelta(-500.0, $this->supplier->balance(), 0.001);

        $aging = app(SupplierAgingService::class)->aging();
        $this->assertEqualsWithDelta(-500.0, $aging['totals']['total'], 0.001);
        $this->assertTrialBalanceBalances();
    }

    public function test_approval_threshold_requires_finance_approval(): void
    {
        $owner = $this->setUpWorkspaceAndReturnOwner();
        app(\Modules\Core\Services\Settings::class)->set('purchasing.approval_threshold', 5000);

        $manager = \App\Models\User::create(['name' => 'Store Manager', 'email' => 'sm@example.test', 'password' => 'secret-password']);
        $manager->givePermissionTo(['purchasing.view', 'purchasing.manage']);
        $this->actingAs($manager);

        $orders = app(PurchaseOrderService::class);
        $po = $orders->save(['supplier_id' => $this->supplier->id, 'order_date' => today()->toDateString()],
            [['product_id' => $this->sugar->id, 'quantity' => 100, 'unit_cost' => 100]]);

        try {
            $orders->approve($po);
            $this->fail('Approved above threshold without finance.approve');
        } catch (PurchasingException $e) {
            $this->assertStringContainsString('above the approval limit', $e->getMessage());
        }

        $this->actingAs($owner);
        $this->assertSame(PurchaseOrder::STATUS_APPROVED, $orders->approve($po)->status);
    }

    protected function setUpWorkspaceAndReturnOwner(): \App\Models\User
    {
        $this->setUpWorkspace();

        return auth()->user();
    }
}
