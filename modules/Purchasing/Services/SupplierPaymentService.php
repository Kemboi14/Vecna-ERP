<?php

namespace Modules\Purchasing\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\DocumentNumber;
use Modules\Core\Support\Money;
use Modules\CRM\Models\Supplier;
use Modules\Finance\Models\Account;
use Modules\Finance\Services\AuditService;
use Modules\Finance\Services\Ledger;
use Modules\Finance\Services\PostingService;
use Modules\Purchasing\Exceptions\PurchasingException;
use Modules\Purchasing\Models\Bill;
use Modules\Purchasing\Models\BillPayment;
use Modules\Purchasing\Models\BillPaymentAllocation;

/**
 * Supplier payments: Dr Accounts Payable (supplier) / Cr cash, bank or M-Pesa.
 *
 * A payment is allocated to bills (explicitly, or oldest due first). Any amount left over
 * stays on the supplier's account as an advance and can be allocated to later bills.
 */
class SupplierPaymentService
{
    public function __construct(
        protected PostingService $posting,
        protected Ledger $ledger,
        protected AuditService $audit,
        protected BillService $bills,
    ) {
    }

    /**
     * @param array<int, float|int|string> $allocations [bill id => amount]; empty = oldest due first
     */
    public function pay(
        Supplier $supplier,
        float $amount,
        string $method,
        string $date,
        array $allocations = [],
        ?int $accountId = null,
        ?string $reference = null,
        ?string $notes = null,
    ): BillPayment {
        $amount = Money::round($amount);

        if ($amount <= 0) {
            throw new PurchasingException('The payment amount must be greater than zero.');
        }

        if (! config("vecna.payment_methods.{$method}")) {
            throw new PurchasingException("Unknown payment method \"{$method}\".");
        }

        $account = $accountId ? Account::query()->find($accountId) : $this->ledger->paymentAccount($method);

        if (! $account || ! $account->is_cash_account || ! $account->is_postable || ! $account->is_active) {
            throw new PurchasingException('Pay from an active cash, bank or M-Pesa account.');
        }

        $date = Carbon::parse($date)->startOfDay();

        return DB::transaction(function () use ($supplier, $amount, $method, $date, $allocations, $account, $reference, $notes) {
            $plan = $this->planAllocations($supplier, $amount, $allocations);
            $allocated = Money::round(array_sum($plan));

            $payment = BillPayment::create([
                'number' => DocumentNumber::next('PAY', $date),
                'supplier_id' => $supplier->id,
                'payment_date' => $date->toDateString(),
                'method' => $method,
                'account_id' => $account->id,
                'reference' => $reference,
                'amount' => $amount,
                'notes' => $notes,
                'created_by' => auth()->id(),
            ]);

            $entry = $this->posting->post(
                date: $date,
                description: "Payment {$payment->number} to {$supplier->name}" . ($reference ? " ({$reference})" : ''),
                lines: [
                    ['account' => 'accounts_payable', 'debit' => $amount, 'party' => $supplier, 'description' => "Payment to {$supplier->name}"],
                    ['account' => $account, 'credit' => $amount, 'description' => $payment->methodLabel() . ($reference ? " {$reference}" : '')],
                ],
                source: $payment,
                reference: $payment->number,
                branchId: $payment->branch_id,
            );

            $payment->forceFill([
                'journal_entry_id' => $entry->id,
                'allocated_amount' => $allocated,
                'unallocated_amount' => Money::round($amount - $allocated),
                'posted_by' => auth()->id(),
                'posted_at' => now(),
            ])->save();

            $this->applyAllocations($payment, $plan);

            $this->audit->record($payment, 'posted', sprintf(
                'Paid %s to %s from %s (%s); allocated %s',
                Money::format($amount), $supplier->name, $account->name, $entry->number, Money::format($allocated),
            ));

            return $payment->refresh()->load('allocations.bill');
        });
    }

    /**
     * Allocate the unapplied part of an earlier payment (a supplier advance) to bills.
     *
     * @param array<int, float|int|string> $allocations [bill id => amount]; empty = oldest due first
     */
    public function allocate(BillPayment $payment, array $allocations = []): BillPayment
    {
        return DB::transaction(function () use ($payment, $allocations) {
            $payment = BillPayment::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->getKey());

            if ($payment->isVoid()) {
                throw new PurchasingException("Payment {$payment->number} is void.");
            }

            $available = Money::round((float) $payment->unallocated_amount);

            if ($available <= 0) {
                throw new PurchasingException("Payment {$payment->number} is fully allocated.");
            }

            $plan = $this->planAllocations($payment->supplier, $available, $allocations);
            $sum = Money::round(array_sum($plan));

            $this->applyAllocations($payment, $plan);

            $payment->forceFill([
                'allocated_amount' => Money::round((float) $payment->allocated_amount + $sum),
                'unallocated_amount' => Money::round($available - $sum),
            ])->save();

            $this->audit->record($payment, 'allocated', 'Allocated ' . Money::format($sum) . ' to bills');

            return $payment->refresh();
        });
    }

    /** Void a payment: reverse its ledger entry and re-open the bills it settled. */
    public function void(BillPayment $payment, string $reason): BillPayment
    {
        return DB::transaction(function () use ($payment, $reason) {
            $payment = BillPayment::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->getKey());

            if ($payment->isVoid()) {
                throw new PurchasingException("Payment {$payment->number} is already void.");
            }

            $this->posting->reverseForSource($payment, "Void: {$reason}");

            $payment->forceFill([
                'status' => BillPayment::STATUS_VOID,
                'voided_by' => auth()->id(),
                'voided_at' => now(),
                'void_reason' => mb_substr($reason, 0, 255),
            ])->save();

            foreach ($payment->allocations()->pluck('bill_id')->unique() as $billId) {
                $bill = Bill::query()->withoutGlobalScopes()->lockForUpdate()->find($billId);
                $bill && $this->bills->refreshPaymentStatus($bill);
            }

            $this->audit->record($payment, 'voided', $reason);

            return $payment;
        });
    }

    /** Open (unpaid or part-paid) bills of a supplier, oldest due first. */
    public function openBills(Supplier $supplier): Collection
    {
        return Bill::query()->withoutGlobalScopes()
            ->where('supplier_id', $supplier->id)
            ->open()
            ->orderBy('due_date')->orderBy('bill_date')->orderBy('id')
            ->get();
    }

    /**
     * Validate requested allocations (or build them oldest-due-first) against bill balances.
     *
     * @param array<int, float|int|string> $requested
     * @return array<int, float> [bill id => amount]
     */
    protected function planAllocations(Supplier $supplier, float $amount, array $requested): array
    {
        $requested = array_filter(array_map(fn ($v) => Money::round((float) $v), $requested), fn ($v) => $v != 0.0);

        if ($requested === []) {
            $plan = [];
            $left = $amount;

            foreach ($this->openBills($supplier) as $bill) {
                if ($left <= 0) {
                    break;
                }

                $share = Money::round(min($left, (float) $bill->balance_due));
                $plan[$bill->id] = $share;
                $left = Money::round($left - $share);
            }

            return $plan;
        }

        $total = Money::round(array_sum($requested));

        if ($total > $amount + 0.004) {
            throw new PurchasingException(sprintf(
                'Allocations total %s but the payment is only %s.', Money::format($total), Money::format($amount),
            ));
        }

        foreach ($requested as $billId => $share) {
            $bill = Bill::query()->withoutGlobalScopes()->lockForUpdate()->find($billId);

            if (! $bill || (int) $bill->supplier_id !== (int) $supplier->id) {
                throw new PurchasingException("Bill #{$billId} is not a bill of {$supplier->name}.");
            }

            if ($share < 0) {
                throw new PurchasingException("The amount allocated to bill {$bill->number} cannot be negative.");
            }

            if (! $bill->isOpen()) {
                throw new PurchasingException("Bill {$bill->number} is \"{$bill->statusLabel()}\" and has nothing to pay.");
            }

            if ($share > (float) $bill->balance_due + 0.004) {
                throw new PurchasingException(sprintf(
                    'Cannot allocate %s to bill %s: only %s is outstanding.',
                    Money::format($share), $bill->number, Money::format($bill->balance_due),
                ));
            }
        }

        return $requested;
    }

    /** @param array<int, float> $plan */
    protected function applyAllocations(BillPayment $payment, array $plan): void
    {
        foreach ($plan as $billId => $share) {
            if ($share <= 0) {
                continue;
            }

            BillPaymentAllocation::create(['bill_payment_id' => $payment->id, 'bill_id' => $billId, 'amount' => $share]);

            $bill = Bill::query()->withoutGlobalScopes()->lockForUpdate()->find($billId);
            $this->bills->refreshPaymentStatus($bill);
        }
    }
}
