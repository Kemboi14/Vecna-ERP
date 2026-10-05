<?php

namespace Modules\Finance\Services;

use Illuminate\Support\Facades\DB;
use Modules\Core\Services\DocumentNumber;
use Modules\Core\Support\Money;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Models\Account;
use Modules\Finance\Models\Expense;
use Modules\Finance\Models\VatTransaction;

/**
 * Expense workflow: draft -> submitted -> approved (posted to AP) -> paid, or rejected / void.
 *
 * Approval:  Dr expense account (net) + Dr VAT input (claimable VAT)  /  Cr Accounts Payable (gross)
 * Payment:   Dr Accounts Payable  /  Cr cash, bank or M-Pesa account
 * "Paid immediately" expenses run both steps in one go.
 */
class ExpenseService
{
    public function __construct(
        protected PostingService $posting,
        protected VatCalculationService $vat,
        protected AuditService $audit,
    ) {
    }

    /**
     * Compute net / VAT / total from the entered amount and tax category.
     *
     * @return array{net_amount: float, vat_amount: float, total_amount: float}
     */
    public function amounts(float $amount, ?string $taxCategory, bool $includesVat = true): array
    {
        $line = $this->vat->line(1, $amount, 0, $taxCategory ?: VatCalculationService::EXEMPT, $includesVat);

        return ['net_amount' => $line['net'], 'vat_amount' => $line['vat'], 'total_amount' => $line['gross']];
    }

    public function create(array $data): Expense
    {
        $data['number'] ??= DocumentNumber::next('EXP');
        $data['status'] ??= Expense::STATUS_DRAFT;
        $data['created_by'] ??= auth()->id();

        $data = $this->withComputedAmounts($data);
        $this->assertAmounts($data);

        return Expense::create($data);
    }

    /**
     * Update a draft or rejected expense. Amounts are recomputed from 'amount' (or total_amount).
     */
    public function update(Expense $expense, array $data): Expense
    {
        if (! $expense->isEditable()) {
            throw new AccountingException("Expense {$expense->number} can no longer be edited; void it and record a new one.");
        }

        $data = $this->withComputedAmounts($data + [
            'tax_category' => $expense->tax_category,
            'amounts_include_vat' => $expense->amounts_include_vat,
        ]);
        unset($data['number'], $data['status']);
        $this->assertAmounts($data + $expense->only(['net_amount', 'vat_amount', 'total_amount']));

        $expense->fill($data)->save();

        return $expense;
    }

    /**
     * Derive net / VAT / total from the entered amount. The entered amount is 'amount' (or, for
     * callers that pass totals, 'total_amount'); it is VAT-inclusive when amounts_include_vat is true,
     * otherwise it is the VAT-exclusive amount.
     */
    protected function withComputedAmounts(array $data): array
    {
        $entered = $data['amount'] ?? null;
        unset($data['amount']);

        if ($entered === null && isset($data['net_amount'])) {
            return $data; // caller supplied explicit net / VAT / total
        }

        $entered ??= $data['total_amount'] ?? null;

        if ($entered === null) {
            return $data;
        }

        return array_merge($data, $this->amounts((float) $entered, $data['tax_category'] ?? null, (bool) ($data['amounts_include_vat'] ?? true)));
    }

    public function submit(Expense $expense): Expense
    {
        $this->assertStatus($expense, [Expense::STATUS_DRAFT, Expense::STATUS_REJECTED], 'submitted');

        $expense->forceFill(['status' => Expense::STATUS_SUBMITTED, 'submitted_by' => auth()->id()])->save();

        return $expense;
    }

    /**
     * Approve and post the expense to Accounts Payable (and the VAT register).
     */
    public function approve(Expense $expense): Expense
    {
        $this->assertStatus($expense, [Expense::STATUS_DRAFT, Expense::STATUS_SUBMITTED], 'approved');

        $accountId = $expense->expenseAccountId();

        if (! $accountId) {
            throw new AccountingException('Choose an expense account (or a category linked to one) before approving.');
        }

        return DB::transaction(function () use ($expense, $accountId) {
            $claimableVat = $this->claimableVat($expense);
            $net = Money::round((float) $expense->total_amount - $claimableVat);
            $party = $expense->supplier;

            $entry = $this->posting->post(
                date: $expense->expense_date,
                description: "Expense {$expense->number}: {$expense->description}",
                lines: [
                    ['account' => $accountId, 'debit' => $net, 'description' => $expense->description],
                    ['account' => 'vat_input', 'debit' => $claimableVat, 'description' => 'Input VAT'],
                    ['account' => 'accounts_payable', 'credit' => (float) $expense->total_amount, 'party' => $party,
                        'description' => $expense->payee_name ?: $party?->name],
                ],
                source: $expense,
                reference: $expense->number,
                branchId: $expense->branch_id,
            );

            if ($claimableVat > 0) {
                $this->vat->record(
                    VatTransaction::INPUT, $expense, $expense->expense_date, $expense->reference ?: $expense->number,
                    [$expense->tax_category => ['net' => (float) $expense->net_amount, 'vat' => $claimableVat]],
                    $expense->payee_name ?: $party?->name, $expense->payee_kra_pin ?: $party?->kra_pin, $entry->id,
                );
            }

            $expense->forceFill([
                'status' => Expense::STATUS_APPROVED,
                'approved_by' => auth()->id(),
                'approved_at' => now(),
                'journal_entry_id' => $entry->id,
            ])->save();

            $this->audit->record($expense, 'approved', "Posted as {$entry->number}");

            return $expense;
        });
    }

    public function reject(Expense $expense, string $reason): Expense
    {
        $this->assertStatus($expense, [Expense::STATUS_SUBMITTED], 'rejected');

        $expense->forceFill([
            'status' => Expense::STATUS_REJECTED,
            'rejected_by' => auth()->id(),
            'rejected_at' => now(),
            'rejection_reason' => $reason,
        ])->save();

        $this->audit->record($expense, 'rejected', $reason);

        return $expense;
    }

    /**
     * Pay an approved expense from a cash/bank/M-Pesa account.
     */
    public function pay(Expense $expense, int|Account $fromAccount, ?string $paidDate = null, ?string $reference = null, ?string $method = null): Expense
    {
        $this->assertStatus($expense, [Expense::STATUS_APPROVED], 'paid');

        $account = $fromAccount instanceof Account ? $fromAccount : Account::query()->findOrFail($fromAccount);

        if (! $account->is_cash_account) {
            throw new AccountingException("{$account->name} is not a cash, bank or M-Pesa account.");
        }

        return DB::transaction(function () use ($expense, $account, $paidDate, $reference, $method) {
            $date = $paidDate ?: today()->toDateString();

            $entry = $this->posting->post(
                date: $date,
                description: "Payment of expense {$expense->number}",
                lines: [
                    ['account' => 'accounts_payable', 'debit' => (float) $expense->total_amount, 'party' => $expense->supplier],
                    ['account' => $account, 'credit' => (float) $expense->total_amount],
                ],
                source: $expense,
                reference: $reference ?: $expense->number,
                branchId: $expense->branch_id,
            );

            $expense->forceFill([
                'status' => Expense::STATUS_PAID,
                'paid_from_account_id' => $account->id,
                'paid_date' => $date,
                'payment_reference' => $reference,
                'payment_method' => $method,
                'payment_journal_entry_id' => $entry->id,
            ])->save();

            $this->audit->record($expense, 'paid', "Paid from {$account->name} ({$entry->number})");

            return $expense;
        });
    }

    /** Record an expense already paid (e.g. petty cash): approve and pay in one step. */
    public function recordPaid(Expense $expense, int|Account $fromAccount, ?string $reference = null, ?string $method = null): Expense
    {
        return DB::transaction(function () use ($expense, $fromAccount, $reference, $method) {
            $this->approve($expense);

            return $this->pay($expense->refresh(), $fromAccount, $expense->expense_date->toDateString(), $reference, $method);
        });
    }

    /** Void an approved or paid expense: reverses its ledger entries and VAT. */
    public function void(Expense $expense, string $reason): Expense
    {
        $this->assertStatus($expense, [Expense::STATUS_DRAFT, Expense::STATUS_SUBMITTED, Expense::STATUS_APPROVED, Expense::STATUS_PAID, Expense::STATUS_REJECTED], 'voided');

        return DB::transaction(function () use ($expense, $reason) {
            if (in_array($expense->status, [Expense::STATUS_APPROVED, Expense::STATUS_PAID], true)) {
                $this->posting->reverseForSource($expense, "Void: {$reason}");
                $this->vat->reverseForSource($expense);
            }

            $expense->forceFill(['status' => Expense::STATUS_VOID, 'notes' => trim(($expense->notes ? $expense->notes . "\n" : '') . "Voided: {$reason}")])->save();
            $this->audit->record($expense, 'voided', $reason);

            return $expense;
        });
    }

    /** Input VAT is claimable only on standard-rated purchases with a supplier PIN or receipt reference. */
    public function claimableVat(Expense $expense): float
    {
        if ($expense->tax_category !== VatCalculationService::STANDARD) {
            return 0.0;
        }

        return Money::round((float) $expense->vat_amount);
    }

    protected function assertAmounts(array $data): void
    {
        $net = Money::round($data['net_amount'] ?? 0);
        $vat = Money::round($data['vat_amount'] ?? 0);
        $total = Money::round($data['total_amount'] ?? 0);

        if ($total <= 0) {
            throw new AccountingException('An expense must have an amount greater than zero.');
        }

        if (! Money::equals($net + $vat, $total)) {
            throw new AccountingException('Net amount plus VAT must equal the total.');
        }
    }

    /** @param list<string> $allowed */
    protected function assertStatus(Expense $expense, array $allowed, string $action): void
    {
        if (! in_array($expense->status, $allowed, true)) {
            throw new AccountingException(sprintf(
                'Expense %s cannot be %s while it is "%s".',
                $expense->number, $action, Expense::STATUSES[$expense->status] ?? $expense->status,
            ));
        }
    }
}
