<?php

namespace Modules\Purchasing\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Modules\Core\Support\Money;
use Modules\CRM\Models\Supplier;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\JournalEntryLine;
use Modules\Purchasing\Models\Bill;
use Modules\Purchasing\Models\BillPayment;
use Modules\Purchasing\Models\BillPaymentAllocation;

/**
 * Accounts payable aging and supplier statements.
 *
 * Aging is built from bills (amount payable less payments allocated up to the as-of date),
 * bucketed by days past the due date. Unapplied payments (advances) are shown separately.
 * Statements are read from the Accounts Payable sub-ledger, so they always agree with
 * Supplier::balance().
 */
class SupplierAgingService
{
    public const BUCKETS = [
        'current' => 'Current',
        'days_1_30' => '1-30 days',
        'days_31_60' => '31-60 days',
        'days_61_90' => '61-90 days',
        'days_90_plus' => 'Over 90 days',
    ];

    /**
     * @return array{as_of: string, rows: list<array<string, mixed>>, totals: array<string, float>}
     */
    public function aging(\DateTimeInterface|string|null $asOf = null, ?int $supplierId = null): array
    {
        $asOf = Carbon::parse($asOf ?? today())->startOfDay();
        $rows = [];

        $bills = Bill::query()->withoutGlobalScopes()
            ->whereIn('status', [Bill::STATUS_POSTED, Bill::STATUS_PARTIALLY_PAID, Bill::STATUS_PAID])
            ->whereDate('bill_date', '<=', $asOf)
            ->when($supplierId, fn (Builder $q) => $q->where('supplier_id', $supplierId))
            ->with('supplier')
            ->get();

        $paidByBill = BillPaymentAllocation::query()
            ->whereIn('bill_id', $bills->pluck('id'))
            ->whereHas('payment', fn (Builder $q) => $q->withoutGlobalScopes()
                ->where('status', BillPayment::STATUS_POSTED)
                ->whereDate('payment_date', '<=', $asOf))
            ->selectRaw('bill_id, sum(amount) as paid')
            ->groupBy('bill_id')
            ->pluck('paid', 'bill_id');

        foreach ($bills as $bill) {
            $open = Money::round((float) $bill->amount_payable - (float) ($paidByBill[$bill->id] ?? 0));

            if ($open <= 0.004) {
                continue;
            }

            $row = &$this->row($rows, $bill->supplier_id, $bill->supplier?->name);
            $daysOverdue = (int) Carbon::parse($bill->due_date)->startOfDay()->diffInDays($asOf, false);
            $row[$this->bucket($daysOverdue)] += $open;
            $row['bills'] += 1;
            unset($row);
        }

        $advances = BillPayment::query()->withoutGlobalScopes()
            ->where('status', BillPayment::STATUS_POSTED)
            ->whereDate('payment_date', '<=', $asOf)
            ->when($supplierId, fn (Builder $q) => $q->where('supplier_id', $supplierId))
            ->with('supplier')
            ->get();

        foreach ($advances as $payment) {
            $allocated = (float) $payment->allocations()->whereHas('bill', fn (Builder $q) => $q->withoutGlobalScopes()->whereDate('bill_date', '<=', $asOf))->sum('amount');
            $unapplied = Money::round((float) $payment->amount - $allocated);

            if ($unapplied <= 0.004) {
                continue;
            }

            $row = &$this->row($rows, $payment->supplier_id, $payment->supplier?->name);
            $row['unapplied'] -= $unapplied;
            unset($row);
        }

        $totals = array_fill_keys([...array_keys(self::BUCKETS), 'unapplied', 'total'], 0.0);

        foreach ($rows as &$row) {
            foreach ([...array_keys(self::BUCKETS), 'unapplied'] as $key) {
                $row[$key] = Money::round($row[$key]);
                $totals[$key] += $row[$key];
            }

            $row['total'] = Money::round(array_sum(array_intersect_key($row, self::BUCKETS)) + $row['unapplied']);
            $totals['total'] += $row['total'];
        }
        unset($row);

        $rows = array_values($rows);
        usort($rows, fn ($a, $b) => strcmp((string) $a['supplier_name'], (string) $b['supplier_name']));

        return [
            'as_of' => $asOf->toDateString(),
            'rows' => $rows,
            'totals' => array_map(fn ($v) => Money::round($v), $totals),
        ];
    }

    /**
     * Supplier statement for a period, from the Accounts Payable sub-ledger.
     *
     * @return array{supplier: Supplier, from: string, to: string, opening_balance: float, closing_balance: float,
     *     lines: list<array{date: string, number: string, reference: ?string, description: ?string, billed: float, paid: float, balance: float}>}
     */
    public function statement(Supplier $supplier, \DateTimeInterface|string $from, \DateTimeInterface|string $to): array
    {
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->startOfDay();

        $opening = $supplier->balance($from->copy()->subDay()->toDateString());
        $balance = $opening;
        $lines = [];

        $entries = JournalEntryLine::query()
            ->where('party_type', $supplier->getMorphClass())
            ->where('party_id', $supplier->getKey())
            ->whereHas('account', fn (Builder $q) => $q->where('system_key', 'accounts_payable'))
            ->whereHas('journalEntry', fn (Builder $q) => $q
                ->whereIn('status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED])
                ->whereDate('entry_date', '>=', $from)
                ->whereDate('entry_date', '<=', $to))
            ->with('journalEntry')
            ->get()
            ->sortBy(fn (JournalEntryLine $l) => [$l->journalEntry->entry_date->format('Y-m-d'), $l->journal_entry_id, $l->id]);

        foreach ($entries as $line) {
            $billed = (float) $line->credit;
            $paid = (float) $line->debit;
            $balance = Money::round($balance + $billed - $paid);

            $lines[] = [
                'date' => $line->journalEntry->entry_date->toDateString(),
                'number' => $line->journalEntry->number,
                'reference' => $line->journalEntry->reference,
                'description' => $line->journalEntry->description,
                'billed' => $billed,
                'paid' => $paid,
                'balance' => $balance,
            ];
        }

        return [
            'supplier' => $supplier,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'opening_balance' => $opening,
            'closing_balance' => $balance,
            'lines' => $lines,
        ];
    }

    protected function bucket(int $daysOverdue): string
    {
        return match (true) {
            $daysOverdue <= 0 => 'current',
            $daysOverdue <= 30 => 'days_1_30',
            $daysOverdue <= 60 => 'days_31_60',
            $daysOverdue <= 90 => 'days_61_90',
            default => 'days_90_plus',
        };
    }

    /** @return array<string, mixed> */
    protected function &row(array &$rows, int $supplierId, ?string $name): array
    {
        if (! isset($rows[$supplierId])) {
            $rows[$supplierId] = ['supplier_id' => $supplierId, 'supplier_name' => $name, 'bills' => 0]
                + array_fill_keys([...array_keys(self::BUCKETS), 'unapplied', 'total'], 0.0);
        }

        return $rows[$supplierId];
    }
}
