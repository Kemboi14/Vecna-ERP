<?php

namespace Modules\Finance\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Core\Support\Money;
use Modules\Finance\Models\VatTransaction;

/**
 * Kenyan VAT: calculation per tax category and the VAT register used for monthly returns.
 *
 * Categories (VAT Act 2013): standard (16%), zero_rated (0%, input VAT claimable),
 * exempt (no VAT, input VAT not claimable).
 */
class VatCalculationService
{
    public const STANDARD = 'standard';
    public const ZERO_RATED = 'zero_rated';
    public const EXEMPT = 'exempt';

    /** @return array<string, string> */
    public static function categoryOptions(): array
    {
        return collect(config('kenya.vat.categories'))->map(fn ($c) => $c['label'])->all();
    }

    public function rate(?string $category): float
    {
        return (float) config('kenya.vat.categories.' . ($category ?: self::STANDARD) . '.rate', 0);
    }

    /**
     * Amounts for one document line.
     *
     * @return array{gross_before_discount: float, discount: float, net: float, vat: float, gross: float, rate: float}
     */
    public function line(float $quantity, float $unitPrice, float $discountPercent = 0, ?string $category = self::STANDARD, bool $pricesIncludeVat = true): array
    {
        $rate = $this->rate($category);
        $base = Money::round($quantity * $unitPrice);
        $discount = Money::round($base * max(0, min(100, $discountPercent)) / 100);
        $afterDiscount = Money::round($base - $discount);

        $split = $pricesIncludeVat ? Money::splitInclusive($afterDiscount, $rate) : Money::addTax($afterDiscount, $rate);

        return [
            'gross_before_discount' => $base,
            'discount' => $discount,
            'net' => $split['net'],
            'vat' => $split['tax'],
            'gross' => $split['gross'],
            'rate' => $rate,
        ];
    }

    /**
     * Group line amounts by tax category: [category => ['net' => x, 'vat' => y]].
     *
     * @param iterable<array{tax_category: string, net: float, vat: float}> $lines
     * @return array<string, array{net: float, vat: float}>
     */
    public function summarise(iterable $lines): array
    {
        $summary = [];

        foreach ($lines as $line) {
            $category = $line['tax_category'] ?? self::STANDARD;
            $summary[$category]['net'] = Money::round(($summary[$category]['net'] ?? 0) + $line['net']);
            $summary[$category]['vat'] = Money::round(($summary[$category]['vat'] ?? 0) + $line['vat']);
        }

        return $summary;
    }

    public static function periodFor(\DateTimeInterface|string $date): string
    {
        return Carbon::parse($date)->format('Y-m');
    }

    /**
     * Record a document in the VAT register, one row per tax category.
     *
     * @param array<string, array{net: float, vat: float}> $byCategory
     */
    public function record(
        string $direction,
        Model $source,
        \DateTimeInterface|string $date,
        string $documentNumber,
        array $byCategory,
        ?string $counterpartyName = null,
        ?string $counterpartyPin = null,
        ?int $journalEntryId = null,
        int $sign = 1,
    ): void {
        foreach ($byCategory as $category => $amounts) {
            if (Money::round($amounts['net']) == 0.0 && Money::round($amounts['vat']) == 0.0) {
                continue;
            }

            // Input VAT on exempt supplies cannot be claimed; still recorded for the purchases schedule.
            VatTransaction::create([
                'direction' => $direction,
                'period' => self::periodFor($date),
                'document_date' => Carbon::parse($date)->toDateString(),
                'document_number' => $documentNumber,
                'source_type' => $source->getMorphClass(),
                'source_id' => $source->getKey(),
                'counterparty_name' => $counterpartyName,
                'counterparty_pin' => $counterpartyPin ? strtoupper($counterpartyPin) : null,
                'tax_category' => $category,
                'rate' => $this->rate($category),
                'taxable_amount' => $sign * Money::round($amounts['net']),
                'vat_amount' => $sign * Money::round($amounts['vat']),
                'journal_entry_id' => $journalEntryId,
                'status' => 'open',
            ]);
        }
    }

    /**
     * Cancel a document's VAT (void / credit). Adds negative rows in the current period,
     * because filed periods must never be altered.
     */
    public function reverseForSource(Model $source, \DateTimeInterface|string|null $date = null, ?string $documentNumber = null): void
    {
        $date ??= now();

        VatTransaction::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->get()
            ->groupBy(fn (VatTransaction $row) => $row->direction)
            ->each(function ($rows, $direction) use ($source, $date, $documentNumber) {
                $byCategory = [];

                foreach ($rows as $row) {
                    $byCategory[$row->tax_category]['net'] = ($byCategory[$row->tax_category]['net'] ?? 0) + (float) $row->taxable_amount;
                    $byCategory[$row->tax_category]['vat'] = ($byCategory[$row->tax_category]['vat'] ?? 0) + (float) $row->vat_amount;
                }

                $first = $rows->first();

                $this->record(
                    $direction, $source, $date, $documentNumber ?? ($first->document_number . '-REV'), $byCategory,
                    $first->counterparty_name, $first->counterparty_pin, null, -1,
                );
            });
    }
}
