<?php

namespace Tests\Feature\Sales;

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Sales\Filament\Resources\CreditNoteResource;
use Modules\Sales\Filament\Resources\InvoiceResource;
use Modules\Sales\Filament\Resources\OrderResource;
use Modules\Sales\Filament\Resources\QuotationResource;
use Modules\Sales\Filament\Resources\ReceiptResource;
use Modules\Sales\Filament\Widgets\SalesOverviewWidget;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Services\CreditNoteService;
use Modules\Sales\Services\PaymentService;
use Modules\Sales\Services\QuotationService;
use Tests\TestCase;

/**
 * Smoke tests: every Sales screen renders and the main create/issue flow works through the UI.
 */
class FilamentPagesTest extends TestCase
{
    use SalesTestHelpers;

    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM', 'Sales'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->enterTenant();
        Filament::setCurrentPanel(Filament::getPanel('app'));
    }

    /**
     * List pages are not rendered here: Filament's table pagination calls Number::format(), which
     * needs the intl extension that the test PHP build lacks (production has it).
     */
    public function test_view_create_and_edit_pages_render(): void
    {
        $customer = $this->customer();
        $tv = $this->stockProduct('TV-32', 23200, 'standard', 5, 15000);
        $quotation = app(QuotationService::class)->create(['customer_id' => $customer->id], [['product_id' => $tv->id, 'quantity' => 1]]);
        $draft = app(\Modules\Sales\Services\InvoiceService::class)->saveDraft(['customer_id' => $customer->id], [['product_id' => $tv->id, 'quantity' => 1]]);
        $invoice = $this->issuedInvoice($customer, [['product_id' => $tv->id, 'quantity' => 2]]);
        $receipt = app(PaymentService::class)->receive($customer, 1000, 'mpesa', today()->toDateString(), 'XYZ987');
        $note = app(CreditNoteService::class)->create($invoice->fresh(), 'goods_returned', [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => 1]]);
        $order = app(QuotationService::class)->convertToOrder(app(QuotationService::class)->send($quotation));

        Livewire::test(InvoiceResource\Pages\CreateInvoice::class)->assertSuccessful();
        Livewire::test(InvoiceResource\Pages\ViewInvoice::class, ['record' => $invoice->id])->assertSuccessful()->assertSee('KES');
        Livewire::test(InvoiceResource\Pages\ViewInvoice::class, ['record' => $draft->id])->assertSuccessful();
        Livewire::test(InvoiceResource\Pages\EditInvoice::class, ['record' => $draft->id])->assertSuccessful();
        Livewire::test(QuotationResource\Pages\CreateQuotation::class)->assertSuccessful();
        Livewire::test(QuotationResource\Pages\ViewQuotation::class, ['record' => $quotation->id])->assertSuccessful();
        Livewire::test(OrderResource\Pages\ViewOrder::class, ['record' => $order->id])->assertSuccessful();
        Livewire::test(OrderResource\Pages\EditOrder::class, ['record' => $order->id])->assertSuccessful();
        Livewire::test(CreditNoteResource\Pages\ViewCreditNote::class, ['record' => $note->id])->assertSuccessful();
        Livewire::test(ReceiptResource\Pages\CreateReceipt::class)->assertSuccessful();
        Livewire::test(ReceiptResource\Pages\ViewReceipt::class, ['record' => $receipt->id])->assertSuccessful();
        Livewire::test(SalesOverviewWidget::class)->assertSuccessful()->assertSee('Invoices overdue');
    }

    public function test_invoice_created_and_issued_through_the_ui(): void
    {
        $customer = $this->customer();
        $tv = $this->stockProduct('TV-32', 23200, 'standard', 5, 15000);

        Livewire::test(InvoiceResource\Pages\CreateInvoice::class)
            ->fillForm([
                'customer_id' => $customer->id,
                'location_id' => $this->main()->id,
                'issue_date' => today()->toDateString(),
                'prices_include_vat' => true,
                'lines' => [['product_id' => $tv->id, 'description' => 'TV', 'quantity' => 2, 'unit_price' => 23200, 'discount_percent' => 0, 'tax_category' => 'standard']],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $invoice = Invoice::query()->latest('id')->firstOrFail();
        $this->assertTrue($invoice->isDraft());
        $this->assertEqualsWithDelta(46400.0, (float) $invoice->total, 0.001);

        Livewire::test(InvoiceResource\Pages\ViewInvoice::class, ['record' => $invoice->id])
            ->callAction('issue')
            ->assertHasNoActionErrors();

        $this->assertSame(Invoice::STATUS_ISSUED, $invoice->fresh()->status);

        Livewire::test(InvoiceResource\Pages\ViewInvoice::class, ['record' => $invoice->id])
            ->callAction('recordPayment', ['amount' => 46400, 'method' => 'cash', 'receipt_date' => today()->toDateString()])
            ->assertHasNoActionErrors();

        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
    }

    public function test_credit_note_and_void_actions(): void
    {
        $customer = $this->customer();
        $tv = $this->stockProduct('TV-32', 23200, 'standard', 5, 15000);
        $invoice = $this->issuedInvoice($customer, [['product_id' => $tv->id, 'quantity' => 2], ['description' => 'Fitting', 'quantity' => 1, 'unit_price' => 1160]]);
        $tvLine = $invoice->items->firstWhere('product_id', $tv->id);
        $fitLine = $invoice->items->firstWhere('product_id', null);

        Livewire::test(InvoiceResource\Pages\ViewInvoice::class, ['record' => $invoice->id])
            ->callAction('creditNote', [
                'credit_date' => today()->toDateString(),
                'reason' => 'goods_returned',
                'restock_location_id' => $this->main()->id,
                'lines' => [
                    ['invoice_item_id' => $tvLine->id, 'quantity' => 1, 'restock' => true],
                    ['invoice_item_id' => $fitLine->id, 'quantity' => 0, 'restock' => false],
                ],
            ])
            ->assertHasNoActionErrors();

        $this->assertEqualsWithDelta(23200.0, (float) $invoice->fresh()->amount_credited, 0.001);
        $this->assertEqualsWithDelta(4.0, $tv->quantityAt($this->main()->id), 0.001);

        // Void is hidden once credited; a fresh invoice can be voided from the UI.
        $other = $this->issuedInvoice($customer, [['description' => 'Survey', 'quantity' => 1, 'unit_price' => 1160]]);
        Livewire::test(InvoiceResource\Pages\ViewInvoice::class, ['record' => $invoice->id])->assertActionHidden('void');
        Livewire::test(InvoiceResource\Pages\ViewInvoice::class, ['record' => $other->id])
            ->callAction('void', ['reason' => 'Duplicate'])
            ->assertHasNoActionErrors();
        $this->assertSame(Invoice::STATUS_VOID, $other->fresh()->status);
    }
}
