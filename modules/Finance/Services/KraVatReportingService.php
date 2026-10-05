<?php

namespace Modules\Finance\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\Settings;
use Modules\Core\Support\Money;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Models\Expense;
use Modules\Finance\Models\VatReturn;
use Modules\Finance\Models\VatTransaction;

/**
 * Monthly KRA VAT3 return figures and iTax schedules, computed from the VAT register
 * (vat_transactions). Pure data methods: the Filament pages only render what is returned here.
 *
 * Return layout:
 *   Output VAT: standard-rated sales (taxable value + VAT), zero-rated sales, exempt sales.
 *   Input VAT:  standard-rated purchases (taxable value + VAT); zero-rated/exempt purchases shown for information.
 *   Net = output VAT - input VAT - credit brought forward. Positive = payable, negative = credit carried forward.
 */
class KraVatReportingService
{
    public const SCHEDULE_HEADERS = [
        'sales' => [
            'PIN of Purchaser', 'Name of Purchaser', 'ETR/Invoice Date', 'Invoice Number',
            'Description of Goods/Services', 'Taxable Value (Ksh)', 'Amount of VAT (Ksh)',
        ],
        'purchases' => [
            'PIN of Supplier', 'Name of Supplier', 'ETR/Invoice Date', 'Invoice Number',
            'Description of Goods/Services', 'Taxable Value (Ksh)', 'Amount of VAT (Ksh)',
        ],
    ];

    /** Document types by morph alias, used for schedule descriptions. */
    protected const SOURCE_LABELS = [
        'invoice' => 'Sales invoice',
        'pos_sale' => 'POS sale',
        'credit_note' => 'Credit note',
        'bill' => 'Supplier bill',
        'expense' => 'Expense',
        'journal_entry' => 'Journal entry',
    ];

    public function __construct(protected Settings $settings, protected AuditService $audit)
    {
    }

    public static function assertPeriod(string $period): void
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            throw new AccountingException("\"{$period}\" is not a VAT period. Use the format YYYY-MM.");
        }
    }

    public static function periodStart(string $period): Carbon
    {
        self::assertPeriod($period);

        return Carbon::createFromFormat('Y-m-d', $period . '-01')->startOfDay();
    }

    public static function previousPeriod(string $period): string
    {
        return self::periodStart($period)->subMonthNoOverflow()->format('Y-m');
    }

    public static function periodLabel(string $period): string
    {
        return self::periodStart($period)->format('F Y');
    }

    /** VAT register rows of a period, optionally one direction (output | input). */
    public function register(string $period, ?string $direction = null): Builder
    {
        self::assertPeriod($period);

        return VatTransaction::query()
            ->forPeriod($period)
            ->when($direction, fn (Builder $q) => $q->where('direction', $direction))
            ->orderBy('document_date')
            ->orderBy('id');
    }

    /**
     * VAT3 summary for a period.
     *
     * @return array<string, mixed>
     */
    public function vatReturn(string $period): array
    {
        self::assertPeriod($period);

        $totals = VatTransaction::query()
            ->forPeriod($period)
            ->groupBy('direction', 'tax_category')
            ->select('direction', 'tax_category', DB::raw('SUM(taxable_amount) as taxable'), DB::raw('SUM(vat_amount) as vat'), DB::raw('COUNT(*) as rows_count'))
            ->get();

        $figure = function (string $direction, string $category) use ($totals): array {
            $row = $totals->first(fn ($t) => $t->direction === $direction && $t->tax_category === $category);

            return [
                'taxable' => Money::round($row->taxable ?? 0),
                'vat' => Money::round($row->vat ?? 0),
                'count' => (int) ($row->rows_count ?? 0),
            ];
        };

        $output = [
            'standard' => $figure(VatTransaction::OUTPUT, VatCalculationService::STANDARD),
            'zero_rated' => $figure(VatTransaction::OUTPUT, VatCalculationService::ZERO_RATED),
            'exempt' => $figure(VatTransaction::OUTPUT, VatCalculationService::EXEMPT),
        ];

        $input = [
            'standard' => $figure(VatTransaction::INPUT, VatCalculationService::STANDARD),
            'zero_rated' => $figure(VatTransaction::INPUT, VatCalculationService::ZERO_RATED),
            'exempt' => $figure(VatTransaction::INPUT, VatCalculationService::EXEMPT),
        ];

        // Only VAT charged at the standard rate exists as output VAT / claimable input VAT.
        $outputVat = $output['standard']['vat'];
        $inputVat = $input['standard']['vat'];
        $creditBf = $this->creditBroughtForward($period);
        $net = Money::round($outputVat - $inputVat - $creditBf);

        $filed = VatReturn::query()->where('period', $period)->first();
        $due = $this->dueDate($period);

        return [
            'period' => $period,
            'period_label' => self::periodLabel($period),
            'from' => self::periodStart($period)->toDateString(),
            'to' => self::periodStart($period)->endOfMonth()->toDateString(),
            'taxpayer_pin' => $this->settings->get('company.kra_pin'),
            'taxpayer_name' => $this->settings->companyName(),
            'output' => $output,
            'input' => $input,
            'total_sales' => Money::round($output['standard']['taxable'] + $output['zero_rated']['taxable'] + $output['exempt']['taxable']),
            'total_purchases' => Money::round($input['standard']['taxable'] + $input['zero_rated']['taxable'] + $input['exempt']['taxable']),
            'output_vat' => $outputVat,
            'input_vat' => $inputVat,
            'credit_brought_forward' => $creditBf,
            'net_vat' => $net,
            'vat_payable' => max($net, 0.0),
            'credit_carried_forward' => $net < 0 ? -$net : 0.0,
            'due_date' => $due['date'],
            'due_date_warning' => $due['warning'],
            'is_overdue' => ! $filed && $net > 0 && today()->gt(Carbon::parse($due['date'])),
            'status' => $filed ? 'filed' : 'open',
            'filed_reference' => $filed?->filed_reference,
            'filed_on' => $filed?->filed_on?->toDateString(),
            'warnings' => $this->warnings($period, $filed),
        ];
    }

    /**
     * Credit carried forward from the previous period: the filed figure when that return
     * was filed, otherwise the computed figure (recursively, back to the first VAT period).
     */
    public function creditBroughtForward(string $period): float
    {
        $previous = self::previousPeriod($period);

        $filed = VatReturn::query()->where('period', $previous)->first();

        if ($filed) {
            return Money::round($filed->credit_carried_forward);
        }

        $earliest = collect([
            VatTransaction::query()->min('period'),
            VatReturn::query()->min('period'),
        ])->filter()->min();

        if (! $earliest || $previous < $earliest) {
            return 0.0;
        }

        return (float) $this->vatReturn($previous)['credit_carried_forward'];
    }

    /**
     * Returns are due on the 20th of the following month. When the 20th is a weekend the
     * deadline does not move: iTax expects the return by then, so file on the last working day before.
     *
     * @return array{date: string, warning: ?string}
     */
    public function dueDate(string $period): array
    {
        $day = (int) config('kenya.vat.filing_day', 20);
        $due = self::periodStart($period)->addMonthNoOverflow()->day($day);

        $warning = $due->isWeekend()
            ? sprintf('The %s falls on a %s. The deadline does not move: file by %s.', $due->format('jS'), $due->format('l'), $due->copy()->previousWeekday()->format('l, d M Y'))
            : null;

        return ['date' => $due->toDateString(), 'warning' => $warning];
    }

    /**
     * iTax VAT3 sales schedule (Section B for standard-rated sales, Section D for zero-rated...).
     *
     * @return list<array{pin: string, name: string, date: string, number: string, description: string, taxable: string, vat: string}>
     */
    public function salesSchedule(string $period, string $category = VatCalculationService::STANDARD): array
    {
        return $this->schedule($period, VatTransaction::OUTPUT, $category);
    }

    /** iTax VAT3 purchases schedule (Section F for standard-rated local purchases). */
    public function purchasesSchedule(string $period, string $category = VatCalculationService::STANDARD): array
    {
        return $this->schedule($period, VatTransaction::INPUT, $category);
    }

    /** @return list<array<string, string>> */
    protected function schedule(string $period, string $direction, string $category): array
    {
        $rows = $this->register($period, $direction)->where('tax_category', $category)->get();
        $descriptions = $this->sourceDescriptions($rows);

        return $rows->map(fn (VatTransaction $row) => [
            'pin' => (string) $row->counterparty_pin,
            'name' => (string) ($row->counterparty_name ?: ($direction === VatTransaction::OUTPUT ? 'Cash customer' : '')),
            'date' => $row->document_date->format('d/m/Y'),
            'number' => (string) $row->document_number,
            'description' => $descriptions[$row->id] ?? (self::SOURCE_LABELS[$row->source_type] ?? 'Supply'),
            'taxable' => number_format((float) $row->taxable_amount, 2, '.', ''),
            'vat' => number_format((float) $row->vat_amount, 2, '.', ''),
        ])->values()->all();
    }

    /** @param Collection<int, VatTransaction> $rows @return array<int, string> */
    protected function sourceDescriptions(Collection $rows): array
    {
        $expenseIds = $rows->where('source_type', 'expense')->pluck('source_id')->unique()->all();
        $expenses = $expenseIds ? Expense::withoutGlobalScopes()->whereIn('id', $expenseIds)->pluck('description', 'id') : collect();

        $descriptions = [];

        foreach ($rows as $row) {
            if ($row->source_type === 'expense' && isset($expenses[$row->source_id])) {
                $descriptions[$row->id] = mb_substr((string) $expenses[$row->source_id], 0, 100);
            }
        }

        return $descriptions;
    }

    /**
     * Record the return as filed on iTax: freezes the register rows of the period, stores the
     * figures (credit carried forward) and optionally locks the books up to the period end so
     * nothing more can be posted into the filed period.
     */
    public function markFiled(string $period, string $reference, ?string $filedOn = null, bool $lockBooks = true): VatReturn
    {
        self::assertPeriod($period);
        $reference = trim($reference);

        if ($reference === '') {
            throw new AccountingException('Enter the iTax acknowledgement number of the filed return.');
        }

        if (VatReturn::query()->where('period', $period)->exists()) {
            throw new AccountingException('The VAT return for ' . self::periodLabel($period) . ' is already marked as filed.');
        }

        $end = self::periodStart($period)->endOfMonth();

        if ($end->isFuture()) {
            throw new AccountingException('The VAT period ' . self::periodLabel($period) . ' has not ended yet.');
        }

        $figures = $this->vatReturn($period);

        return DB::transaction(function () use ($period, $reference, $filedOn, $lockBooks, $figures, $end) {
            $return = VatReturn::create([
                'period' => $period,
                'output_vat' => $figures['output_vat'],
                'input_vat' => $figures['input_vat'],
                'credit_brought_forward' => $figures['credit_brought_forward'],
                'net_payable' => $figures['vat_payable'],
                'credit_carried_forward' => $figures['credit_carried_forward'],
                'figures' => collect($figures)->except(['warnings', 'status', 'filed_reference', 'filed_on'])->all(),
                'filed_reference' => $reference,
                'filed_on' => $filedOn ?: today()->toDateString(),
                'filed_by' => auth()->id(),
            ]);

            VatTransaction::query()->forPeriod($period)->update([
                'status' => VatTransaction::STATUS_FILED,
                'filed_reference' => $reference,
                'filed_at' => now(),
            ]);

            if ($lockBooks) {
                $current = $this->settings->booksLockedUntil();

                if (! $current || Carbon::parse($current)->lt($end)) {
                    $this->settings->set('finance.books_locked_until', $end->toDateString());
                }
            }

            $this->audit->record($return, 'filed', "VAT return {$period} filed on iTax ({$reference})" . ($lockBooks ? '; books locked to ' . $end->format('d M Y') : ''));

            return $return;
        });
    }

    /** @return list<string> */
    protected function warnings(string $period, ?VatReturn $filed): array
    {
        $warnings = [];

        if (! $this->settings->get('company.vat_registered', true)) {
            $warnings[] = 'The company is not marked as VAT registered (Settings → Accounting).';
        }

        if (blank($this->settings->get('company.kra_pin'))) {
            $warnings[] = 'The company KRA PIN is not set; iTax schedules need it.';
        }

        $missingPins = $this->register($period, VatTransaction::INPUT)
            ->where('tax_category', VatCalculationService::STANDARD)
            ->where(fn (Builder $q) => $q->whereNull('counterparty_pin')->orWhere('counterparty_pin', ''))
            ->count();

        if ($missingPins > 0) {
            $warnings[] = "{$missingPins} purchase(s) claiming input VAT have no supplier KRA PIN. KRA disallows input VAT that does not match a supplier's filed sales.";
        }

        $previous = self::previousPeriod($period);
        $earliest = VatTransaction::query()->min('period');

        if (! $filed && $earliest && $previous >= $earliest && ! VatReturn::query()->where('period', $previous)->exists()) {
            $warnings[] = 'The return for ' . self::periodLabel($previous) . ' is not marked as filed, so the credit brought forward is a computed figure.';
        }

        if ($filed) {
            $late = VatTransaction::query()->forPeriod($period)->where('status', VatTransaction::STATUS_OPEN)->count();

            if ($late > 0) {
                $warnings[] = "{$late} VAT register row(s) were recorded in this period after the return was filed. File an amended return on iTax.";
            }
        }

        return $warnings;
    }
}
