<?php

namespace Tests\Feature\Finance;

use Modules\Core\Services\Settings;
use Modules\CRM\Models\Customer;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Models\AuditLog;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Services\JournalService;
use Modules\Finance\Services\Ledger;
use Modules\Finance\Services\PostingService;
use Tests\TestCase;

class JournalEntryTest extends TestCase
{
    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM'];

    protected function ids(): array
    {
        $ledger = app(Ledger::class);

        return [
            'bank' => $ledger->account('bank')->id,
            'capital' => $ledger->account('owner_capital')->id,
            'rent' => $ledger->account('rent_expense')->id,
            'accrued' => $ledger->account('accrued_expenses')->id,
            'ar' => $ledger->account('accounts_receivable')->id,
        ];
    }

    public function test_manual_journal_posts_and_reverses(): void
    {
        $this->enterTenant();
        $a = $this->ids();
        $service = app(JournalService::class);

        $entry = $service->postManual('2026-09-01', 'Owner capital injection', [
            ['account_id' => $a['bank'], 'debit' => 100000, 'credit' => null, 'description' => 'Deposit'],
            ['account_id' => $a['capital'], 'debit' => null, 'credit' => 100000],
            ['account_id' => null, 'debit' => null, 'credit' => null], // empty repeater row is ignored
        ], reference: 'DEP-001');

        $this->assertTrue($entry->is_manual);
        $this->assertSame(JournalEntry::STATUS_POSTED, $entry->status);
        $this->assertCount(2, $entry->lines);
        $this->assertEqualsWithDelta(100000, app(Ledger::class)->account('bank')->balance(), 0.001);
        $this->assertTrue(AuditLog::query()->where('auditable_type', 'journal_entry')->where('auditable_id', $entry->id)->where('event', 'created')->exists());

        $reversal = $service->reverse($entry, 'Posted to the wrong bank', '2026-09-02');

        $this->assertSame(JournalEntry::STATUS_REVERSED, $entry->fresh()->status);
        $this->assertSame($reversal->id, $entry->fresh()->reversed_by_id);
        $this->assertSame($entry->id, $reversal->reversal_of_id);
        $this->assertSame('Posted to the wrong bank', $reversal->notes);
        $this->assertEqualsWithDelta(0, app(Ledger::class)->account('bank')->balance(), 0.001);
        $this->assertTrue(AuditLog::query()->where('auditable_id', $entry->id)->where('event', 'reversed')->exists());

        // A reversed entry cannot be reversed again, nor can the reversal itself.
        $this->expectException(AccountingException::class);
        $service->reverse($entry->fresh(), 'again');
    }

    public function test_unbalanced_journal_is_rejected(): void
    {
        $this->enterTenant();
        $a = $this->ids();

        try {
            app(JournalService::class)->postManual('2026-09-01', 'Broken', [
                ['account_id' => $a['bank'], 'debit' => 500],
                ['account_id' => $a['capital'], 'credit' => 400],
            ]);
            $this->fail('Unbalanced journal was accepted.');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('does not balance', $e->getMessage());
        }

        $this->assertSame(0, JournalEntry::query()->count());
    }

    public function test_line_with_both_debit_and_credit_is_rejected(): void
    {
        $this->enterTenant();
        $a = $this->ids();

        $this->expectExceptionMessage('either a debit or a credit');
        app(JournalService::class)->postManual('2026-09-01', 'Both', [
            ['account_id' => $a['bank'], 'debit' => 500, 'credit' => 500],
            ['account_id' => $a['capital'], 'credit' => 0],
        ]);
    }

    public function test_journal_in_locked_period_is_rejected(): void
    {
        $this->enterTenant();
        $a = $this->ids();
        app(Settings::class)->set('finance.books_locked_until', '2026-08-31');

        try {
            app(JournalService::class)->postManual('2026-08-15', 'Late accrual', [
                ['account_id' => $a['rent'], 'debit' => 30000],
                ['account_id' => $a['accrued'], 'credit' => 30000],
            ]);
            $this->fail('Posting into a locked period was accepted.');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('closed up to 31 Aug 2026', $e->getMessage());
        }

        // The first open day is fine.
        $entry = app(JournalService::class)->postManual('2026-09-01', 'Accrual', [
            ['account_id' => $a['rent'], 'debit' => 30000],
            ['account_id' => $a['accrued'], 'credit' => 30000],
        ]);
        $this->assertTrue($entry->isBalanced());
    }

    public function test_control_account_lines_need_a_party(): void
    {
        $this->enterTenant();
        $a = $this->ids();
        $customer = Customer::create(['name' => 'Wanjiku Stores']);

        try {
            app(JournalService::class)->postManual('2026-09-01', 'Opening AR', [
                ['account_id' => $a['ar'], 'debit' => 5000],
                ['account_id' => app(Ledger::class)->account('opening_balance_equity')->id, 'credit' => 5000],
            ]);
            $this->fail('AR line without a customer was accepted.');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('control account', $e->getMessage());
        }

        app(JournalService::class)->postManual('2026-09-01', 'Opening AR', [
            ['account_id' => $a['ar'], 'debit' => 5000, 'party_type' => 'customer', 'party_id' => $customer->id],
            ['account_id' => app(Ledger::class)->account('opening_balance_equity')->id, 'credit' => 5000],
        ]);

        $this->assertEqualsWithDelta(5000, $customer->balance(), 0.001);
    }

    public function test_document_generated_entries_cannot_be_reversed_from_the_journal(): void
    {
        $this->enterTenant();
        $customer = Customer::create(['name' => 'Source Doc Ltd']);

        $entry = app(PostingService::class)->post('2026-09-01', 'Invoice', [
            ['account' => 'accounts_receivable', 'debit' => 116, 'party' => $customer],
            ['account' => 'sales_revenue', 'credit' => 100],
            ['account' => 'vat_output', 'credit' => 16],
        ], source: $customer, reference: 'INV-X');

        $this->expectExceptionMessage('Void or credit that document');
        app(JournalService::class)->reverse($entry, 'mistake');
    }
}
