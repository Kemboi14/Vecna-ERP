<?php

namespace Modules\Finance\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\Settings;
use Modules\Core\Support\Money;
use Modules\Finance\Models\Account;
use Modules\Finance\Models\JournalEntry;

/**
 * Financial statements computed directly from posted journal lines.
 */
class FinancialReportingService
{
    public function __construct(protected Settings $settings)
    {
    }

    /**
     * Debit/credit totals per account within a date window.
     *
     * @return Collection<int, object{account_id: int, debit: float, credit: float}>
     */
    protected function movements(?string $from, ?string $to, ?int $branchId = null): Collection
    {
        return DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->whereIn('e.status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED])
            ->when($from, fn ($q) => $q->whereDate('e.entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('e.entry_date', '<=', $to))
            ->when($branchId, fn ($q) => $q->where('l.branch_id', $branchId))
            ->groupBy('l.account_id')
            ->select('l.account_id', DB::raw('SUM(l.debit) as debit'), DB::raw('SUM(l.credit) as credit'))
            ->get()
            ->keyBy('account_id');
    }

    /**
     * Trial balance as at a date. Debit and credit columns always total equally.
     *
     * @return array{rows: array<int, array<string, mixed>>, total_debit: float, total_credit: float, balanced: bool, as_of: string}
     */
    public function trialBalance(string $asOf, ?int $branchId = null): array
    {
        $movements = $this->movements(null, $asOf, $branchId);
        $rows = [];
        $totalDebit = $totalCredit = 0.0;

        foreach (Account::query()->where('is_postable', true)->orderBy('code')->get() as $account) {
            $m = $movements->get($account->id);

            if (! $m) {
                continue;
            }

            $net = Money::round((float) $m->debit - (float) $m->credit);

            if ($net == 0.0) {
                continue;
            }

            $rows[] = [
                'account_id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'type' => $account->type,
                'debit' => $net > 0 ? $net : 0.0,
                'credit' => $net < 0 ? -$net : 0.0,
            ];

            $net > 0 ? $totalDebit += $net : $totalCredit += -$net;
        }

        return [
            'rows' => $rows,
            'total_debit' => Money::round($totalDebit),
            'total_credit' => Money::round($totalCredit),
            'balanced' => Money::equals($totalDebit, $totalCredit),
            'as_of' => $asOf,
        ];
    }

    /**
     * Income statement for a period.
     */
    public function profitAndLoss(string $from, string $to, ?int $branchId = null): array
    {
        $movements = $this->movements($from, $to, $branchId);
        $sections = ['revenue' => [], 'cost_of_sales' => [], 'operating_expenses' => [], 'other_expenses' => []];

        $accounts = Account::query()->where('is_postable', true)->whereIn('type', ['revenue', 'expense'])->orderBy('code')->get();

        foreach ($accounts as $account) {
            $m = $movements->get($account->id);

            if (! $m) {
                continue;
            }

            // Revenue shown as credit-positive, expenses as debit-positive (contra accounts net off naturally).
            $amount = $account->type === 'revenue'
                ? Money::round((float) $m->credit - (float) $m->debit)
                : Money::round((float) $m->debit - (float) $m->credit);

            if ($amount == 0.0) {
                continue;
            }

            $section = match (true) {
                $account->type === 'revenue' => 'revenue',
                $account->subtype === 'cost_of_sales' => 'cost_of_sales',
                $account->subtype === 'other_expense' => 'other_expenses',
                default => 'operating_expenses',
            };

            $sections[$section][] = ['account_id' => $account->id, 'code' => $account->code, 'name' => $account->name, 'amount' => $amount];
        }

        $sum = fn (array $rows) => Money::round(array_sum(array_column($rows, 'amount')));

        $revenue = $sum($sections['revenue']);
        $cogs = $sum($sections['cost_of_sales']);
        $gross = Money::round($revenue - $cogs);
        $opex = $sum($sections['operating_expenses']);
        $operating = Money::round($gross - $opex);
        $other = $sum($sections['other_expenses']);
        $net = Money::round($operating - $other);

        return [
            'from' => $from,
            'to' => $to,
            'sections' => $sections,
            'total_revenue' => $revenue,
            'total_cost_of_sales' => $cogs,
            'gross_profit' => $gross,
            'gross_margin' => $revenue != 0.0 ? round($gross / $revenue * 100, 1) : 0.0,
            'total_operating_expenses' => $opex,
            'operating_profit' => $operating,
            'total_other_expenses' => $other,
            'net_profit' => $net,
            'net_margin' => $revenue != 0.0 ? round($net / $revenue * 100, 1) : 0.0,
        ];
    }

    /**
     * Statement of financial position as at a date. Profit for the current financial year
     * is shown in equity as "Current year earnings" until it is closed to retained earnings.
     */
    public function balanceSheet(string $asOf, ?int $branchId = null): array
    {
        $movements = $this->movements(null, $asOf, $branchId);
        $sections = ['asset' => [], 'liability' => [], 'equity' => []];

        foreach (Account::query()->where('is_postable', true)->whereIn('type', array_keys($sections))->orderBy('code')->get() as $account) {
            $m = $movements->get($account->id);

            if (! $m) {
                continue;
            }

            $amount = $account->type === 'asset'
                ? Money::round((float) $m->debit - (float) $m->credit)
                : Money::round((float) $m->credit - (float) $m->debit);

            if ($amount != 0.0) {
                $sections[$account->type][] = ['account_id' => $account->id, 'code' => $account->code, 'name' => $account->name, 'amount' => $amount];
            }
        }

        // Revenue/expense not yet closed into retained earnings: prior financial years first,
        // then the current financial year to the as-of date.
        $yearStart = $this->financialYearStart(Carbon::parse($asOf));
        $priorEarnings = $this->profitAndLoss('1900-01-01', $yearStart->copy()->subDay()->toDateString(), $branchId)['net_profit'];
        $currentEarnings = $this->profitAndLoss($yearStart->toDateString(), $asOf, $branchId)['net_profit'];

        if ($priorEarnings != 0.0) {
            $sections['equity'][] = ['account_id' => null, 'code' => '', 'name' => 'Prior years\' earnings (not yet closed to retained earnings)', 'amount' => $priorEarnings];
        }

        if ($currentEarnings != 0.0) {
            $sections['equity'][] = ['account_id' => null, 'code' => '', 'name' => 'Current year earnings', 'amount' => $currentEarnings];
        }

        $sum = fn (array $rows) => Money::round(array_sum(array_column($rows, 'amount')));

        $assets = $sum($sections['asset']);
        $liabilities = $sum($sections['liability']);
        $equity = $sum($sections['equity']);

        return [
            'as_of' => $asOf,
            'sections' => $sections,
            'total_assets' => $assets,
            'total_liabilities' => $liabilities,
            'total_equity' => $equity,
            'total_liabilities_and_equity' => Money::round($liabilities + $equity),
            'balanced' => Money::equals($assets, $liabilities + $equity),
            'current_year_earnings' => $currentEarnings,
            'financial_year_start' => $yearStart->toDateString(),
        ];
    }

    /**
     * Account statement with opening balance and running balance.
     */
    public function generalLedger(Account $account, string $from, string $to): array
    {
        $opening = $account->balance(null, Carbon::parse($from)->subDay()->toDateString());
        $sign = $account->isDebitNormal() ? 1 : -1;

        $lines = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('l.account_id', $account->id)
            ->whereIn('e.status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED])
            ->whereDate('e.entry_date', '>=', $from)
            ->whereDate('e.entry_date', '<=', $to)
            ->orderBy('e.entry_date')->orderBy('e.id')->orderBy('l.line_no')
            ->select('e.id as entry_id', 'e.number', 'e.entry_date', 'e.reference', 'e.description as entry_description', 'l.description', 'l.debit', 'l.credit')
            ->get();

        $running = $opening;
        $rows = [];

        foreach ($lines as $line) {
            $running = Money::round($running + $sign * ((float) $line->debit - (float) $line->credit));
            $rows[] = [
                'entry_id' => $line->entry_id,
                'number' => $line->number,
                'date' => Carbon::parse($line->entry_date)->toDateString(),
                'reference' => $line->reference,
                'description' => $line->description ?: $line->entry_description,
                'debit' => (float) $line->debit,
                'credit' => (float) $line->credit,
                'balance' => $running,
            ];
        }

        return [
            'account' => $account,
            'from' => $from,
            'to' => $to,
            'opening_balance' => $opening,
            'closing_balance' => $running,
            'total_debit' => Money::round(array_sum(array_column($rows, 'debit'))),
            'total_credit' => Money::round(array_sum(array_column($rows, 'credit'))),
            'rows' => $rows,
        ];
    }

    /** Balances of every cash/bank/M-Pesa account. */
    public function cashPosition(?string $asOf = null): array
    {
        $asOf ??= now()->toDateString();

        $rows = Account::query()->cashAccounts()->orderBy('code')->get()
            ->map(fn (Account $account) => ['code' => $account->code, 'name' => $account->name, 'balance' => $account->balance(null, $asOf)])
            ->all();

        return ['as_of' => $asOf, 'rows' => $rows, 'total' => Money::round(array_sum(array_column($rows, 'balance')))];
    }

    /** Key figures for dashboards. */
    public function summary(Carbon $from, Carbon $to): array
    {
        $pnl = $this->profitAndLoss($from->toDateString(), $to->toDateString());

        return [
            'total_revenue' => $pnl['total_revenue'],
            'total_expenses' => Money::round($pnl['total_cost_of_sales'] + $pnl['total_operating_expenses'] + $pnl['total_other_expenses']),
            'gross_profit' => $pnl['gross_profit'],
            'net_profit' => $pnl['net_profit'],
            'cash_balance' => $this->cashPosition($to->toDateString())['total'],
        ];
    }

    /**
     * The comparison period for a P&L: the previous calendar month when a full month is
     * selected, otherwise the same number of days immediately before.
     *
     * @return array{0: string, 1: string}
     */
    public function previousPeriod(string $from, string $to): array
    {
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->startOfDay();

        if ($start->isSameDay($start->copy()->startOfMonth()) && $end->isSameDay($end->copy()->endOfMonth())) {
            $months = $start->diffInMonths($end->copy()->addDay()) ?: 1;
            $prevStart = $start->copy()->subMonthsNoOverflow((int) round($months));

            return [$prevStart->toDateString(), $start->copy()->subDay()->toDateString()];
        }

        $days = (int) $start->diffInDays($end) + 1;

        return [$start->copy()->subDays($days)->toDateString(), $start->copy()->subDay()->toDateString()];
    }

    /** P&L for a period with the previous period alongside. */
    public function profitAndLossComparison(string $from, string $to, ?int $branchId = null): array
    {
        [$prevFrom, $prevTo] = $this->previousPeriod($from, $to);

        return [
            'current' => $this->profitAndLoss($from, $to, $branchId),
            'previous' => $this->profitAndLoss($prevFrom, $prevTo, $branchId),
            'previous_from' => $prevFrom,
            'previous_to' => $prevTo,
        ];
    }

    /**
     * Direct-method cash flow summary: every movement on cash/bank/M-Pesa accounts, classified by
     * the other side of the journal entry. Transfers between cash accounts net to zero and are left out.
     */
    public function cashFlow(string $from, string $to): array
    {
        $cashIds = Account::query()->where('is_cash_account', true)->pluck('id')->all();
        $opening = $this->cashBalance($cashIds, Carbon::parse($from)->subDay()->toDateString());
        $closing = $this->cashBalance($cashIds, $to);

        $entryIds = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->whereIn('e.status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED])
            ->whereDate('e.entry_date', '>=', $from)
            ->whereDate('e.entry_date', '<=', $to)
            ->whereIn('l.account_id', $cashIds ?: [0])
            ->distinct()
            ->pluck('l.journal_entry_id');

        $byAccount = [];

        foreach ($entryIds->chunk(500) as $chunk) {
            $lines = DB::table('journal_entry_lines')->whereIn('journal_entry_id', $chunk->all())->get(['journal_entry_id', 'account_id', 'debit', 'credit']);

            foreach ($lines->groupBy('journal_entry_id') as $entryLines) {
                $cashNet = $entryLines->whereIn('account_id', $cashIds)->sum(fn ($l) => (float) $l->debit - (float) $l->credit);

                if (Money::round($cashNet) == 0.0) {
                    continue; // transfer between cash accounts
                }

                foreach ($entryLines->whereNotIn('account_id', $cashIds) as $line) {
                    $byAccount[$line->account_id] = ($byAccount[$line->account_id] ?? 0) + (float) $line->credit - (float) $line->debit;
                }
            }
        }

        $sections = ['operating' => [], 'investing' => [], 'financing' => []];
        $accounts = Account::query()->whereIn('id', array_keys($byAccount))->orderBy('code')->get();

        foreach ($accounts as $account) {
            $amount = Money::round($byAccount[$account->id]);

            if ($amount == 0.0) {
                continue;
            }

            $section = match (true) {
                $account->subtype === 'fixed_asset' => 'investing',
                in_array($account->subtype, ['long_term_liability', 'equity'], true), $account->type === 'equity' => 'financing',
                default => 'operating',
            };

            $sections[$section][] = ['account_id' => $account->id, 'code' => $account->code, 'name' => $account->name, 'amount' => $amount];
        }

        $sum = fn (array $rows) => Money::round(array_sum(array_column($rows, 'amount')));
        $net = Money::round($sum($sections['operating']) + $sum($sections['investing']) + $sum($sections['financing']));

        return [
            'from' => $from,
            'to' => $to,
            'sections' => $sections,
            'net_operating' => $sum($sections['operating']),
            'net_investing' => $sum($sections['investing']),
            'net_financing' => $sum($sections['financing']),
            'net_change' => $net,
            'opening_cash' => $opening,
            'closing_cash' => $closing,
            'reconciles' => Money::equals($opening + $net, $closing),
        ];
    }

    /** @param list<int> $accountIds */
    protected function cashBalance(array $accountIds, string $asOf): float
    {
        if ($accountIds === []) {
            return 0.0;
        }

        $row = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->whereIn('e.status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED])
            ->whereDate('e.entry_date', '<=', $asOf)
            ->whereIn('l.account_id', $accountIds)
            ->selectRaw('COALESCE(SUM(l.debit), 0) as debit, COALESCE(SUM(l.credit), 0) as credit')
            ->first();

        return Money::round((float) $row->debit - (float) $row->credit);
    }

    /**
     * Every posted journal line in a period (all accounts or one), for the general ledger export.
     *
     * @return list<array<string, mixed>>
     */
    public function journalLines(string $from, string $to, ?int $accountId = null): array
    {
        return DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->whereIn('e.status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED])
            ->whereDate('e.entry_date', '>=', $from)
            ->whereDate('e.entry_date', '<=', $to)
            ->when($accountId, fn ($q) => $q->where('l.account_id', $accountId))
            ->orderBy('e.entry_date')->orderBy('e.id')->orderBy('l.line_no')
            ->get(['e.entry_date', 'e.number', 'e.reference', 'e.description as entry_description', 'e.status', 'a.code', 'a.name as account_name', 'l.description', 'l.debit', 'l.credit', 'l.party_type', 'l.party_id'])
            ->map(fn ($r) => [
                'date' => Carbon::parse($r->entry_date)->toDateString(),
                'number' => $r->number,
                'reference' => $r->reference,
                'account_code' => $r->code,
                'account_name' => $r->account_name,
                'description' => $r->description ?: $r->entry_description,
                'party' => $r->party_type ? "{$r->party_type}#{$r->party_id}" : null,
                'debit' => (float) $r->debit,
                'credit' => (float) $r->credit,
                'status' => $r->status,
            ])
            ->all();
    }

    /**
     * Ledger-based aged receivables / payables as at a date. Charges are aged by journal date;
     * payments and credits are applied to the oldest charges first (FIFO).
     *
     * @param 'receivable'|'payable' $kind
     */
    public function aging(string $kind, string $asOf): array
    {
        $receivable = $kind === 'receivable';
        $keys = $receivable ? ['accounts_receivable', 'customer_deposits'] : ['accounts_payable'];
        $partyType = $receivable ? 'customer' : 'supplier';
        $buckets = ['current' => '0-30 days', 'days_31_60' => '31-60 days', 'days_61_90' => '61-90 days', 'over_90' => 'Over 90 days'];

        $lines = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->whereIn('e.status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED])
            ->whereDate('e.entry_date', '<=', $asOf)
            ->whereIn('a.system_key', $keys)
            ->orderBy('e.entry_date')->orderBy('e.id')
            ->get(['l.party_type', 'l.party_id', 'e.entry_date', 'l.debit', 'l.credit']);

        $asOfDate = Carbon::parse($asOf)->startOfDay();
        $rows = [];

        foreach ($lines->groupBy(fn ($l) => ($l->party_type ?? '') . ':' . ($l->party_id ?? '')) as $key => $partyLines) {
            $open = [];   // [date, amount] charges still outstanding
            $credit = 0.0; // unapplied payments / credits

            foreach ($partyLines as $line) {
                $amount = Money::round($receivable ? (float) $line->debit - (float) $line->credit : (float) $line->credit - (float) $line->debit);

                if ($amount > 0) {
                    // apply any unapplied credit first
                    $applied = min($credit, $amount);
                    $credit = Money::round($credit - $applied);
                    $amount = Money::round($amount - $applied);

                    if ($amount > 0) {
                        $open[] = [$line->entry_date, $amount];
                    }

                    continue;
                }

                $payment = -$amount;

                while ($payment > 0 && $open !== []) {
                    $take = min($payment, $open[0][1]);
                    $open[0][1] = Money::round($open[0][1] - $take);
                    $payment = Money::round($payment - $take);

                    if ($open[0][1] <= 0) {
                        array_shift($open);
                    }
                }

                $credit = Money::round($credit + $payment);
            }

            $row = array_fill_keys(array_keys($buckets), 0.0);

            foreach ($open as [$date, $amount]) {
                $days = (int) Carbon::parse($date)->startOfDay()->diffInDays($asOfDate);
                $bucket = match (true) {
                    $days <= 30 => 'current',
                    $days <= 60 => 'days_31_60',
                    $days <= 90 => 'days_61_90',
                    default => 'over_90',
                };
                $row[$bucket] = Money::round($row[$bucket] + $amount);
            }

            $row['unapplied_credit'] = Money::round(-$credit);
            $row['total'] = Money::round(array_sum($row));

            if ($row['total'] == 0.0 && $row['unapplied_credit'] == 0.0) {
                continue;
            }

            [$type, $id] = explode(':', $key);
            $rows[] = ['party_type' => $type ?: null, 'party_id' => $id !== '' ? (int) $id : null] + $row;
        }

        $names = $this->partyNames($partyType, array_filter(array_column($rows, 'party_id')));

        foreach ($rows as &$row) {
            $row['name'] = $row['party_id'] && $row['party_type'] === $partyType
                ? ($names[$row['party_id']]['name'] ?? "#{$row['party_id']}")
                : ($row['party_type'] ? ucfirst($row['party_type']) . " #{$row['party_id']}" : 'Unassigned (no party on the ledger line)');
            $row['code'] = $row['party_type'] === $partyType ? ($names[$row['party_id']]['code'] ?? null) : null;
        }
        unset($row);

        usort($rows, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        $totals = [];

        foreach (array_merge(array_keys($buckets), ['unapplied_credit', 'total']) as $column) {
            $totals[$column] = Money::round(array_sum(array_column($rows, $column)));
        }

        $controlBalance = Money::round(Account::query()->whereIn('system_key', $keys)->get()
            ->sum(fn (Account $a) => $a->isDebitNormal() === $receivable ? $a->balance(null, $asOf) : -$a->balance(null, $asOf)));

        return [
            'kind' => $kind,
            'as_of' => $asOf,
            'buckets' => $buckets,
            'rows' => $rows,
            'totals' => $totals,
            'control_balance' => $controlBalance,
            'reconciles' => Money::equals($totals['total'], $controlBalance),
        ];
    }

    /** @return array<int, array{name: string, code: ?string}> */
    protected function partyNames(string $type, array $ids): array
    {
        $class = \Illuminate\Database\Eloquent\Relations\Relation::getMorphedModel($type);

        if (! $ids || ! $class || ! class_exists($class)) {
            return [];
        }

        $query = $class::query();

        if (method_exists($class, 'bootSoftDeletes')) {
            $query->withTrashed();
        }

        return $query->whereIn('id', $ids)->get(['id', 'name', 'code'])
            ->mapWithKeys(fn ($p) => [$p->id => ['name' => $p->name, 'code' => $p->code]])
            ->all();
    }

    /** First day of the financial year containing $date (configurable start month). */
    public function financialYearStart(?Carbon $date = null): Carbon
    {
        $date ??= now();
        $startMonth = (int) $this->settings->get('finance.fiscal_year_start_month', 1);
        $start = $date->copy()->month($startMonth)->startOfMonth();

        return $start->gt($date) ? $start->subYear() : $start;
    }
}
