<?php

namespace Modules\Sales\Services;

use App\Models\Scopes\BranchScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\DocumentNumber;
use Modules\Core\Support\Money;
use Modules\CRM\Models\Customer;
use Modules\Finance\Models\Account;
use Modules\Finance\Services\AuditService;
use Modules\Finance\Services\Ledger;
use Modules\Finance\Services\PostingService;
use Modules\Sales\Exceptions\SalesException;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\Receipt;
use Modules\Sales\Models\ReceiptAllocation;

/**
 * Customer payments (receipts) and their allocation to invoices.
 *
 * Accounting policy: the WHOLE receipt is posted Dr money account / Cr Accounts Receivable
 * (party = customer). Any part not allocated to an invoice therefore shows as a credit on the
 * customer's account (negative balance) and can be applied to invoices later with allocate().
 * Allocation itself never touches the ledger - it only matches receipts to invoices.
 *
 * Public contract used by other modules (e.g. Finance M-Pesa reconciliation):
 *   receive(Customer, amount, method, date, reference, [invoiceId => amount], accountId, source, notes): Receipt
 */
class PaymentService
{
    public function __construct(
        protected PostingService $posting,
        protected Ledger $ledger,
        protected AuditService $audit,
    ) {
    }

    /**
     * @param array<int|string, float|int|string> $allocations [invoiceId => amount]; empty = oldest-due first
     */
    public function receive(
        Customer $customer,
        float $amount,
        string $method,
        string $date,
        ?string $reference = null,
        array $allocations = [],
        ?int $accountId = null,
        ?Model $source = null,
        ?string $notes = null,
    ): Receipt {
        $amount = Money::round($amount);
        $reference = filled($reference) ? trim($reference) : null;

        if ($amount <= 0) {
            throw new SalesException('The amount received must be greater than zero.');
        }

        if (! config("vecna.payment_methods.{$method}")) {
            throw new SalesException("Unknown payment method \"{$method}\".");
        }

        $account = $this->moneyAccount($method, $accountId);
        $receiptDate = Carbon::parse($date)->startOfDay();

        if ($receiptDate->gt(today()->endOfDay())) {
            throw new SalesException('A payment cannot be dated in the future.');
        }

        $this->guardDuplicate($method, $reference, $source);

        return DB::transaction(function () use ($customer, $amount, $method, $receiptDate, $reference, $allocations, $account, $source, $notes) {
            $plan = $allocations === []
                ? $this->autoAllocationPlan($customer, $amount)
                : $this->explicitAllocationPlan($customer, $amount, $allocations);

            $number = DocumentNumber::next('RCT', $receiptDate);

            $receipt = new Receipt([
                'customer_id' => $customer->id,
                'receipt_date' => $receiptDate->toDateString(),
                'amount' => $amount,
                'method' => $method,
                'reference' => $reference,
                'account_id' => $account->id,
                'notes' => $notes,
            ]);
            $receipt->forceFill([
                'number' => $number,
                'status' => Receipt::STATUS_POSTED,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'created_by' => auth()->id(),
                'amount_unallocated' => $amount,
            ])->save();

            $entry = $this->posting->post(
                date: $receiptDate,
                description: "Receipt {$number} - {$customer->name}" . ($reference ? " ({$reference})" : ''),
                lines: [
                    ['account' => $account, 'debit' => $amount, 'description' => "Receipt {$number}" . ($reference ? " ref {$reference}" : '')],
                    ['account' => 'accounts_receivable', 'credit' => $amount, 'party' => $customer, 'description' => "Payment {$number} - {$customer->name}"],
                ],
                source: $receipt,
                reference: $number,
                branchId: $receipt->branch_id,
            );

            $receipt->forceFill(['journal_entry_id' => $entry->id])->save();

            foreach ($plan as [$invoice, $allocated]) {
                $this->createAllocation($receipt, $invoice, $allocated, $receiptDate);
            }

            $receipt->refreshAllocation();

            $this->audit->record($receipt, 'posted', sprintf(
                '%s %s received from %s; allocated %s, unallocated %s',
                $receipt->methodLabel(), Money::format($amount), $customer->name,
                Money::format($receipt->amount_allocated), Money::format($receipt->amount_unallocated),
            ));

            return $receipt->refresh()->load('allocations.invoice');
        });
    }

    /**
     * Apply unallocated receipt credit to an invoice of the same customer.
     */
    public function allocate(Receipt $receipt, Invoice $invoice, float $amount): ReceiptAllocation
    {
        $amount = Money::round($amount);

        if ($amount <= 0) {
            throw new SalesException('The amount to allocate must be greater than zero.');
        }

        return DB::transaction(function () use ($receipt, $invoice, $amount) {
            $receipt = Receipt::query()->withoutGlobalScope(BranchScope::class)->lockForUpdate()->findOrFail($receipt->getKey());
            $invoice = Invoice::query()->withoutGlobalScope(BranchScope::class)->lockForUpdate()->findOrFail($invoice->getKey());

            if ($receipt->isVoid()) {
                throw new SalesException("Receipt {$receipt->number} is void.");
            }

            if ((int) $receipt->customer_id !== (int) $invoice->customer_id) {
                throw new SalesException("Receipt {$receipt->number} and invoice {$invoice->displayNumber()} belong to different customers.");
            }

            $receipt->refreshAllocation();

            if ($amount > (float) $receipt->amount_unallocated + 0.005) {
                throw new SalesException(sprintf(
                    'Receipt %s has only %s unallocated; cannot allocate %s.',
                    $receipt->number, Money::format($receipt->amount_unallocated), Money::format($amount),
                ));
            }

            $this->assertCanReceive($invoice, $amount);

            $allocation = $this->createAllocation($receipt, $invoice, $amount, today());
            $receipt->refreshAllocation();

            $this->audit->record($receipt, 'allocated', sprintf('%s allocated to invoice %s', Money::format($amount), $invoice->number));

            return $allocation;
        });
    }

    /**
     * Void a receipt: reverse its ledger entry and release its allocations.
     */
    public function void(Receipt $receipt, string $reason): Receipt
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new SalesException('Give a reason for voiding the receipt.');
        }

        return DB::transaction(function () use ($receipt, $reason) {
            $receipt = Receipt::query()->withoutGlobalScope(BranchScope::class)->lockForUpdate()->findOrFail($receipt->getKey());

            if ($receipt->isVoid()) {
                throw new SalesException("Receipt {$receipt->number} is already void.");
            }

            $this->posting->reverseForSource($receipt, "Void: {$reason}");

            $invoiceIds = $receipt->activeAllocations()->pluck('invoice_id')->unique();
            $receipt->activeAllocations()->update(['reversed_at' => now()]);

            $receipt->forceFill([
                'status' => Receipt::STATUS_VOID,
                'voided_at' => now(),
                'voided_by' => auth()->id(),
                'void_reason' => mb_substr($reason, 0, 255),
            ])->save();
            $receipt->refreshAllocation();

            Invoice::query()->withoutGlobalScope(BranchScope::class)->whereIn('id', $invoiceIds)->get()
                ->each(fn (Invoice $invoice) => $invoice->refreshStatus());

            $this->audit->record($receipt, 'voided', $reason);

            return $receipt->refresh();
        });
    }

    /** Open invoices of a customer in the order auto-allocation pays them (oldest due first). */
    public function openInvoices(Customer $customer)
    {
        return Invoice::query()->withoutGlobalScope(BranchScope::class)
            ->where('customer_id', $customer->id)
            ->open()
            ->orderByRaw('due_date is null')
            ->orderBy('due_date')
            ->orderBy('issue_date')
            ->orderBy('id')
            ->get();
    }

    protected function moneyAccount(string $method, ?int $accountId): Account
    {
        if ($accountId === null) {
            return $this->ledger->paymentAccount($method);
        }

        $account = Account::query()->find($accountId);

        if (! $account || ! $account->is_cash_account || ! $account->is_postable || ! $account->is_active) {
            throw new SalesException('Payments must be deposited to an active cash, bank or M-Pesa account.');
        }

        return $account;
    }

    protected function guardDuplicate(string $method, ?string $reference, ?Model $source): void
    {
        $query = Receipt::query()->withoutGlobalScope(BranchScope::class)->where('status', Receipt::STATUS_POSTED);

        if ($source && (clone $query)->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())->exists()) {
            throw new SalesException('This payment has already been recorded as a receipt.');
        }

        // M-Pesa transaction codes are unique; recording one twice would double-count the money.
        if ($method === 'mpesa' && $reference && (clone $query)->where('method', 'mpesa')->where('reference', $reference)->exists()) {
            throw new SalesException("M-Pesa transaction {$reference} has already been recorded.");
        }
    }

    /** @return list<array{0: Invoice, 1: float}> */
    protected function autoAllocationPlan(Customer $customer, float $amount): array
    {
        $plan = [];
        $remaining = $amount;

        foreach ($this->openInvoices($customer) as $invoice) {
            if ($remaining <= 0) {
                break;
            }

            $apply = Money::round(min($remaining, (float) $invoice->balance_due));

            if ($apply > 0) {
                $plan[] = [$invoice, $apply];
                $remaining = Money::round($remaining - $apply);
            }
        }

        return $plan;
    }

    /** @return list<array{0: Invoice, 1: float}> */
    protected function explicitAllocationPlan(Customer $customer, float $amount, array $allocations): array
    {
        $plan = [];
        $sum = 0.0;

        foreach ($allocations as $invoiceId => $value) {
            $value = Money::round((float) $value);

            if ($value == 0.0) {
                continue;
            }

            if ($value < 0) {
                throw new SalesException('Allocation amounts cannot be negative.');
            }

            $invoice = Invoice::query()->withoutGlobalScope(BranchScope::class)->lockForUpdate()->find($invoiceId);

            if (! $invoice) {
                throw new SalesException("Invoice #{$invoiceId} does not exist.");
            }

            if ((int) $invoice->customer_id !== (int) $customer->id) {
                throw new SalesException("Invoice {$invoice->displayNumber()} belongs to another customer.");
            }

            $this->assertCanReceive($invoice, $value);

            $plan[] = [$invoice, $value];
            $sum += $value;
        }

        if (Money::round($sum) > $amount + 0.005) {
            throw new SalesException(sprintf(
                'Allocations total %s but only %s was received.', Money::format($sum), Money::format($amount),
            ));
        }

        return $plan;
    }

    protected function assertCanReceive(Invoice $invoice, float $amount): void
    {
        $invoice->refreshStatus();

        if (! $invoice->isOpen()) {
            throw new SalesException(sprintf(
                'Invoice %s is %s and cannot take payments.', $invoice->displayNumber(), strtolower($invoice->statusLabel()),
            ));
        }

        if ($amount > (float) $invoice->balance_due + 0.005) {
            throw new SalesException(sprintf(
                'Cannot allocate %s to invoice %s: only %s is outstanding.',
                Money::format($amount), $invoice->number, Money::format($invoice->balance_due),
            ));
        }
    }

    protected function createAllocation(Receipt $receipt, Invoice $invoice, float $amount, Carbon $date): ReceiptAllocation
    {
        $allocation = new ReceiptAllocation([
            'receipt_id' => $receipt->id,
            'invoice_id' => $invoice->id,
            'amount' => Money::round($amount),
            'allocation_date' => $date->toDateString(),
        ]);
        $allocation->forceFill(['created_by' => auth()->id()])->save();

        $invoice->refreshStatus();
        $this->audit->record($invoice, 'payment_allocated', sprintf('%s from receipt %s', Money::format($amount), $receipt->number));

        return $allocation;
    }
}
