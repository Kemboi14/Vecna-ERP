<?php

namespace Modules\Purchasing\Services\Concerns;

use Illuminate\Database\Eloquent\Model;
use Modules\Core\Services\Settings;
use Modules\Core\Support\Money;
use Modules\Finance\Services\PostingService;
use Modules\Finance\Services\VatCalculationService;
use Modules\Inventory\Models\StockMovement;
use Modules\Inventory\Services\InventoryService;
use Modules\Purchasing\Exceptions\PurchasingException;

/**
 * Shared helpers for the purchasing services: line maths, tolerances and stock reversals
 * that keep the Inventory ledger account equal to the stock valuation.
 */
trait PurchasingHelpers
{
    /**
     * Amounts for one purchase line. Supplier unit costs are entered excluding VAT.
     *
     * @return array{net_amount: float, vat_amount: float, total_amount: float, discount: float}
     */
    protected function lineAmounts(float $quantity, float $unitCost, float $discountPercent, ?string $taxCategory): array
    {
        $line = app(VatCalculationService::class)->line($quantity, $unitCost, $discountPercent, $taxCategory ?: VatCalculationService::STANDARD, false);

        return [
            'net_amount' => $line['net'],
            'vat_amount' => $line['vat'],
            'total_amount' => $line['gross'],
            'discount' => $line['discount'],
        ];
    }

    protected function assertTaxCategory(?string $category): string
    {
        $category = $category ?: VatCalculationService::STANDARD;

        if (! array_key_exists($category, (array) config('kenya.vat.categories'))) {
            throw new PurchasingException("Unknown VAT category \"{$category}\".");
        }

        return $category;
    }

    /** Over-receipt tolerance as a fraction (setting purchasing.receipt_tolerance_percent, default 0). */
    protected function receiptTolerance(): float
    {
        return max(0.0, (float) app(Settings::class)->get('purchasing.receipt_tolerance_percent', 0)) / 100;
    }

    /** Largest quantity that may still be received (or billed) against an ordered quantity. */
    protected function allowedQuantity(float $ordered, float $alreadyDone): float
    {
        return round($ordered * (1 + $this->receiptTolerance()) - $alreadyDone, 3);
    }

    protected function formatQty(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 3, '.', ','), '0'), '.');
    }

    /**
     * Reverse the stock a document moved and post any difference between the original
     * stock value and the value actually taken out (average cost may have moved since)
     * to purchase price variance, so Inventory stays reconciled to the stock valuation.
     *
     * @return float original value of the stock that was reversed (positive = stock removed)
     */
    protected function reverseStockFor(Model $document, string $reference, \DateTimeInterface|string $date, ?int $branchId, string $notes): float
    {
        $movements = StockMovement::query()->withoutGlobalScopes()
            ->where('reference_type', $document->getMorphClass())
            ->where('reference_id', $document->getKey());

        $lastId = (int) (clone $movements)->max('id');
        $original = Money::round((float) (clone $movements)->sum('total_cost'));

        if ($lastId === 0) {
            return 0.0;
        }

        app(InventoryService::class)->reverseFor($document, $notes);

        $reversed = Money::round(-(float) (clone $movements)->where('id', '>', $lastId)->sum('total_cost'));
        $difference = Money::round($reversed - $original);

        if (abs($difference) >= 0.01) {
            app(PostingService::class)->post(
                date: $date,
                description: "Stock cost difference on void of {$reference}",
                lines: [
                    ['account' => 'purchase_price_variance', 'debit' => $difference, 'description' => 'Average cost change since receipt'],
                    ['account' => 'inventory', 'credit' => $difference, 'description' => 'Stock removed at current average cost'],
                ],
                source: $document,
                reference: $reference,
                branchId: $branchId,
            );
        }

        return $original;
    }
}
