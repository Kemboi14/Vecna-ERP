<?php

namespace Modules\Sales\Support;

use Modules\Core\Support\Money;
use Modules\Finance\Services\VatCalculationService;
use Modules\Inventory\Models\Product;
use Modules\Sales\Exceptions\SalesException;

/**
 * Normalises and prices document lines (quotation, order, invoice) with Kenyan VAT.
 *
 * Input line: ['product_id' => ?int, 'description' => ?string, 'quantity' => float,
 *              'unit_price' => ?float, 'discount_percent' => ?float, 'tax_category' => ?string]
 * Missing description / price / tax category are taken from the product. unit_price is
 * VAT-inclusive when the document's prices_include_vat flag is set.
 */
class LineCalculator
{
    public function __construct(protected VatCalculationService $vat)
    {
    }

    /**
     * @param array<int, array<string, mixed>> $lines
     * @return array{lines: list<array<string, mixed>>, totals: array{subtotal: float, discount_total: float, vat_total: float, total: float}, by_category: array<string, array{net: float, vat: float}>}
     */
    public function calculate(array $lines, bool $pricesIncludeVat, bool $strict = true): array
    {
        $prepared = [];
        $products = Product::query()->withTrashed()
            ->whereIn('id', array_filter(array_map(fn ($l) => $l['product_id'] ?? null, $lines)))
            ->get()->keyBy('id');

        foreach (array_values($lines) as $index => $line) {
            $number = $index + 1;
            $product = filled($line['product_id'] ?? null) ? $products->get((int) $line['product_id']) : null;

            if ($strict && filled($line['product_id'] ?? null) && ! $product) {
                throw new SalesException("Line {$number}: the selected product no longer exists.");
            }

            $description = trim((string) ($line['description'] ?? '')) ?: (string) $product?->name;
            $quantity = round((float) ($line['quantity'] ?? 0), 3);
            $unitPrice = ($line['unit_price'] ?? null) === null || $line['unit_price'] === ''
                ? (float) ($product?->selling_price ?? 0)
                : (float) $line['unit_price'];
            $discount = (float) ($line['discount_percent'] ?? 0);
            $category = ($line['tax_category'] ?? null) ?: ($product?->tax_category ?? VatCalculationService::STANDARD);

            if ($description === '' && $quantity == 0.0 && ! $product) {
                continue; // blank row from the form
            }

            if ($strict) {
                if ($description === '') {
                    throw new SalesException("Line {$number}: enter a description or choose a product.");
                }

                if ($quantity <= 0) {
                    throw new SalesException("Line {$number} ({$description}): quantity must be greater than zero.");
                }

                if ($unitPrice < 0) {
                    throw new SalesException("Line {$number} ({$description}): the unit price cannot be negative.");
                }

                if ($discount < 0 || $discount > 100) {
                    throw new SalesException("Line {$number} ({$description}): discount must be between 0% and 100%.");
                }

                if (! array_key_exists($category, (array) config('kenya.vat.categories'))) {
                    throw new SalesException("Line {$number} ({$description}): unknown VAT category \"{$category}\".");
                }
            }

            $amounts = $this->vat->line($quantity, $unitPrice, max(0, min(100, $discount)), $category, $pricesIncludeVat);

            $prepared[] = [
                'line_no' => count($prepared) + 1,
                'product_id' => $product?->id,
                'description' => mb_substr($description, 0, 255),
                'quantity' => $quantity,
                'unit_price' => Money::round($unitPrice),
                'discount_percent' => round(max(0, min(100, $discount)), 2),
                'discount_amount' => $amounts['discount'],
                'tax_category' => $category,
                'vat_rate' => $amounts['rate'],
                'net_amount' => $amounts['net'],
                'vat_amount' => $amounts['vat'],
                'line_total' => $amounts['gross'],
                'is_stock' => (bool) $product?->isStockItem(),
            ];
        }

        if ($strict && $prepared === []) {
            throw new SalesException('Add at least one line.');
        }

        return [
            'lines' => $prepared,
            'totals' => self::totalsOf($prepared),
            'by_category' => $this->vat->summarise(array_map(
                fn ($l) => ['tax_category' => $l['tax_category'], 'net' => $l['net_amount'], 'vat' => $l['vat_amount']],
                $prepared,
            )),
        ];
    }

    /**
     * @param iterable<array<string, mixed>> $lines prepared lines
     * @return array{subtotal: float, discount_total: float, vat_total: float, total: float}
     */
    public static function totalsOf(iterable $lines): array
    {
        $totals = ['subtotal' => 0.0, 'discount_total' => 0.0, 'vat_total' => 0.0, 'total' => 0.0];

        foreach ($lines as $line) {
            $totals['subtotal'] += (float) $line['net_amount'];
            $totals['discount_total'] += (float) ($line['discount_amount'] ?? 0);
            $totals['vat_total'] += (float) $line['vat_amount'];
            $totals['total'] += (float) $line['line_total'];
        }

        return array_map(fn ($v) => Money::round($v), $totals);
    }

    /**
     * VAT analysis of stored lines for printing: [category => ['label', 'rate', 'net', 'vat', 'gross']].
     *
     * @param iterable<\Illuminate\Database\Eloquent\Model> $items
     * @return array<string, array{label: string, rate: float, net: float, vat: float, gross: float}>
     */
    public static function vatAnalysis(iterable $items): array
    {
        $rows = [];

        foreach ($items as $item) {
            $category = $item->tax_category ?: VatCalculationService::STANDARD;
            $rows[$category] ??= [
                'label' => (string) config("kenya.vat.categories.{$category}.label", $category),
                'rate' => (float) config("kenya.vat.categories.{$category}.rate", 0),
                'net' => 0.0, 'vat' => 0.0, 'gross' => 0.0,
            ];
            $rows[$category]['net'] = Money::round($rows[$category]['net'] + (float) $item->net_amount);
            $rows[$category]['vat'] = Money::round($rows[$category]['vat'] + (float) $item->vat_amount);
            $rows[$category]['gross'] = Money::round($rows[$category]['gross'] + (float) $item->line_total);
        }

        return $rows;
    }

    /** Short code printed next to each line (A = 16%, Z = zero-rated, E = exempt). */
    public static function categoryCode(?string $category): string
    {
        return match ($category) {
            VatCalculationService::ZERO_RATED => 'Z',
            VatCalculationService::EXEMPT => 'E',
            default => 'A',
        };
    }
}
