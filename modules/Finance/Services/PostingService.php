<?php

namespace Modules\Finance\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\DocumentNumber;
use Modules\Core\Services\Settings;
use Modules\Core\Support\Money;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Models\Account;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\JournalEntryLine;

/**
 * The only way entries reach the general ledger.
 *
 * Guarantees: every entry balances to the cent, uses active postable accounts,
 * respects the books lock date, and is immutable once posted (corrections are
 * made with reversing entries).
 *
 * Line format:
 *   ['account' => 'cash_on_hand' | Account | int, 'debit' => 100.0, 'credit' => 0,
 *    'description' => '...', 'party' => Model|null, 'branch_id' => int|null]
 */
class PostingService
{
    public function __construct(protected Ledger $ledger, protected Settings $settings)
    {
    }

    /**
     * @param array<int, array<string, mixed>> $lines
     */
    public function post(
        \DateTimeInterface|string $date,
        string $description,
        array $lines,
        ?Model $source = null,
        ?string $reference = null,
        ?int $branchId = null,
        bool $isManual = false,
        ?string $notes = null,
        ?int $reversalOfId = null,
    ): JournalEntry {
        $date = Carbon::parse($date)->startOfDay();
        $prepared = $this->prepareLines($lines);

        $this->assertPeriodOpen($date);

        $totalDebit = Money::round(array_sum(array_column($prepared, 'debit')));
        $totalCredit = Money::round(array_sum(array_column($prepared, 'credit')));

        if (! Money::equals($totalDebit, $totalCredit)) {
            throw new AccountingException(sprintf(
                'Journal entry "%s" does not balance: debits %s, credits %s.',
                $description, number_format($totalDebit, 2), number_format($totalCredit, 2),
            ));
        }

        if ($totalDebit <= 0) {
            throw new AccountingException("Journal entry \"{$description}\" has no amounts.");
        }

        return DB::transaction(function () use ($date, $description, $prepared, $source, $reference, $branchId, $isManual, $notes, $totalDebit, $totalCredit, $reversalOfId) {
            $entry = JournalEntry::create([
                'number' => DocumentNumber::next('JE', $date),
                'entry_date' => $date->toDateString(),
                'description' => mb_substr($description, 0, 255),
                'reference' => $reference,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'status' => JournalEntry::STATUS_POSTED,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'branch_id' => $branchId,
                'is_manual' => $isManual,
                'notes' => $notes,
                'reversal_of_id' => $reversalOfId,
                'created_by' => auth()->id(),
                'posted_by' => auth()->id(),
                'posted_at' => now(),
            ]);

            foreach ($prepared as $index => $line) {
                $entry->lines()->create($line + ['line_no' => $index + 1, 'branch_id' => $line['branch_id'] ?? $branchId]);
            }

            return $entry->load('lines');
        });
    }

    /**
     * Create a reversing entry (debits and credits swapped) and mark the original as reversed.
     */
    public function reverse(JournalEntry $entry, \DateTimeInterface|string|null $date = null, ?string $reason = null): JournalEntry
    {
        if (! $entry->canBeReversed()) {
            throw new AccountingException("Journal entry {$entry->number} cannot be reversed (already reversed or itself a reversal).");
        }

        $date = $date ? Carbon::parse($date) : now();

        if ($date->lt($entry->entry_date)) {
            $date = Carbon::parse($entry->entry_date);
        }

        return DB::transaction(function () use ($entry, $date, $reason) {
            $lines = $entry->lines->map(fn (JournalEntryLine $line) => [
                'account' => $line->account_id,
                'debit' => (float) $line->credit,
                'credit' => (float) $line->debit,
                'description' => 'Reversal: ' . ($line->description ?? $entry->description),
                'party_type' => $line->party_type,
                'party_id' => $line->party_id,
                'branch_id' => $line->branch_id,
            ])->all();

            $reversal = $this->post(
                date: $date,
                description: "Reversal of {$entry->number}: {$entry->description}",
                lines: $lines,
                source: $entry->source,
                reference: $entry->reference,
                branchId: $entry->branch_id,
                isManual: $entry->is_manual,
                notes: $reason,
                reversalOfId: $entry->id,
            );

            $entry->forceFill(['status' => JournalEntry::STATUS_REVERSED, 'reversed_by_id' => $reversal->id])->save();

            return $reversal;
        });
    }

    /**
     * Reverse every live entry produced by a document (used when voiding documents).
     */
    public function reverseForSource(Model $source, ?string $reason = null, \DateTimeInterface|string|null $date = null): void
    {
        JournalEntry::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->where('status', JournalEntry::STATUS_POSTED)
            ->whereNull('reversal_of_id')
            ->get()
            ->each(fn (JournalEntry $entry) => $this->reverse($entry, $date, $reason));
    }

    public function assertPeriodOpen(\DateTimeInterface $date): void
    {
        $lockedUntil = $this->settings->booksLockedUntil();

        if ($lockedUntil && Carbon::parse($date)->lte(Carbon::parse($lockedUntil)->endOfDay())) {
            throw new AccountingException(sprintf(
                'The books are closed up to %s. Post this transaction in an open period or ask the accountant to reopen the period.',
                Carbon::parse($lockedUntil)->format('d M Y'),
            ));
        }
    }

    /**
     * @param array<int, array<string, mixed>> $lines
     * @return array<int, array<string, mixed>>
     */
    protected function prepareLines(array $lines): array
    {
        $prepared = [];

        foreach ($lines as $line) {
            $debit = Money::round($line['debit'] ?? 0);
            $credit = Money::round($line['credit'] ?? 0);

            if ($debit < 0 || $credit < 0) {
                // A negative debit is a credit (and vice versa); normalise it.
                [$debit, $credit] = [max($debit, 0) + max(-$credit, 0), max($credit, 0) + max(-$debit, 0)];
            }

            if ($debit == 0.0 && $credit == 0.0) {
                continue;
            }

            if ($debit > 0 && $credit > 0) {
                $net = Money::round($debit - $credit);
                [$debit, $credit] = $net >= 0 ? [$net, 0.0] : [0.0, -$net];
            }

            $account = $this->resolveAccount($line['account'] ?? null);

            $party = $line['party'] ?? null;

            $prepared[] = [
                'account_id' => $account->id,
                'description' => isset($line['description']) ? mb_substr((string) $line['description'], 0, 255) : null,
                'debit' => $debit,
                'credit' => $credit,
                'party_type' => $party instanceof Model ? $party->getMorphClass() : ($line['party_type'] ?? null),
                'party_id' => $party instanceof Model ? $party->getKey() : ($line['party_id'] ?? null),
                'branch_id' => $line['branch_id'] ?? null,
                'cost_center' => $line['cost_center'] ?? null,
            ];
        }

        if (count($prepared) < 2) {
            throw new AccountingException('A journal entry needs at least two lines with amounts.');
        }

        return $prepared;
    }

    protected function resolveAccount(mixed $account): Account
    {
        $resolved = match (true) {
            $account instanceof Account => $account,
            is_int($account) => Account::find($account),
            is_string($account) && ctype_digit($account) => Account::find((int) $account),
            is_string($account) && $account !== '' => $this->ledger->account($account),
            default => null,
        };

        if (! $resolved) {
            throw new AccountingException('Journal line references an unknown account.');
        }

        if (! $resolved->is_postable) {
            throw new AccountingException("Account {$resolved->code} {$resolved->name} is a header account; post to one of its sub-accounts.");
        }

        if (! $resolved->is_active) {
            throw new AccountingException("Account {$resolved->code} {$resolved->name} is inactive.");
        }

        return $resolved;
    }
}
