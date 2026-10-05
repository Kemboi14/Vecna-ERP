<?php

namespace Tests\Feature\Finance;

use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Models\Transaction;
use Modules\Finance\Services\BankReconciliationService;
use Modules\Finance\Services\Ledger;
use Modules\Finance\Services\PostingService;
use Tests\TestCase;

class BankReconciliationTest extends TestCase
{
    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM'];

    protected const STATEMENT = <<<'CSV'
Date,Description,Reference,Money In,Money Out,Balance
01/09/2026,Capital deposit,DEP001,"100,000.00",,100000.00
05/09/2026,RTGS Landlord,CHQ17,,30000.00,70000.00
06/09/2026,Ledger fee,,,450.00,69550.00
07/09/2026,Customer transfer,EFT55,12000.00,,81550.00
CSV;

    public function test_import_match_post_and_reconcile(): void
    {
        $this->enterTenant();
        $ledger = app(Ledger::class);
        $bank = $ledger->account('bank');
        $service = app(BankReconciliationService::class);
        $post = app(PostingService::class);

        $post->post('2026-09-01', 'Capital', [['account' => 'bank', 'debit' => 100000], ['account' => 'owner_capital', 'credit' => 100000]], reference: 'DEP001');
        $post->post('2026-09-03', 'Rent September', [['account' => 'rent_expense', 'debit' => 30000], ['account' => 'bank', 'credit' => 30000]], reference: 'CHQ17');
        $post->post('2026-09-30', 'Cheque deposited, not yet cleared', [['account' => 'bank', 'debit' => 5000], ['account' => 'other_income', 'credit' => 5000]]);

        $result = $service->import($bank, self::STATEMENT);
        $this->assertSame(4, $result['imported']);
        $this->assertSame([], $result['errors']);

        // Re-importing the same statement adds nothing.
        $this->assertSame(0, $service->import($bank, self::STATEMENT)['imported']);
        $this->assertSame(4, Transaction::query()->count());

        $rent = Transaction::query()->where('reference', 'CHQ17')->sole();
        $this->assertSame('2026-09-05', $rent->transaction_date->toDateString());
        $this->assertEqualsWithDelta(-30000, $rent->amount(), 0.001);

        $suggestions = $service->suggestMatches($rent);
        $this->assertCount(1, $suggestions);
        $this->assertSame('CHQ17', $suggestions->first()->journalEntry->reference);

        // Capital and rent match automatically (single candidate each).
        $this->assertSame(2, $service->autoMatch($bank));
        $this->assertSame(Transaction::STATUS_RECONCILED, $rent->fresh()->status);

        // A wrong-amount match is refused.
        $fee = Transaction::query()->where('description', 'Ledger fee')->sole();
        try {
            $service->match($fee, $suggestions->first());
            $this->fail('Mismatched match accepted.');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('Amounts differ', $e->getMessage());
        }

        // Bank charges are not in the books yet: post them from the statement line.
        $service->createEntryFor($fee, $ledger->account('bank_charges'), 'Bank ledger fee');
        $this->assertSame(Transaction::STATUS_RECONCILED, $fee->fresh()->status);
        $this->assertEqualsWithDelta(450, $ledger->account('bank_charges')->balance(), 0.001);

        $summary = $service->summary($bank, '2026-09-30');
        $this->assertEqualsWithDelta(81550, $summary['statement_balance'], 0.001);
        $this->assertEqualsWithDelta(74550, $summary['ledger_balance'], 0.001); // 100000 - 30000 + 5000 - 450
        $this->assertEqualsWithDelta(5000, $summary['deposits_in_transit'], 0.001);
        $this->assertEqualsWithDelta(12000, $summary['unreconciled_statement_total'], 0.001);
        $this->assertCount(1, $summary['unreconciled_statement']);
        $this->assertTrue($summary['reconciled'], 'Ledger = statement + in transit - unrecorded statement items');

        // Unmatching puts the line back in the queue.
        $service->unmatch($rent->fresh());
        $this->assertSame(Transaction::STATUS_UNRECONCILED, $rent->fresh()->status);
    }

    public function test_statement_without_required_columns_is_rejected(): void
    {
        $this->enterTenant();

        $this->expectExceptionMessage('no "date" column');
        app(BankReconciliationService::class)->import(app(Ledger::class)->account('bank'), "When,What,Amount\n01/09/2026,x,5");
    }
}
