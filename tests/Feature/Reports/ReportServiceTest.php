<?php

namespace Tests\Feature\Reports;

use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\POS\Services\CheckoutService;
use Modules\POS\Services\RefundService;
use Modules\Reports\Filament\Pages\ProductProfitability;
use Modules\Reports\Filament\Pages\SalesReport;
use Modules\Reports\Filament\Pages\StockValuation;
use Modules\Reports\Services\ReportService;
use Tests\Feature\POS\PosTestCase;

class ReportServiceTest extends PosTestCase
{
    public function test_sales_profit_and_stock_reports_net_out_returns_and_reconcile_to_the_ledger(): void
    {
        $shift = $this->setUpShop();
        $soap = $this->stockedProduct(['name' => 'Bar Soap', 'sku' => 'soap', 'selling_price' => 116, 'tax_category' => 'standard'], 10, 60);
        $flour = $this->stockedProduct(['name' => 'Maize Flour', 'sku' => 'flour', 'selling_price' => 200, 'tax_category' => 'zero_rated'], 5, 150);
        $this->balance('inventory'); // sanity: ledger account exists

        // Receipts above did not post to the ledger (they model goods received elsewhere); post opening stock value.
        app(\Modules\Finance\Services\PostingService::class)->post(today(), 'Opening stock', [
            ['account' => 'inventory', 'debit' => 1350],
            ['account' => 'opening_balance_equity', 'credit' => 1350],
        ]);

        $sale = app(CheckoutService::class)->complete([
            ['product_id' => $soap->id, 'quantity' => 3],
            ['product_id' => $flour->id, 'quantity' => 1],
        ], [['method' => 'cash', 'amount' => 548]], null, $shift, (string) Str::uuid());

        $soapLine = $sale->items->firstWhere('product_id', $soap->id);
        app(RefundService::class)->refund($sale, [$soapLine->id => 1], 'cash', 'Damaged wrapper');

        $report = app(ReportService::class);
        $summary = $report->salesSummary(today()->toDateString(), today()->toDateString());

        $this->assertEqualsWithDelta(400.0, $summary['totals']['net'], 0.01);
        $this->assertEqualsWithDelta(32.0, $summary['totals']['vat'], 0.01);
        $this->assertEqualsWithDelta(270.0, $summary['totals']['cost'], 0.01);
        $this->assertEqualsWithDelta(130.0, $summary['totals']['profit'], 0.01);
        $this->assertSame(1, $summary['totals']['documents']);
        $this->assertEqualsWithDelta(548.0, (float) $summary['by_payment']->firstWhere('method', 'cash')->amount, 0.01);

        $products = $report->productPerformance(today()->toDateString(), today()->toDateString())->keyBy('sku');
        $this->assertEqualsWithDelta(2.0, $products['SOAP']->quantity, 0.001);
        $this->assertEqualsWithDelta(40.0, $products['SOAP']->margin, 0.1);
        $this->assertEqualsWithDelta(25.0, $products['FLOUR']->margin, 0.1);

        $stock = $report->stockValuation();
        $this->assertEqualsWithDelta(1080.0, $stock->sum('cost_value'), 0.01);
        $this->assertEqualsWithDelta($this->balance('inventory'), $stock->sum('cost_value'), 0.01, 'Stock valuation reconciles to the Inventory account.');

        // Nothing sold last month.
        $empty = $report->salesSummary(now()->subMonth()->startOfMonth()->toDateString(), now()->subMonth()->endOfMonth()->toDateString());
        $this->assertSame(0, $empty['totals']['documents']);

        Livewire::test(SalesReport::class)->assertOk()->assertSee('Point of sale')->assertSee('KES 400.00');
        Livewire::test(ProductProfitability::class)->assertOk()->assertSee('Bar Soap');
        Livewire::test(StockValuation::class)->assertOk()->assertSee('Reconciled with stock');
    }
}
