<?php

namespace Tests\Feature\Finance;

use Modules\CRM\Models\Supplier;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Models\Expense;
use Modules\Finance\Models\ExpenseCategory;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\VatTransaction;
use Modules\Finance\Services\ExpenseService;
use Modules\Finance\Services\Ledger;
use Tests\TestCase;

class ExpenseLifecycleTest extends TestCase
{
    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM'];

    protected function category(string $slug): ExpenseCategory
    {
        return ExpenseCategory::query()->where('slug', $slug)->firstOrFail();
    }

    protected function assertAllEntriesBalance(): void
    {
        foreach (JournalEntry::with('lines')->get() as $entry) {
            $this->assertEqualsWithDelta((float) $entry->lines->sum('debit'), (float) $entry->lines->sum('credit'), 0.001, "{$entry->number} does not balance");
        }
    }

    public function test_standard_rated_expense_is_approved_with_input_vat_paid_and_voided(): void
    {
        $this->enterTenant();
        $ledger = app(Ledger::class);
        $service = app(ExpenseService::class);
        $supplier = Supplier::create(['name' => 'Kamau Hardware', 'kra_pin' => 'p051234567x']);
        $category = $this->category('repairs-and-maintenance');

        $expense = $service->create([
            'expense_date' => '2026-09-10',
            'expense_category_id' => $category->id,
            'supplier_id' => $supplier->id,
            'payee_name' => $supplier->name,
            'payee_kra_pin' => $supplier->kra_pin,
            'reference' => 'ETR-4471',
            'description' => 'Door lock replacement',
            'tax_category' => 'standard',
            'amounts_include_vat' => true,
            'amount' => 11600,
        ]);

        $this->assertEqualsWithDelta(10000, (float) $expense->net_amount, 0.001);
        $this->assertEqualsWithDelta(1600, (float) $expense->vat_amount, 0.001);
        $this->assertEqualsWithDelta(11600, (float) $expense->total_amount, 0.001);

        $service->submit($expense);
        $service->approve($expense->fresh());
        $expense->refresh();

        $this->assertSame(Expense::STATUS_APPROVED, $expense->status);
        $this->assertEqualsWithDelta(10000, $ledger->account('repairs_expense')->balance(), 0.001);
        $this->assertEqualsWithDelta(1600, $ledger->account('vat_input')->balance(), 0.001);
        $this->assertEqualsWithDelta(11600, $ledger->account('accounts_payable')->balance(), 0.001);
        $this->assertEqualsWithDelta(11600, $supplier->balance(), 0.001);

        $vat = VatTransaction::query()->input()->forPeriod('2026-09')->sole();
        $this->assertSame('standard', $vat->tax_category);
        $this->assertSame('ETR-4471', $vat->document_number);
        $this->assertSame('P051234567X', $vat->counterparty_pin);
        $this->assertEqualsWithDelta(10000, (float) $vat->taxable_amount, 0.001);
        $this->assertEqualsWithDelta(1600, (float) $vat->vat_amount, 0.001);

        $service->pay($expense, $ledger->account('bank'), '2026-09-12', 'EFT-998', 'bank');
        $expense->refresh();

        $this->assertSame(Expense::STATUS_PAID, $expense->status);
        $this->assertEqualsWithDelta(0, $ledger->account('accounts_payable')->balance(), 0.001);
        $this->assertEqualsWithDelta(-11600, $ledger->account('bank')->balance(), 0.001);

        $service->void($expense, 'Supplier refunded in full');
        $expense->refresh();

        $this->assertSame(Expense::STATUS_VOID, $expense->status);
        $this->assertEqualsWithDelta(0, $ledger->account('repairs_expense')->balance(), 0.001);
        $this->assertEqualsWithDelta(0, $ledger->account('vat_input')->balance(), 0.001);
        $this->assertEqualsWithDelta(0, $ledger->account('bank')->balance(), 0.001);
        $this->assertEqualsWithDelta(0, (float) VatTransaction::query()->input()->sum('vat_amount'), 0.001);
        $this->assertSame(0, JournalEntry::query()->where('source_type', 'expense')->where('status', JournalEntry::STATUS_POSTED)->whereNull('reversal_of_id')->count());
        $this->assertAllEntriesBalance();
    }

    public function test_amount_excluding_vat_adds_vat_on_top(): void
    {
        $this->enterTenant();

        $expense = app(ExpenseService::class)->create([
            'expense_date' => '2026-09-10',
            'expense_category_id' => $this->category('internet-and-telephone')->id,
            'description' => 'Fibre - September',
            'tax_category' => 'standard',
            'amounts_include_vat' => false,
            'amount' => 5000,
        ]);

        $this->assertEqualsWithDelta(5000, (float) $expense->net_amount, 0.001);
        $this->assertEqualsWithDelta(800, (float) $expense->vat_amount, 0.001);
        $this->assertEqualsWithDelta(5800, (float) $expense->total_amount, 0.001);
    }

    public function test_exempt_expense_recorded_as_paid_has_no_input_vat(): void
    {
        $this->enterTenant();
        $ledger = app(Ledger::class);

        $expense = app(ExpenseService::class)->create([
            'expense_date' => '2026-09-05',
            'expense_category_id' => $this->category('licences-and-permits')->id,
            'payee_name' => 'Nairobi City County',
            'description' => 'Single business permit',
            'tax_category' => 'exempt',
            'amount' => 15000,
        ]);

        app(ExpenseService::class)->recordPaid($expense, $ledger->account('mpesa'), 'SIK1234ABC', 'mpesa');

        $this->assertSame(Expense::STATUS_PAID, $expense->fresh()->status);
        $this->assertEqualsWithDelta(15000, $ledger->account('licences_expense')->balance(), 0.001);
        $this->assertEqualsWithDelta(-15000, $ledger->account('mpesa')->balance(), 0.001);
        $this->assertSame(0, VatTransaction::query()->count());
        $this->assertAllEntriesBalance();
    }

    public function test_rejected_expense_can_be_edited_and_cannot_be_paid(): void
    {
        $this->enterTenant();
        $service = app(ExpenseService::class);

        $expense = $service->create([
            'expense_date' => '2026-09-05',
            'expense_category_id' => $this->category('general-expenses')->id,
            'description' => 'Tea and sugar',
            'amount' => 1200,
        ]);

        $service->submit($expense);
        $service->reject($expense->fresh(), 'Attach the receipt');
        $this->assertSame(Expense::STATUS_REJECTED, $expense->fresh()->status);

        $service->update($expense->fresh(), ['amount' => 1350, 'description' => 'Tea, sugar and milk']);
        $this->assertEqualsWithDelta(1350, (float) $expense->fresh()->total_amount, 0.001);

        $this->expectException(AccountingException::class);
        $service->pay($expense->fresh(), app(Ledger::class)->account('petty_cash'));
    }
}
