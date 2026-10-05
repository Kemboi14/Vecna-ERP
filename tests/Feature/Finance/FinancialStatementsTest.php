<?php

namespace Tests\Feature\Finance;

use Modules\CRM\Models\Customer;
use Modules\CRM\Models\Supplier;
use Modules\Finance\Services\FinancialReportingService;
use Modules\Finance\Services\Ledger;
use Modules\Finance\Services\PostingService;
use Tests\TestCase;

class FinancialStatementsTest extends TestCase
{
    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM'];

    protected Customer $customer;
    protected Supplier $supplier;

    /** A small business month: capital, stock purchase on credit, credit and cash sales, expenses, payments. */
    protected function seedBooks(): void
    {
        $post = app(PostingService::class);
        $this->customer = Customer::create(['name' => 'Baraka Traders']);
        $this->supplier = Supplier::create(['name' => 'Bidco Distributors']);

        $post->post('2026-08-01', 'Capital', [['account' => 'bank', 'debit' => 200000], ['account' => 'owner_capital', 'credit' => 200000]]);
        $post->post('2026-08-05', 'August sales', [['account' => 'cash_on_hand', 'debit' => 23200], ['account' => 'sales_revenue', 'credit' => 20000], ['account' => 'vat_output', 'credit' => 3200]]);
        $post->post('2026-08-05', 'August COGS', [['account' => 'cogs', 'debit' => 12000], ['account' => 'inventory', 'credit' => 12000]]);

        // September
        $post->post('2026-09-02', 'Stock on credit', [
            ['account' => 'inventory', 'debit' => 50000], ['account' => 'vat_input', 'debit' => 8000],
            ['account' => 'accounts_payable', 'credit' => 58000, 'party' => $this->supplier],
        ]);
        $post->post('2026-09-10', 'Credit sale', [
            ['account' => 'accounts_receivable', 'debit' => 46400, 'party' => $this->customer],
            ['account' => 'sales_revenue', 'credit' => 40000], ['account' => 'vat_output', 'credit' => 6400],
        ]);
        $post->post('2026-09-10', 'COGS', [['account' => 'cogs', 'debit' => 25000], ['account' => 'inventory', 'credit' => 25000]]);
        $post->post('2026-09-15', 'Rent', [['account' => 'rent_expense', 'debit' => 30000], ['account' => 'bank', 'credit' => 30000]]);
        $post->post('2026-09-20', 'Customer paid by M-Pesa', [
            ['account' => 'mpesa', 'debit' => 20000], ['account' => 'accounts_receivable', 'credit' => 20000, 'party' => $this->customer],
        ]);
        $post->post('2026-09-25', 'Paid supplier', [
            ['account' => 'accounts_payable', 'debit' => 30000, 'party' => $this->supplier], ['account' => 'bank', 'credit' => 30000],
        ]);
        $post->post('2026-09-26', 'Bank to petty cash', [['account' => 'petty_cash', 'debit' => 5000], ['account' => 'bank', 'credit' => 5000]]);
        $post->post('2026-09-28', 'Bought a laptop', [['account' => app(Ledger::class)->account('owner_capital')->newQuery()->where('code', '1530')->first(), 'debit' => 60000], ['account' => 'bank', 'credit' => 60000]]);
    }

    public function test_trial_balance_and_balance_sheet_balance(): void
    {
        $this->enterTenant();
        $this->seedBooks();
        $reports = app(FinancialReportingService::class);

        $tb = $reports->trialBalance('2026-09-30');
        $this->assertTrue($tb['balanced']);
        $this->assertEqualsWithDelta($tb['total_debit'], $tb['total_credit'], 0.001);
        $this->assertGreaterThan(0, $tb['total_debit']);

        $bs = $reports->balanceSheet('2026-09-30');
        $this->assertTrue($bs['balanced'], 'Assets must equal liabilities + equity');
        $this->assertEqualsWithDelta($bs['total_assets'], $bs['total_liabilities_and_equity'], 0.001);
        // Net profit Jan-Sep: revenue 60000 - COGS 37000 - rent 30000 = -7000
        $this->assertEqualsWithDelta(-7000, $bs['current_year_earnings'], 0.001);
        // Liabilities: AP 28000 + VAT output 9600
        $this->assertEqualsWithDelta(37600, $bs['total_liabilities'], 0.001);
    }

    public function test_profit_and_loss_with_comparison(): void
    {
        $this->enterTenant();
        $this->seedBooks();

        $cmp = app(FinancialReportingService::class)->profitAndLossComparison('2026-09-01', '2026-09-30');
        $pnl = $cmp['current'];

        $this->assertSame('2026-08-01', $cmp['previous_from']);
        $this->assertSame('2026-08-31', $cmp['previous_to']);
        $this->assertEqualsWithDelta(40000, $pnl['total_revenue'], 0.001);
        $this->assertEqualsWithDelta(25000, $pnl['total_cost_of_sales'], 0.001);
        $this->assertEqualsWithDelta(15000, $pnl['gross_profit'], 0.001);
        $this->assertEqualsWithDelta(30000, $pnl['total_operating_expenses'], 0.001);
        $this->assertEqualsWithDelta(-15000, $pnl['net_profit'], 0.001);
        $this->assertEqualsWithDelta(8000, $cmp['previous']['net_profit'], 0.001);
    }

    public function test_cash_flow_reconciles_to_cash_movement(): void
    {
        $this->enterTenant();
        $this->seedBooks();

        $cf = app(FinancialReportingService::class)->cashFlow('2026-09-01', '2026-09-30');

        $this->assertTrue($cf['reconciles']);
        $this->assertEqualsWithDelta(223200, $cf['opening_cash'], 0.001);
        $this->assertEqualsWithDelta(-100000, $cf['net_change'], 0.001); // +20000 -30000 -30000 -60000
        $this->assertEqualsWithDelta(-60000, $cf['net_investing'], 0.001);
        $this->assertEqualsWithDelta(-40000, $cf['net_operating'], 0.001);
        $this->assertEqualsWithDelta(0, $cf['net_financing'], 0.001);
    }

    public function test_aged_receivables_and_payables(): void
    {
        $this->enterTenant();
        $this->seedBooks();
        $reports = app(FinancialReportingService::class);

        $ar = $reports->aging('receivable', '2026-11-15'); // 66 days after the 10 Sep sale
        $this->assertTrue($ar['reconciles']);
        $this->assertCount(1, $ar['rows']);
        $this->assertSame('Baraka Traders', $ar['rows'][0]['name']);
        $this->assertEqualsWithDelta(26400, $ar['rows'][0]['days_61_90'], 0.001);
        $this->assertEqualsWithDelta(26400, $ar['totals']['total'], 0.001);

        $ap = $reports->aging('payable', '2026-09-30');
        $this->assertTrue($ap['reconciles']);
        $this->assertEqualsWithDelta(28000, $ap['rows'][0]['current'], 0.001);
    }

    public function test_general_ledger_running_balance(): void
    {
        $this->enterTenant();
        $this->seedBooks();

        $gl = app(FinancialReportingService::class)->generalLedger(app(Ledger::class)->account('bank'), '2026-09-01', '2026-09-30');

        $this->assertEqualsWithDelta(200000, $gl['opening_balance'], 0.001);
        $this->assertCount(4, $gl['rows']);
        $this->assertEqualsWithDelta(75000, $gl['closing_balance'], 0.001);
        $this->assertEqualsWithDelta(170000, $gl['rows'][0]['balance'], 0.001);
    }
}
