<?php

namespace Modules\Inventory\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\DocumentNumber;
use Modules\Core\Services\Settings;
use Modules\Core\Support\Money;
use Modules\Finance\Services\PostingService;
use Modules\Inventory\Exceptions\InsufficientStockException;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\Stock;
use Modules\Inventory\Models\StockAdjustment;
use Modules\Inventory\Models\StockMovement;
use Modules\Inventory\Models\StockTransfer;

/**
 * The only code path that changes stock quantities.
 *
 * - Costing: weighted moving average per product (excl. VAT), updated on every receipt.
 * - Every change writes an immutable StockMovement with its cost, so the stock
 *   valuation always reconciles to the Inventory ledger account.
 * - Receipts/issues made by documents (GRN, sale, invoice) are posted to the ledger by
 *   those documents; adjustments are posted here.
 */
class InventoryService
{
    public function __construct(protected Settings $settings)
    {
    }

    /**
     * Add stock at a unit cost (excl. VAT) and update the moving average cost.
     */
    public function receive(
        Product $product,
        Location|int $location,
        float $quantity,
        float $unitCost,
        string $type = 'purchase_receipt',
        ?Model $reference = null,
        ?string $referenceNumber = null,
        ?string $notes = null,
        \DateTimeInterface|string|null $date = null,
    ): ?StockMovement {
        if (! $product->isStockItem() || $quantity == 0.0) {
            return null;
        }

        if ($quantity < 0) {
            throw new \InvalidArgumentException('Received quantity must be positive.');
        }

        return DB::transaction(function () use ($product, $location, $quantity, $unitCost, $type, $reference, $referenceNumber, $notes, $date) {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $stock = $this->lockedStock($product, $location);

            $onHandAll = $this->totalOnHand($product);
            $currentCost = (float) $product->cost_price;
            $unitCost = max(0, round($unitCost, 4));

            // Moving average; if stock was zero or negative the new cost replaces the old.
            $newCost = $onHandAll > 0
                ? round((($onHandAll * $currentCost) + ($quantity * $unitCost)) / ($onHandAll + $quantity), 4)
                : $unitCost;

            $product->forceFill(['cost_price' => $newCost])->saveQuietly();

            $stock->quantity = round((float) $stock->quantity + $quantity, 3);
            $stock->save();

            return $this->movement($product, $stock, $type, $quantity, $unitCost, $reference, $referenceNumber, $notes, $date);
        });
    }

    /**
     * Remove stock at the current average cost. Returns the movement (its total_cost is the
     * cost of goods issued, used by callers for COGS postings).
     */
    public function issue(
        Product $product,
        Location|int $location,
        float $quantity,
        string $type = 'sale',
        ?Model $reference = null,
        ?string $referenceNumber = null,
        ?string $notes = null,
        ?bool $allowNegative = null,
        \DateTimeInterface|string|null $date = null,
        ?float $atUnitCost = null,
    ): ?StockMovement {
        if (! $product->isStockItem() || $quantity == 0.0) {
            return null;
        }

        if ($quantity < 0) {
            throw new \InvalidArgumentException('Issued quantity must be positive.');
        }

        $allowNegative ??= (bool) $this->settings->get('inventory.allow_negative_stock', false);

        return DB::transaction(function () use ($product, $location, $quantity, $type, $reference, $referenceNumber, $notes, $allowNegative, $date, $atUnitCost) {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $stock = $this->lockedStock($product, $location);

            $available = (float) $stock->quantity;
            $unitCost = (float) $product->cost_price;

            // Taking stock out at a specific cost (e.g. undoing a receipt) re-derives the average
            // so that the remaining stock keeps exactly its value.
            if ($atUnitCost !== null) {
                $onHandAll = $this->totalOnHand($product);
                $remaining = $onHandAll - $quantity;
                $unitCost = round($atUnitCost, 4);

                if ($remaining > 0.0005) {
                    $newCost = max(0, round((($onHandAll * (float) $product->cost_price) - ($quantity * $unitCost)) / $remaining, 4));
                    $product->forceFill(['cost_price' => $newCost])->saveQuietly();
                }
            }

            if (! $allowNegative && $available + 0.0005 < $quantity) {
                throw InsufficientStockException::for(
                    $product->name,
                    $stock->location?->name ?? 'this location',
                    $available,
                    $quantity,
                );
            }

            $stock->quantity = round($available - $quantity, 3);
            $stock->save();

            return $this->movement($product, $stock, $type, -$quantity, $unitCost, $reference, $referenceNumber, $notes, $date);
        });
    }

    /**
     * Undo every movement written for a document (void / cancellation) with opposite movements
     * at the original cost. Returns the total cost value moved back (positive = stock restored).
     */
    public function reverseFor(Model $reference, ?string $notes = null): float
    {
        return DB::transaction(function () use ($reference, $notes) {
            $value = 0.0;

            $movements = StockMovement::query()
                ->withoutGlobalScopes()
                ->where('reference_type', $reference->getMorphClass())
                ->where('reference_id', $reference->getKey())
                ->orderBy('id')
                ->get();

            foreach ($movements as $movement) {
                $product = $movement->product;
                $qty = (float) $movement->quantity;

                if ($qty < 0) {
                    $this->receive($product, $movement->location_id, -$qty, (float) $movement->unit_cost,
                        $this->returnType($movement->type), $reference, $movement->reference_number, $notes ?? 'Reversal');
                } else {
                    $this->issue($product, $movement->location_id, $qty, $this->returnType($movement->type),
                        $reference, $movement->reference_number, $notes ?? 'Reversal', allowNegative: true,
                        atUnitCost: (float) $movement->unit_cost);
                }

                $value += -(float) $movement->total_cost;
            }

            return Money::round($value);
        });
    }

    /**
     * Post a draft adjustment: change stock and post the value difference to the ledger.
     */
    public function postAdjustment(StockAdjustment $adjustment): StockAdjustment
    {
        if (! $adjustment->isDraft()) {
            throw new \RuntimeException("Adjustment {$adjustment->number} is already posted.");
        }

        if ($adjustment->items()->count() === 0) {
            throw new \RuntimeException('Add at least one product to the adjustment.');
        }

        return DB::transaction(function () use ($adjustment) {
            $increase = 0.0;
            $decrease = 0.0;

            foreach ($adjustment->items()->with('product')->get() as $item) {
                $qty = (float) $item->quantity;
                $product = $item->product;

                if ($qty > 0) {
                    $cost = $item->unit_cost !== null ? (float) $item->unit_cost : (float) $product->cost_price;
                    $movement = $this->receive($product, $adjustment->location_id, $qty, $cost,
                        $adjustment->reason === 'opening_stock' ? 'opening' : 'adjustment_in',
                        $adjustment, $adjustment->number, $item->notes, $adjustment->adjustment_date);
                } else {
                    $movement = $this->issue($product, $adjustment->location_id, -$qty, 'adjustment_out',
                        $adjustment, $adjustment->number, $item->notes, allowNegative: false, date: $adjustment->adjustment_date);
                }

                $value = (float) ($movement?->total_cost ?? 0);
                $item->forceFill(['line_value' => $value, 'unit_cost' => $movement?->unit_cost])->save();
                $value >= 0 ? $increase += $value : $decrease += -$value;
            }

            $offset = $adjustment->reason === 'opening_stock' ? 'opening_balance_equity' : 'inventory_adjustments';
            $lines = [];

            if ($increase > 0) {
                $lines[] = ['account' => 'inventory', 'debit' => $increase, 'description' => 'Stock increase'];
                $lines[] = ['account' => $offset, 'credit' => $increase, 'description' => StockAdjustment::REASONS[$adjustment->reason] ?? 'Adjustment'];
            }

            if ($decrease > 0) {
                $lines[] = ['account' => 'inventory_adjustments', 'debit' => $decrease, 'description' => StockAdjustment::REASONS[$adjustment->reason] ?? 'Adjustment'];
                $lines[] = ['account' => 'inventory', 'credit' => $decrease, 'description' => 'Stock decrease'];
            }

            if ($lines !== []) {
                app(PostingService::class)->post(
                    date: $adjustment->adjustment_date,
                    description: "Stock adjustment {$adjustment->number}: " . (StockAdjustment::REASONS[$adjustment->reason] ?? $adjustment->reason),
                    lines: $lines,
                    source: $adjustment,
                    reference: $adjustment->number,
                    branchId: $adjustment->branch_id,
                );
            }

            $adjustment->forceFill([
                'status' => StockAdjustment::STATUS_POSTED,
                'total_value' => Money::round($increase - $decrease),
                'posted_by' => auth()->id(),
                'posted_at' => now(),
            ])->save();

            return $adjustment->refresh();
        });
    }

    /**
     * Move stock between locations at average cost. No ledger entry: value stays in Inventory.
     */
    public function completeTransfer(StockTransfer $transfer): StockTransfer
    {
        if ($transfer->status !== StockTransfer::STATUS_DRAFT) {
            throw new \RuntimeException("Transfer {$transfer->number} is already completed.");
        }

        if ((int) $transfer->from_location_id === (int) $transfer->to_location_id) {
            throw new \RuntimeException('Choose two different locations for a transfer.');
        }

        if ($transfer->items()->count() === 0) {
            throw new \RuntimeException('Add at least one product to the transfer.');
        }

        return DB::transaction(function () use ($transfer) {
            foreach ($transfer->items()->with('product')->get() as $item) {
                $out = $this->issue($item->product, $transfer->from_location_id, (float) $item->quantity, 'transfer_out',
                    $transfer, $transfer->number, null, allowNegative: false, date: $transfer->transfer_date);

                $this->transferIn($item->product, $transfer->to_location_id, (float) $item->quantity,
                    (float) ($out?->unit_cost ?? $item->product->cost_price), $transfer);
            }

            $transfer->forceFill([
                'status' => StockTransfer::STATUS_COMPLETED,
                'completed_by' => auth()->id(),
                'completed_at' => now(),
            ])->save();

            return $transfer->refresh();
        });
    }

    public static function nextAdjustmentNumber(): string
    {
        return DocumentNumber::next('ADJ');
    }

    public static function nextTransferNumber(): string
    {
        return DocumentNumber::next('TRF');
    }

    /** Total stock value at average cost (should equal the Inventory ledger balance). */
    public function valuation(?int $locationId = null): float
    {
        $query = Stock::query()->withoutGlobalScopes()
            ->join('products', 'products.id', '=', 'stocks.product_id')
            ->where('products.type', Product::TYPE_STOCK);

        $locationId && $query->where('stocks.location_id', $locationId);

        return Money::round((float) $query->sum(DB::raw('stocks.quantity * products.cost_price')));
    }

    /** Transfers in keep the cost unchanged (moving average is per product, not per location). */
    protected function transferIn(Product $product, int $locationId, float $quantity, float $unitCost, StockTransfer $transfer): void
    {
        $stock = $this->lockedStock($product, $locationId);
        $stock->quantity = round((float) $stock->quantity + $quantity, 3);
        $stock->save();

        $this->movement($product, $stock, 'transfer_in', $quantity, $unitCost, $transfer, $transfer->number, null, $transfer->transfer_date);
    }

    protected function lockedStock(Product $product, Location|int $location): Stock
    {
        $locationId = $location instanceof Location ? $location->id : $location;

        $stock = Stock::query()->withoutGlobalScopes()
            ->where('product_id', $product->id)
            ->where('location_id', $locationId)
            ->lockForUpdate()
            ->first();

        if ($stock) {
            return $stock;
        }

        $locationModel = $location instanceof Location ? $location : Location::query()->findOrFail($locationId);

        return Stock::create([
            'product_id' => $product->id,
            'location_id' => $locationId,
            'branch_id' => $locationModel->branchId(),
            'quantity' => 0,
        ]);
    }

    protected function totalOnHand(Product $product): float
    {
        return (float) Stock::query()->withoutGlobalScopes()->where('product_id', $product->id)->sum('quantity');
    }

    protected function movement(
        Product $product,
        Stock $stock,
        string $type,
        float $signedQuantity,
        float $unitCost,
        ?Model $reference,
        ?string $referenceNumber,
        ?string $notes,
        \DateTimeInterface|string|null $date,
    ): StockMovement {
        return StockMovement::create([
            'product_id' => $product->id,
            'location_id' => $stock->location_id,
            'branch_id' => $stock->branch_id,
            'type' => $type,
            'quantity' => $signedQuantity,
            'unit_cost' => round($unitCost, 4),
            'total_cost' => Money::round($signedQuantity * $unitCost),
            'balance_after' => $stock->quantity,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
            'reference_number' => $referenceNumber,
            'notes' => $notes,
            'user_id' => auth()->id(),
            'occurred_at' => $date ? Carbon::parse($date)->setTimeFrom(now()) : now(),
        ]);
    }

    protected function returnType(string $type): string
    {
        return match ($type) {
            'sale' => 'sale_return',
            'purchase_receipt' => 'purchase_return',
            'transfer_out' => 'transfer_in',
            'transfer_in' => 'transfer_out',
            'adjustment_in', 'opening' => 'adjustment_out',
            'adjustment_out' => 'adjustment_in',
            default => $type,
        };
    }
}
