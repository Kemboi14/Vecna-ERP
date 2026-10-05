<?php

namespace Tests\Feature\Finance;

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Finance\Filament\Pages;
use Modules\Finance\Filament\Resources\AccountResource\Pages as AccountPages;
use Modules\Finance\Filament\Resources\ExpenseCategoryResource\Pages\ListExpenseCategories;
use Modules\Finance\Filament\Resources\ExpenseResource\Pages as ExpensePages;
use Modules\Finance\Filament\Resources\JournalEntryResource\Pages as JournalPages;
use Modules\Finance\Filament\Resources\MpesaTransactionResource\Pages\ListMpesaTransactions;
use Modules\Finance\Filament\Resources\TransactionResource\Pages\ListTransactions;
use Modules\Finance\Filament\Resources\VatTransactionResource\Pages\ListVatTransactions;
use Modules\Finance\Filament\Widgets;
use Modules\Finance\Models\Expense;
use Modules\Finance\Models\ExpenseCategory;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Services\Ledger;
use Tests\TestCase;

class FinanceFilamentTest extends TestCase
{
    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM'];

    public function test_screens_render_and_forms_post(): void
    {
        $this->enterTenant();
        Filament::setCurrentPanel(Filament::getPanel('app'));
        $ledger = app(Ledger::class);

        // List screens are rendered before any documents exist: Filament's pagination footer needs
        // the intl extension, which the test PHP build lacks.
        $pages = [
            AccountPages\ListAccounts::class, AccountPages\CreateAccount::class, JournalPages\ListJournalEntries::class,
            ExpensePages\ListExpenses::class, ExpensePages\CreateExpense::class, ListExpenseCategories::class,
            ListVatTransactions::class, ListTransactions::class, ListMpesaTransactions::class,
            Pages\TrialBalance::class, Pages\ProfitAndLoss::class, Pages\BalanceSheet::class, Pages\CashFlow::class,
            Pages\GeneralLedger::class, Pages\AgedReceivables::class, Pages\AgedPayables::class, Pages\VatReturn::class,
            Pages\BankReconciliation::class, Pages\AccountingSettings::class,
            Widgets\CashPositionWidget::class, Widgets\FinancialOverview::class, Widgets\VatDueWidget::class, Widgets\FinanceChart::class,
        ];

        foreach ($pages as $page) {
            Livewire::test($page)->assertOk();
        }

        // Manual journal through the form.
        Livewire::test(JournalPages\CreateJournalEntry::class)
            ->fillForm([
                'entry_date' => today()->toDateString(),
                'description' => 'Opening bank balance',
                'lines' => [
                    ['account_id' => $ledger->account('bank')->id, 'debit' => 50000, 'credit' => null],
                    ['account_id' => $ledger->account('opening_balance_equity')->id, 'debit' => null, 'credit' => 50000],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $entry = JournalEntry::query()->sole();
        $this->assertTrue($entry->is_manual);

        // Expense recorded as paid now through the form.
        Livewire::test(ExpensePages\CreateExpense::class)
            ->fillForm([
                'expense_date' => today()->toDateString(),
                'expense_category_id' => ExpenseCategory::query()->where('slug', 'fuel-and-transport')->value('id'),
                'description' => 'Delivery fuel',
                'payee_name' => 'Rubis Westlands',
                'payee_kra_pin' => 'p051111111z',
                'reference' => 'ETR-77',
                'tax_category' => 'standard',
                'amounts_include_vat' => true,
                'amount' => 2320,
                'pay_now' => true,
                'paid_from_account_id' => $ledger->account('bank')->id,
                'payment_reference' => 'FT123',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $expense = Expense::query()->sole();
        $this->assertSame(Expense::STATUS_PAID, $expense->status);
        $this->assertSame('P051111111Z', $expense->payee_kra_pin);
        $this->assertEqualsWithDelta(47680, $ledger->account('bank')->balance(), 0.001);

        Livewire::test(JournalPages\ViewJournalEntry::class, ['record' => $entry->getRouteKey()])->assertOk()->assertSee('Opening bank balance');
        Livewire::test(ExpensePages\ViewExpense::class, ['record' => $expense->getRouteKey()])->assertOk()->assertSee('Delivery fuel');
        Livewire::test(AccountPages\AccountLedger::class, ['record' => $ledger->account('bank')->getRouteKey()])->assertOk()->assertSee('Opening balance');
        Livewire::test(AccountPages\EditAccount::class, ['record' => $ledger->account('bank')->getRouteKey()])->assertOk();

        Livewire::test(Pages\TrialBalance::class)->assertSee('Debits equal credits.');
        foreach ([Pages\ProfitAndLoss::class, Pages\BalanceSheet::class, Pages\CashFlow::class, Pages\GeneralLedger::class, Pages\AgedPayables::class, Pages\BankReconciliation::class, Widgets\CashPositionWidget::class, Widgets\VatDueWidget::class] as $page) {
            Livewire::test($page)->assertOk();
        }
        Livewire::test(Pages\VatReturn::class)->set('filters.period', today()->format('Y-m'))->assertSee('Standard-rated purchases')->assertSee('320.00');
        Livewire::test(Pages\VatReturn::class)->callAction('purchasesSchedule')->assertFileDownloaded();
        Livewire::test(Pages\GeneralLedger::class)->set('filters.account_id', $ledger->account('bank')->id)->assertSee('Opening balance');
        Livewire::test(Pages\TrialBalance::class)->callAction('exportCsv')->assertFileDownloaded();
        Livewire::test(Pages\BalanceSheet::class)->callAction('exportPdf')->assertFileDownloaded();

        // Reverse the manual journal from its page.
        Livewire::test(JournalPages\ViewJournalEntry::class, ['record' => $entry->getRouteKey()])
            ->callAction('reverse', ['reason' => 'Duplicate', 'date' => today()->toDateString()])
            ->assertHasNoActionErrors();
        $this->assertSame(JournalEntry::STATUS_REVERSED, $entry->fresh()->status);

        // Void the expense from its page.
        Livewire::test(ExpensePages\ViewExpense::class, ['record' => $expense->getRouteKey()])
            ->callAction('void', ['reason' => 'Wrong card'])
            ->assertHasNoActionErrors();
        $this->assertSame(Expense::STATUS_VOID, $expense->fresh()->status);

        // Settings save + token generation.
        Livewire::test(Pages\AccountingSettings::class)->callAction('token');
        $this->assertNotEmpty(app(\Modules\Core\Services\Settings::class)->get('mpesa.c2b_token'));
        Livewire::test(Pages\AccountingSettings::class)
            ->set('data.fiscal_year_start_month', 7)
            ->set('data.mpesa_shortcode', '600123')
            ->call('save')
            ->assertHasNoErrors();
        app(\Modules\Core\Services\Settings::class)->flush();
        $this->assertSame(7, (int) app(\Modules\Core\Services\Settings::class)->get('finance.fiscal_year_start_month'));
    }
}
