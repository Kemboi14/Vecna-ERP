<?php

namespace Modules\Finance\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Support\Money;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Models\Account;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\JournalEntryLine;
use Modules\Finance\Models\Transaction;
use Modules\Finance\Support\Csv;

/**
 * Bank and M-Pesa statement reconciliation.
 *
 * Statement lines (transactions table) are imported from the bank's / Safaricom's CSV and
 * matched one-to-one with the ledger lines that recorded the same money movement on that
 * cash account. Statement money in = ledger debit; money out = ledger credit.
 */
class BankReconciliationService
{
    /** Accepted CSV header spellings per field (normalised to lower case). */
    public const HEADERS = [
        'date' => ['date', 'transaction date', 'trans date', 'value date', 'posting date', 'completion time', 'txn date'],
        'description' => ['description', 'details', 'narration', 'particulars', 'transaction details', 'narrative'],
        'reference' => ['reference', 'ref', 'receipt no.', 'receipt no', 'receipt', 'cheque no', 'cheque number', 'transaction id', 'ref no'],
        'money_in' => ['money in', 'credit', 'credits', 'paid in', 'deposit', 'deposits', 'in', 'credit amount'],
        'money_out' => ['money out', 'debit', 'debits', 'withdrawn', 'withdrawal', 'withdrawals', 'out', 'debit amount'],
        'balance' => ['balance', 'running balance', 'closing balance', 'book balance'],
    ];

    public function __construct(protected PostingService $posting, protected AuditService $audit)
    {
    }

    /**
     * Import statement lines from CSV text. Duplicate lines (same date, reference, description and
     * amounts on the same account) are skipped so a statement can be re-imported safely.
     *
     * @return array{imported: int, skipped: int, errors: list<string>}
     */
    public function import(Account $account, string $csv, string $dateFormat = 'auto'): array
    {
        $this->assertCashAccount($account);

        $rows = Csv::parse($csv);

        if ($rows === []) {
            throw new AccountingException('The statement file is empty.');
        }

        $map = $this->mapHeaders(array_keys($rows[0]));

        foreach (['date', 'description'] as $required) {
            if (! isset($map[$required])) {
                throw new AccountingException("The statement has no \"{$required}\" column. Expected columns: date, description, reference, money in, money out.");
            }
        }

        if (! isset($map['money_in']) && ! isset($map['money_out'])) {
            throw new AccountingException('The statement needs "money in" and/or "money out" columns.');
        }

        $imported = $skipped = 0;
        $errors = [];

        DB::transaction(function () use ($rows, $map, $account, $dateFormat, &$imported, &$skipped, &$errors) {
            foreach ($rows as $i => $row) {
                $lineNo = $i + 2; // header is line 1

                try {
                    $date = $this->parseDate($row[$map['date']] ?? '', $dateFormat);
                } catch (\Throwable) {
                    $errors[] = "Line {$lineNo}: unreadable date \"" . ($row[$map['date']] ?? '') . '"';

                    continue;
                }

                $in = isset($map['money_in']) ? $this->parseAmount($row[$map['money_in']] ?? '') : 0.0;
                $out = isset($map['money_out']) ? $this->parseAmount($row[$map['money_out']] ?? '') : 0.0;

                // Some statements show withdrawals as negative numbers in a single column.
                if ($in < 0) {
                    [$in, $out] = [0.0, Money::round($out - $in)];
                }

                if ($out < 0) {
                    $out = -$out;
                }

                if ($in == 0.0 && $out == 0.0) {
                    $skipped++;

                    continue;
                }

                $attributes = [
                    'account_id' => $account->id,
                    'transaction_date' => $date,
                    'description' => mb_substr($row[$map['description']] ?: '(no description)', 0, 255),
                    'reference' => isset($map['reference']) && $row[$map['reference']] !== '' ? mb_substr($row[$map['reference']], 0, 255) : null,
                    'money_in' => $in,
                    'money_out' => $out,
                ];

                $duplicate = Transaction::query()
                    ->where('account_id', $account->id)
                    ->whereDate('transaction_date', $date)
                    ->where('description', $attributes['description'])
                    ->where('reference', $attributes['reference'])
                    ->where('money_in', $in)
                    ->where('money_out', $out)
                    ->exists();

                if ($duplicate) {
                    $skipped++;

                    continue;
                }

                $balance = isset($map['balance']) && ($row[$map['balance']] ?? '') !== '' ? $this->parseAmount($row[$map['balance']]) : null;

                Transaction::create($attributes + ['running_balance' => $balance, 'source' => 'import', 'status' => Transaction::STATUS_UNRECONCILED]);
                $imported++;
            }
        });

        return ['imported' => $imported, 'skipped' => $skipped, 'errors' => $errors];
    }

    /** Ledger lines on the cash account not yet matched to a statement line. */
    public function unreconciledLines(Account $account, ?string $asOf = null): Builder
    {
        return JournalEntryLine::query()
            ->with('journalEntry')
            ->where('account_id', $account->id)
            ->whereHas('journalEntry', function (Builder $q) use ($asOf) {
                $q->whereIn('status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED]);
                $asOf && $q->whereDate('entry_date', '<=', $asOf);
            })
            ->whereNotIn('id', Transaction::query()->whereNotNull('journal_entry_line_id')->select('journal_entry_line_id'));
    }

    /**
     * Candidate ledger lines for a statement line: same account, same amount and direction,
     * within ±$days of the statement date; closest date (and matching reference) first.
     *
     * @return Collection<int, JournalEntryLine>
     */
    public function suggestMatches(Transaction $transaction, int $days = 7): Collection
    {
        $amount = $transaction->amount();
        $date = Carbon::parse($transaction->transaction_date);

        $candidates = $this->unreconciledLines($transaction->account)
            ->where($amount >= 0 ? 'debit' : 'credit', abs($amount))
            ->whereHas('journalEntry', fn (Builder $q) => $q
                ->whereDate('entry_date', '>=', $date->copy()->subDays($days)->toDateString())
                ->whereDate('entry_date', '<=', $date->copy()->addDays($days)->toDateString()))
            ->get();

        $reference = strtolower((string) $transaction->reference);

        return $candidates->sortBy(function (JournalEntryLine $line) use ($date, $reference) {
            $refMatch = $reference !== '' && (
                str_contains(strtolower((string) $line->journalEntry->reference), $reference)
                || str_contains(strtolower((string) $line->journalEntry->description), $reference)
            );

            return ($refMatch ? 0 : 1000) + abs($date->diffInDays($line->journalEntry->entry_date));
        })->values();
    }

    public function match(Transaction $transaction, JournalEntryLine $line): Transaction
    {
        if ($transaction->status === Transaction::STATUS_RECONCILED) {
            throw new AccountingException('This statement line is already reconciled.');
        }

        if ($line->account_id !== $transaction->account_id) {
            throw new AccountingException('The ledger line is on a different account from the statement.');
        }

        if (! in_array($line->journalEntry->status, [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED], true)) {
            throw new AccountingException('Only posted ledger lines can be reconciled.');
        }

        if (! Money::equals($line->amount(), $transaction->amount())) {
            throw new AccountingException(sprintf(
                'Amounts differ: statement %s, ledger %s.',
                number_format($transaction->amount(), 2), number_format($line->amount(), 2),
            ));
        }

        if (Transaction::query()->where('journal_entry_line_id', $line->id)->exists()) {
            throw new AccountingException("Ledger line of {$line->journalEntry->number} is already matched to another statement line.");
        }

        $transaction->forceFill([
            'journal_entry_line_id' => $line->id,
            'status' => Transaction::STATUS_RECONCILED,
            'reconciled_at' => now(),
            'reconciled_by' => auth()->id(),
        ])->save();

        return $transaction;
    }

    /** Undo a match (or an "ignored" flag) so the line can be matched again. */
    public function unmatch(Transaction $transaction): Transaction
    {
        $transaction->forceFill([
            'journal_entry_line_id' => null,
            'status' => Transaction::STATUS_UNRECONCILED,
            'reconciled_at' => null,
            'reconciled_by' => null,
        ])->save();

        return $transaction;
    }

    /** Mark a statement line as not needing a ledger entry (e.g. a bank error reversed the same day). */
    public function ignore(Transaction $transaction): Transaction
    {
        if ($transaction->status === Transaction::STATUS_RECONCILED) {
            throw new AccountingException('Unmatch the statement line before ignoring it.');
        }

        $transaction->forceFill(['status' => Transaction::STATUS_IGNORED, 'reconciled_at' => now(), 'reconciled_by' => auth()->id()])->save();

        return $transaction;
    }

    /**
     * Post a ledger entry for a statement line the books do not have yet (bank charges, interest,
     * M-Pesa fees...) against $counterAccount and match it immediately.
     */
    public function createEntryFor(Transaction $transaction, int|Account $counterAccount, ?string $description = null): Transaction
    {
        if ($transaction->status !== Transaction::STATUS_UNRECONCILED) {
            throw new AccountingException('Only unreconciled statement lines can be posted.');
        }

        $counter = $counterAccount instanceof Account ? $counterAccount : Account::query()->findOrFail($counterAccount);

        if ($counter->id === $transaction->account_id) {
            throw new AccountingException('Choose a different account from the bank account itself.');
        }

        return DB::transaction(function () use ($transaction, $counter, $description) {
            $amount = $transaction->amount();
            $abs = abs($amount);
            $description = $description ?: $transaction->description;

            $entry = $this->posting->post(
                date: $transaction->transaction_date,
                description: $description,
                lines: [
                    ['account' => $transaction->account_id, 'debit' => $amount > 0 ? $abs : 0, 'credit' => $amount < 0 ? $abs : 0, 'description' => $description],
                    ['account' => $counter, 'debit' => $amount < 0 ? $abs : 0, 'credit' => $amount > 0 ? $abs : 0, 'description' => $description],
                ],
                reference: $transaction->reference,
                isManual: true,
                notes: 'Posted from bank statement line #' . $transaction->id,
            );

            $line = $entry->lines->firstWhere('account_id', $transaction->account_id);

            return $this->match($transaction, $line);
        });
    }

    /**
     * Match every statement line that has exactly one candidate with the same amount within the window.
     *
     * @return int number of lines matched
     */
    public function autoMatch(Account $account, int $days = 3): int
    {
        $matched = 0;

        $transactions = Transaction::query()->unreconciled()->where('account_id', $account->id)->orderBy('transaction_date')->get();

        foreach ($transactions as $transaction) {
            $candidates = $this->suggestMatches($transaction, $days);

            $reference = strtolower((string) $transaction->reference);
            $byReference = $reference === '' ? collect() : $candidates->filter(fn (JournalEntryLine $l) => str_contains(strtolower((string) $l->journalEntry->reference), $reference));

            $pick = match (true) {
                $byReference->count() === 1 => $byReference->first(),
                $candidates->count() === 1 => $candidates->first(),
                default => null,
            };

            if ($pick) {
                $this->match($transaction, $pick);
                $matched++;
            }
        }

        return $matched;
    }

    /**
     * Reconciliation summary for a cash account as at a date.
     *
     * Adjusted statement balance = statement balance + ledger receipts not yet on the statement
     * - ledger payments not yet on the statement; it should equal the ledger balance once
     * every statement line is matched or posted.
     */
    public function summary(Account $account, ?string $asOf = null): array
    {
        $asOf ??= today()->toDateString();
        $ledgerBalance = $account->balance(null, $asOf);

        $statementLines = Transaction::query()->where('account_id', $account->id)->whereDate('transaction_date', '<=', $asOf);
        $lastWithBalance = (clone $statementLines)->whereNotNull('running_balance')->orderByDesc('transaction_date')->orderByDesc('id')->first();

        $statementBalance = $lastWithBalance
            ? Money::round((float) $lastWithBalance->running_balance
                + (float) (clone $statementLines)->where(fn ($q) => $q->whereDate('transaction_date', '>', $lastWithBalance->transaction_date)->orWhere(fn ($q) => $q->whereDate('transaction_date', $lastWithBalance->transaction_date)->where('id', '>', $lastWithBalance->id)))->sum(DB::raw('money_in - money_out')))
            : Money::round((float) (clone $statementLines)->sum(DB::raw('money_in - money_out')));

        $unreconciledStatement = (clone $statementLines)->where('status', Transaction::STATUS_UNRECONCILED)->orderBy('transaction_date')->get();
        $unreconciledLedger = $this->unreconciledLines($account, $asOf)->get()
            ->filter(fn (JournalEntryLine $l) => ! $l->journalEntry->entry_date->gt(Carbon::parse($asOf)))
            ->sortBy(fn (JournalEntryLine $l) => $l->journalEntry->entry_date)
            ->values();

        $ledgerIn = Money::round($unreconciledLedger->sum(fn ($l) => max($l->amount(), 0)));
        $ledgerOut = Money::round($unreconciledLedger->sum(fn ($l) => max(-$l->amount(), 0)));
        $statementUnmatched = Money::round($unreconciledStatement->sum(fn (Transaction $t) => $t->amount()));

        $adjusted = Money::round($statementBalance + $ledgerIn - $ledgerOut - $statementUnmatched);

        return [
            'account' => $account,
            'as_of' => $asOf,
            'ledger_balance' => $ledgerBalance,
            'statement_balance' => $statementBalance,
            'statement_has_balances' => (bool) $lastWithBalance,
            'unreconciled_statement' => $unreconciledStatement,
            'unreconciled_statement_total' => $statementUnmatched,
            'unreconciled_ledger' => $unreconciledLedger,
            'deposits_in_transit' => $ledgerIn,
            'outstanding_payments' => $ledgerOut,
            'adjusted_statement_balance' => $adjusted,
            'difference' => Money::round($ledgerBalance - $adjusted),
            'difference_raw' => Money::round($ledgerBalance - $statementBalance),
            'reconciled' => Money::equals($ledgerBalance, $adjusted),
        ];
    }

    protected function assertCashAccount(Account $account): void
    {
        if (! $account->is_cash_account) {
            throw new AccountingException("{$account->name} is not a bank, cash or M-Pesa account.");
        }
    }

    /** @param list<string> $headers @return array<string, string> field => actual header */
    protected function mapHeaders(array $headers): array
    {
        $map = [];

        foreach (self::HEADERS as $field => $aliases) {
            foreach ($headers as $header) {
                if (in_array($header, $aliases, true)) {
                    $map[$field] = $header;

                    break;
                }
            }
        }

        return $map;
    }

    protected function parseDate(string $value, string $format): string
    {
        $value = trim($value);

        if ($value === '') {
            throw new \InvalidArgumentException('empty');
        }

        if ($format !== 'auto') {
            return Carbon::createFromFormat($format, $value)->toDateString();
        }

        // Kenyan statements use day-first dates; ISO dates are also accepted.
        foreach (['Y-m-d', 'Y-m-d H:i:s', 'd/m/Y', 'd/m/Y H:i', 'd/m/Y H:i:s', 'd-m-Y', 'd.m.Y', 'd M Y', 'd-M-Y', 'd/m/y'] as $candidate) {
            $parsed = \DateTime::createFromFormat('!' . $candidate, $value);

            if ($parsed && $parsed->format($candidate) === $value) {
                return $parsed->format('Y-m-d');
            }
        }

        return Carbon::parse($value)->toDateString();
    }

    protected function parseAmount(string $value): float
    {
        $value = trim(str_replace([',', 'KES', 'Ksh', 'KSh', ' '], '', $value));

        if ($value === '' || $value === '-') {
            return 0.0;
        }

        $negative = str_starts_with($value, '(') && str_ends_with($value, ')');
        $number = (float) trim($value, '()');

        return Money::round($negative ? -$number : $number);
    }
}
