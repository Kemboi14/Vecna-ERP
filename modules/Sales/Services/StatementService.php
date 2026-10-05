<?php

namespace Modules\Sales\Services;

use App\Models\Scopes\BranchScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Modules\Core\Support\Money;
use Modules\CRM\Models\Customer;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\JournalEntryLine;
use Modules\Sales\Models\CreditNote;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\Receipt;

/**
 * Customer statement built from the customer's sub-ledger (journal lines on Accounts Receivable
 * and Customer Deposits tagged with the customer), so it always agrees with the books.
 */
class StatementService
{
    public const LEDGER_ACCOUNTS = ['accounts_receivable', 'customer_deposits'];

    public const BUCKETS = [
        'current' => 'Current',
        '1_30' => '1-30 days',
        '31_60' => '31-60 days',
        '61_90' => '61-90 days',
        '90_plus' => 'Over 90 days',
    ];

    /**
     * @return array{
     *   customer: Customer, from: Carbon, to: Carbon, opening_balance: float,
     *   lines: list<array{date: Carbon, type: string, number: ?string, description: string, debit: float, credit: float, balance: float}>,
     *   total_debits: float, total_credits: float, closing_balance: float,
     *   aging: array{current: float, '1_30': float, '31_60': float, '61_90': float, '90_plus': float, unapplied_credits: float, total: float}
     * }
     */
    public function forCustomer(Customer $customer, \DateTimeInterface|string $from, \DateTimeInterface|string $to): array
    {
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->startOfDay();

        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        $opening = $customer->balance($from->copy()->subDay()->toDateString());

        $rows = JournalEntryLine::query()
            ->with('journalEntry')
            ->where('party_type', $customer->getMorphClass())
            ->where('party_id', $customer->getKey())
            ->whereHas('account', fn (Builder $q) => $q->whereIn('system_key', self::LEDGER_ACCOUNTS))
            ->whereHas('journalEntry', fn (Builder $q) => $q
                ->whereIn('status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED])
                ->whereDate('entry_date', '>=', $from)
                ->whereDate('entry_date', '<=', $to))
            ->get()
            ->sortBy(fn (JournalEntryLine $l) => [$l->journalEntry->entry_date->format('Y-m-d'), $l->journal_entry_id, $l->id])
            ->values();

        $balance = $opening;
        $lines = [];
        $debits = 0.0;
        $credits = 0.0;

        foreach ($rows as $row) {
            $entry = $row->journalEntry;
            $debit = (float) $row->debit;
            $credit = (float) $row->credit;
            $balance = Money::round($balance + $debit - $credit);
            $debits += $debit;
            $credits += $credit;

            $type = $this->typeOf($entry->source_type);

            $lines[] = [
                'date' => Carbon::parse($entry->entry_date),
                'type' => $entry->reversal_of_id ? "{$type} (void)" : $type,
                'number' => $entry->reference,
                'description' => (string) ($row->description ?: $entry->description),
                'debit' => Money::round($debit),
                'credit' => Money::round($credit),
                'balance' => $balance,
            ];
        }

        return [
            'customer' => $customer,
            'from' => $from,
            'to' => $to,
            'opening_balance' => Money::round($opening),
            'lines' => $lines,
            'total_debits' => Money::round($debits),
            'total_credits' => Money::round($credits),
            'closing_balance' => Money::round($balance),
            'aging' => $this->aging($customer, $to),
        ];
    }

    /**
     * Ageing of open invoice balances by days past due as at $asOf, less unapplied credits
     * (unallocated receipts and credit notes that exceeded their invoice balance).
     *
     * @return array{current: float, '1_30': float, '31_60': float, '61_90': float, '90_plus': float, unapplied_credits: float, total: float}
     */
    public function aging(Customer $customer, \DateTimeInterface|string|null $asOf = null): array
    {
        $asOf = Carbon::parse($asOf ?? today())->startOfDay();
        $buckets = array_fill_keys(array_keys(self::BUCKETS), 0.0);

        $invoices = Invoice::query()->withoutGlobalScope(BranchScope::class)
            ->where('customer_id', $customer->id)
            ->open()
            ->whereDate('issue_date', '<=', $asOf)
            ->get();

        foreach ($invoices as $invoice) {
            $days = $invoice->daysOverdue($asOf);
            $bucket = match (true) {
                $days <= 0 => 'current',
                $days <= 30 => '1_30',
                $days <= 60 => '31_60',
                $days <= 90 => '61_90',
                default => '90_plus',
            };
            $buckets[$bucket] = Money::round($buckets[$bucket] + (float) $invoice->balance_due);
        }

        $unallocated = (float) Receipt::query()->withoutGlobalScope(BranchScope::class)
            ->where('customer_id', $customer->id)->where('status', Receipt::STATUS_POSTED)
            ->whereDate('receipt_date', '<=', $asOf)->sum('amount_unallocated');

        $unappliedCredit = (float) CreditNote::query()->withoutGlobalScope(BranchScope::class)
            ->where('customer_id', $customer->id)->where('status', CreditNote::STATUS_ISSUED)
            ->whereDate('credit_date', '<=', $asOf)
            ->selectRaw('coalesce(sum(total - amount_applied), 0) as unapplied')->value('unapplied');

        $credits = Money::round($unallocated + $unappliedCredit);

        return $buckets + [
            'unapplied_credits' => $credits,
            'total' => Money::round(array_sum($buckets) - $credits),
        ];
    }

    protected function typeOf(?string $sourceType): string
    {
        return match ($sourceType) {
            'invoice' => 'Invoice',
            'credit_note' => 'Credit note',
            'customer_payment' => 'Payment',
            'pos_sale' => 'POS sale',
            null => 'Journal',
            default => ucfirst(str_replace('_', ' ', $sourceType)),
        };
    }
}
