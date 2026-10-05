<?php

namespace Tests\Feature\Sales;

use Modules\Sales\Exceptions\SalesException;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\Order;
use Modules\Sales\Models\Quotation;
use Modules\Sales\Services\CreditNoteService;
use Modules\Sales\Services\InvoiceService;
use Modules\Sales\Services\OrderService;
use Modules\Sales\Services\PaymentService;
use Modules\Sales\Services\QuotationService;
use Modules\Sales\Services\SalesPdf;
use Modules\Sales\Services\StatementService;
use Tests\TestCase;

class QuotationAndStatementTest extends TestCase
{
    use SalesTestHelpers;

    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM', 'Sales'];

    public function test_quotation_is_converted_to_an_invoice(): void
    {
        $this->enterTenant();
        $customer = $this->customer();
        $tv = $this->stockProduct('TV-32', 23200, 'standard', 5, 15000);
        $quotes = app(QuotationService::class);

        $quotation = $quotes->create(['customer_id' => $customer->id], [
            ['product_id' => $tv->id, 'quantity' => 2, 'discount_percent' => 5],
            ['description' => 'Delivery', 'quantity' => 1, 'unit_price' => 1160, 'tax_category' => 'standard'],
        ]);

        $this->assertSame('QUO-' . now()->year . '-00001', $quotation->number);
        $this->assertEqualsWithDelta(44080.0 + 1160.0, (float) $quotation->total, 0.001);

        try {
            $quotes->convertToInvoice($quotation);
            $this->fail('Draft quotation converted');
        } catch (SalesException) {
        }

        $quotes->send($quotation);
        $quotes->accept($quotation);
        $draft = $quotes->convertToInvoice($quotation->fresh());

        $this->assertSame(Quotation::STATUS_CONVERTED, $quotation->fresh()->status);
        $this->assertSame($draft->id, $quotation->fresh()->converted_invoice_id);
        $this->assertTrue($draft->isDraft());
        $this->assertEquals((float) $quotation->total, (float) $draft->total);
        $this->assertCount(2, $draft->items);

        $invoice = app(InvoiceService::class)->issue($draft);
        $this->assertSame(Invoice::STATUS_ISSUED, $invoice->status);
        $this->assertEqualsWithDelta(45240.0, $this->balance('accounts_receivable'), 0.001);
        $this->assertEqualsWithDelta(3.0, $tv->quantityAt($this->main()->id), 0.001);
    }

    public function test_quotation_to_order_to_invoice(): void
    {
        $this->enterTenant();
        $customer = $this->customer();
        $quotes = app(QuotationService::class);
        $quotation = $quotes->create(['customer_id' => $customer->id], [['description' => 'Annual support', 'quantity' => 1, 'unit_price' => 58000]]);
        $quotes->send($quotation);

        $order = $quotes->convertToOrder($quotation->fresh());
        $this->assertSame(Order::STATUS_DRAFT, $order->status);
        $this->assertSame($quotation->id, $order->quotation_id);

        $orders = app(OrderService::class);
        $orders->confirm($order);
        $draft = $orders->convertToInvoice($order->fresh());
        $this->assertSame(Order::STATUS_INVOICED, $order->fresh()->status);
        $this->assertSame($order->id, $draft->order_id);
        $this->assertNotNull($draft->items->first()->order_item_id);

        $invoice = app(InvoiceService::class)->issue($draft);
        app(InvoiceService::class)->void($invoice, 'Customer cancelled');
        $this->assertSame(Order::STATUS_CONFIRMED, $order->fresh()->status, 'Voiding the invoice re-opens the order');

        $this->expectException(SalesException::class);
        $orders->cancel($order->fresh(), '');
    }

    public function test_statement_running_balance_and_ageing(): void
    {
        $this->enterTenant();
        $customer = $this->customer();
        $old = $this->issuedInvoice($customer, [['description' => 'Old', 'quantity' => 1, 'unit_price' => 10000]], [
            'issue_date' => today()->subDays(75)->toDateString(), 'due_date' => today()->subDays(45)->toDateString(),
        ]);
        $recent = $this->issuedInvoice($customer, [['description' => 'Recent', 'quantity' => 1, 'unit_price' => 4000]], [
            'issue_date' => today()->subDays(5)->toDateString(),
        ]);
        app(PaymentService::class)->receive($customer, 3000, 'cash', today()->subDays(2)->toDateString());
        app(CreditNoteService::class)->create($recent, 'pricing_error', [['invoice_item_id' => $recent->items->first()->id, 'quantity' => 0.25]]);

        $statement = app(StatementService::class)->forCustomer($customer, today()->subDays(30), today());

        $this->assertEqualsWithDelta(10000.0, $statement['opening_balance'], 0.001);
        $this->assertCount(3, $statement['lines']);
        $this->assertSame(['Invoice', 'Payment', 'Credit note'], array_column($statement['lines'], 'type'));
        $this->assertEqualsWithDelta(10000.0 + 4000 - 3000 - 1000, $statement['closing_balance'], 0.001);
        $this->assertEqualsWithDelta($customer->balance(), $statement['closing_balance'], 0.001);
        $this->assertEqualsWithDelta(3000.0, $statement['aging']['current'], 0.001);   // recent invoice after credit
        $this->assertEqualsWithDelta(7000.0, $statement['aging']['31_60'], 0.001);    // old invoice after payment
        $this->assertEqualsWithDelta($statement['closing_balance'], $statement['aging']['total'], 0.001);
        $this->assertSame($old->id, $old->fresh()->id);
    }

    public function test_pdfs_render(): void
    {
        $this->enterTenant();
        app(\Modules\Core\Services\Settings::class)->setMany([
            'company.kra_pin' => 'P000111222Z', 'mpesa.shortcode' => '522522', 'company.bank_account_number' => '0123456789',
        ]);
        $customer = $this->customer();
        $quotation = app(QuotationService::class)->create(['customer_id' => $customer->id], [['description' => 'Work', 'quantity' => 1, 'unit_price' => 1160]]);
        $invoice = $this->issuedInvoice($customer, [['description' => 'Work', 'quantity' => 1, 'unit_price' => 1160], ['description' => 'Maize', 'quantity' => 1, 'unit_price' => 200, 'tax_category' => 'zero_rated']]);
        $invoice->forceFill(['etims_cu_serial' => 'KRACU0100000001', 'etims_invoice_number' => '0100000001/123'])->save();
        $receipt = app(PaymentService::class)->receive($customer, 500, 'mpesa', today()->toDateString(), 'ABC123XYZ');
        $note = app(CreditNoteService::class)->create($invoice->fresh(), 'discount', [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => 0.5]]);
        $pdf = app(SalesPdf::class);

        foreach ([$pdf->invoice($invoice->fresh()), $pdf->quotation($quotation), $pdf->creditNote($note), $pdf->receipt($receipt),
            $pdf->statement($customer, today()->subMonth(), today())] as $document) {
            $this->assertStringStartsWith('%PDF', $document->output());
        }

        $html = view('sales::pdf.invoice', [
            'document' => $invoice->fresh(), 'title' => 'Tax invoice', 'company' => $pdf->company(),
            'vatAnalysis' => \Modules\Sales\Support\LineCalculator::vatAnalysis($invoice->items),
            'payment' => $pdf->paymentInstructions($invoice->number),
        ])->render();
        $this->assertStringContainsString('P000111222Z', $html);
        $this->assertStringContainsString('P051234567X', $html);
        $this->assertStringContainsString('522522', $html);
        $this->assertStringContainsString('KRACU0100000001', $html);
        $this->assertStringContainsString('Zero rated', $html);
        $this->assertSame('Invoice-' . $invoice->number . '.pdf', $pdf->filename($invoice));
        foreach (['invoice', 'quotation', 'credit-note', 'receipt', 'statement'] as $name) {
            $this->assertTrue(\Illuminate\Support\Facades\Route::has("sales.pdf.{$name}"), "Route sales.pdf.{$name} missing");
        }
    }
}
