<?php

namespace Tests\Feature\Finance;

use Modules\Core\Services\Settings;
use Modules\CRM\Models\Customer;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Models\ExpenseCategory;
use Modules\Finance\Models\VatReturn;
use Modules\Finance\Models\VatTransaction;
use Modules\Finance\Services\ExpenseService;
use Modules\Finance\Services\KraVatReportingService;
use Modules\Finance\Services\PostingService;
use Modules\Finance\Services\VatCalculationService;
use Modules\Finance\Support\Csv;
use Tests\TestCase;

class VatReturnTest extends TestCase
{
    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM'];

    /** Simulate a sales document: post it and write the output VAT register rows. */
    protected function sale(string $date, string $number, array $byCategory, ?Customer $customer = null): void
    {
        $net = array_sum(array_column($byCategory, 'net'));
        $vat = array_sum(array_column($byCategory, 'vat'));

        $entry = app(PostingService::class)->post($date, "Sale {$number}", [
            ['account' => 'accounts_receivable', 'debit' => $net + $vat, 'party' => $customer],
            ['account' => 'sales_revenue', 'credit' => $net],
            ['account' => 'vat_output', 'credit' => $vat],
        ], reference: $number);

        app(VatCalculationService::class)->record(VatTransaction::OUTPUT, $entry, $date, $number, $byCategory, $customer?->name, $customer?->kra_pin, $entry->id);
    }

    protected function expense(string $date, float $amount, string $tax, string $pin = 'P000111222Z'): void
    {
        $service = app(ExpenseService::class);
        $expense = $service->create([
            'expense_date' => $date,
            'expense_category_id' => ExpenseCategory::query()->where('slug', 'office-supplies-and-stationery')->value('id'),
            'payee_name' => 'Text Book Centre',
            'payee_kra_pin' => $pin,
            'reference' => 'TBC-' . random_int(100, 999),
            'description' => 'Printer paper',
            'tax_category' => $tax,
            'amount' => $amount,
        ]);
        $service->approve($expense);
    }

    public function test_vat_return_figures_schedules_and_filing(): void
    {
        $this->enterTenant();
        app(Settings::class)->set('company.kra_pin', 'P051111111A');
        $vat = app(KraVatReportingService::class);
        $customer = Customer::create(['name' => 'Acme Kenya Ltd', 'kra_pin' => 'P052222222B']);

        // August: input VAT exceeds output VAT -> credit carried forward.
        $this->sale('2026-08-10', 'INV-2026-00001', ['standard' => ['net' => 1000, 'vat' => 160]], $customer);
        $this->expense('2026-08-12', 2320, 'standard'); // net 2000, VAT 320

        $august = $vat->vatReturn('2026-08');
        $this->assertEqualsWithDelta(160, $august['output_vat'], 0.001);
        $this->assertEqualsWithDelta(320, $august['input_vat'], 0.001);
        $this->assertEqualsWithDelta(0, $august['vat_payable'], 0.001);
        $this->assertEqualsWithDelta(160, $august['credit_carried_forward'], 0.001);

        // September: standard, zero-rated and exempt sales; standard purchase.
        $this->sale('2026-09-03', 'INV-2026-00002', [
            'standard' => ['net' => 50000, 'vat' => 8000],
            'zero_rated' => ['net' => 12000, 'vat' => 0],
        ], $customer);
        $this->sale('2026-09-20', 'INV-2026-00003', ['exempt' => ['net' => 3000, 'vat' => 0]]);
        $this->expense('2026-09-15', 11600, 'standard'); // net 10000, VAT 1600
        $this->expense('2026-09-16', 500, 'exempt');     // no claimable VAT, no register row

        $september = $vat->vatReturn('2026-09');

        $this->assertEqualsWithDelta(50000, $september['output']['standard']['taxable'], 0.001);
        $this->assertEqualsWithDelta(8000, $september['output']['standard']['vat'], 0.001);
        $this->assertEqualsWithDelta(12000, $september['output']['zero_rated']['taxable'], 0.001);
        $this->assertEqualsWithDelta(3000, $september['output']['exempt']['taxable'], 0.001);
        $this->assertEqualsWithDelta(65000, $september['total_sales'], 0.001);
        $this->assertEqualsWithDelta(10000, $september['input']['standard']['taxable'], 0.001);
        $this->assertEqualsWithDelta(1600, $september['input_vat'], 0.001);
        $this->assertEqualsWithDelta(160, $september['credit_brought_forward'], 0.001);
        $this->assertEqualsWithDelta(6240, $september['vat_payable'], 0.001); // 8000 - 1600 - 160
        $this->assertEqualsWithDelta(0, $september['credit_carried_forward'], 0.001);
        $this->assertSame('2026-10-20', $september['due_date']); // Tuesday
        $this->assertNull($september['due_date_warning']);

        // 20 Sep 2026 is a Sunday: the deadline for August stays the 20th, with a warning.
        $this->assertSame('2026-09-20', $august['due_date']);
        $this->assertStringContainsString('Sunday', $august['due_date_warning']);

        // iTax schedules.
        $sales = $vat->salesSchedule('2026-09');
        $this->assertCount(1, $sales);
        $this->assertSame(['P052222222B', 'Acme Kenya Ltd', '03/09/2026', 'INV-2026-00002'], array_slice(array_values($sales[0]), 0, 4));
        $this->assertSame('50000.00', $sales[0]['taxable']);
        $this->assertSame('8000.00', $sales[0]['vat']);

        $purchases = $vat->purchasesSchedule('2026-09');
        $this->assertCount(1, $purchases);
        $this->assertSame('P000111222Z', $purchases[0]['pin']);
        $this->assertSame('Printer paper', $purchases[0]['description']);
        $this->assertSame('1600.00', $purchases[0]['vat']);

        $csv = Csv::build(KraVatReportingService::SCHEDULE_HEADERS['purchases'], $purchases);
        $this->assertStringStartsWith('"PIN of Supplier","Name of Supplier"', $csv);

        // Filing August freezes it, carries its credit and locks the books.
        $vat->markFiled('2026-08', 'KRA202609001', '2026-09-18', lockBooks: true);

        $this->assertSame('filed', VatTransaction::query()->forPeriod('2026-08')->first()->status);
        $this->assertEqualsWithDelta(160, (float) VatReturn::query()->where('period', '2026-08')->value('credit_carried_forward'), 0.001);
        $this->assertSame('2026-08-31', app(Settings::class)->get('finance.books_locked_until'));
        $this->assertSame('filed', $vat->vatReturn('2026-08')['status']);
        $this->assertEqualsWithDelta(160, $vat->creditBroughtForward('2026-09'), 0.001);

        try {
            $vat->markFiled('2026-08', 'AGAIN');
            $this->fail('A filed period was filed twice.');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('already marked as filed', $e->getMessage());
        }

        // The locked books stop later postings dated in the filed period.
        $this->expectException(AccountingException::class);
        $this->sale('2026-08-30', 'INV-LATE', ['standard' => ['net' => 100, 'vat' => 16]]);
    }

    public function test_current_period_cannot_be_filed(): void
    {
        $this->enterTenant();

        $this->expectExceptionMessage('has not ended');
        app(KraVatReportingService::class)->markFiled(now()->format('Y-m'), 'X1');
    }
}
