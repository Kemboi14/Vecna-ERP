<?php

namespace Tests\Feature\Purchasing;

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\CRM\Models\Supplier;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Product;
use Modules\Purchasing\Filament\Resources\BillPaymentResource\Pages\ListBillPayments;
use Modules\Purchasing\Filament\Resources\BillResource\Pages\CreateBill;
use Modules\Purchasing\Filament\Resources\BillResource\Pages\ListBills;
use Modules\Purchasing\Filament\Resources\BillResource\Pages\ViewBill;
use Modules\Purchasing\Filament\Resources\GoodsReceivedResource\Pages\CreateGoodsReceived;
use Modules\Purchasing\Filament\Resources\GoodsReceivedResource\Pages\ListGoodsReceived;
use Modules\Purchasing\Filament\Resources\PurchaseOrderResource\Pages\CreatePurchaseOrder;
use Modules\Purchasing\Filament\Resources\PurchaseOrderResource\Pages\ListPurchaseOrders;
use Modules\Purchasing\Filament\Resources\PurchaseOrderResource\Pages\ViewPurchaseOrder;
use Modules\Purchasing\Filament\Widgets\PayablesOverview;
use Modules\Purchasing\Models\Bill;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Services\PurchaseOrderService;
use Tests\TestCase;

class PurchasingFilamentTest extends TestCase
{
    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM', 'Purchasing'];

    public function test_pages_render_and_workflow_actions_run(): void
    {
        $this->enterTenant();
        Filament::setCurrentPanel(Filament::getPanel('app'));

        $main = Location::query()->where('code', 'MAIN')->firstOrFail();
        $supplier = Supplier::create(['name' => 'Bidco Ltd', 'kra_pin' => 'P000111222Q', 'is_active' => true]);
        $product = Product::create(['name' => 'Cooking Oil 1L', 'sku' => 'oil-1l', 'selling_price' => 350, 'tax_category' => 'standard']);

        foreach ([ListPurchaseOrders::class, ListGoodsReceived::class, ListBills::class, ListBillPayments::class, PayablesOverview::class] as $page) {
            Livewire::test($page)->assertOk();
        }

        Livewire::test(CreatePurchaseOrder::class)
            ->fillForm([
                'supplier_id' => $supplier->id,
                'location_id' => $main->id,
                'order_date' => today()->toDateString(),
                'lines' => [['product_id' => $product->id, 'quantity' => 12, 'unit_cost' => 250, 'discount_percent' => 0, 'tax_category' => 'standard']],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $po = PurchaseOrder::query()->firstOrFail();
        $this->assertEqualsWithDelta(3480.0, (float) $po->total, 0.001);

        Livewire::test(ViewPurchaseOrder::class, ['record' => $po->getRouteKey()])
            ->callAction('approve')
            ->assertHasNoActionErrors();
        $this->assertSame(PurchaseOrder::STATUS_APPROVED, $po->fresh()->status);

        // "Receive goods from this PO" prefill.
        Livewire::withQueryParams(['purchase_order' => $po->id])->test(CreateGoodsReceived::class)
            ->assertFormSet(['supplier_id' => $supplier->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $grn = \Modules\Purchasing\Models\GoodsReceived::query()->with('items')->firstOrFail();
        $this->assertSame('draft', $grn->status);
        $this->assertEqualsWithDelta(12.0, (float) $grn->items->first()->quantity, 0.001);
        app(\Modules\Purchasing\Services\GoodsReceiptService::class)->receive($grn);

        Livewire::withQueryParams(['goods_received' => $grn->id])->test(CreateBill::class)
            ->assertFormSet(['supplier_id' => $supplier->id, 'goods_received_id' => $grn->id])
            ->assertOk();

        $bill = app(\Modules\Purchasing\Services\BillService::class)->save(
            ['supplier_id' => $supplier->id, 'supplier_invoice_number' => 'B-1', 'supplier_invoice_date' => today()->toDateString(), 'location_id' => $main->id],
            [['line_type' => 'product', 'product_id' => $product->id, 'quantity' => 1, 'unit_cost' => 250]],
        );

        Livewire::test(ViewBill::class, ['record' => $bill->getRouteKey()])
            ->callAction('post')
            ->assertHasNoActionErrors();
        $this->assertSame(Bill::STATUS_POSTED, $bill->fresh()->status);

        Livewire::test(ViewBill::class, ['record' => $bill->getRouteKey()])
            ->callAction('pay', ['amount' => 290, 'payment_date' => today()->toDateString(), 'method' => 'cash'])
            ->assertHasNoActionErrors();
        $this->assertSame(Bill::STATUS_PAID, $bill->fresh()->status);
    }
}
