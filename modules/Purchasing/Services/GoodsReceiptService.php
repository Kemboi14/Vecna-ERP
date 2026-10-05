<?php

namespace Modules\Purchasing\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\DocumentNumber;
use Modules\Core\Support\Money;
use Modules\CRM\Models\Supplier;
use Modules\Finance\Services\AuditService;
use Modules\Finance\Services\PostingService;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Services\InventoryService;
use Modules\Purchasing\Exceptions\PurchasingException;
use Modules\Purchasing\Models\GoodsReceived;
use Modules\Purchasing\Models\GoodsReceivedItem;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Models\PurchaseOrderItem;
use Modules\Purchasing\Services\Concerns\PurchasingHelpers;

/**
 * Goods received notes.
 *
 * Receive: stock in at the net unit cost, then  Dr Inventory / Cr Goods Received Not Invoiced.
 * The supplier bill later clears GRNI (see BillService). A GRN can be voided only while
 * none of its lines have been billed.
 */
class GoodsReceiptService
{
    use PurchasingHelpers;

    public function __construct(
        protected InventoryService $inventory,
        protected PostingService $posting,
        protected AuditService $audit,
        protected PurchaseOrderService $orders,
    ) {
    }

    /**
     * Prefill data for receiving the outstanding quantities of a purchase order.
     *
     * @return array{data: array<string, mixed>, lines: list<array<string, mixed>>}
     */
    public function fromPurchaseOrder(PurchaseOrder $order): array
    {
        $lines = $order->items()->with('product')->get()
            ->filter(fn (PurchaseOrderItem $item) => $item->isStockItem() && $item->outstandingToReceive() > 0)
            ->map(fn (PurchaseOrderItem $item) => [
                'purchase_order_item_id' => $item->id,
                'product_id' => $item->product_id,
                'description' => $item->description,
                'quantity' => $item->outstandingToReceive(),
                'unit_cost' => $item->effectiveUnitCost(),
            ])->values()->all();

        return [
            'data' => [
                'purchase_order_id' => $order->id,
                'supplier_id' => $order->supplier_id,
                'location_id' => $order->location_id,
                'received_date' => today()->toDateString(),
            ],
            'lines' => $lines,
        ];
    }

    /**
     * Create or update a draft GRN.
     *
     * @param array<string, mixed> $data purchase_order_id, supplier_id, location_id, received_date, delivery_note_number, notes
     * @param array<int, array<string, mixed>> $lines purchase_order_item_id, product_id, description, quantity, unit_cost
     */
    public function save(array $data, array $lines, ?GoodsReceived $grn = null): GoodsReceived
    {
        if ($grn && ! $grn->isDraft()) {
            throw new PurchasingException("Goods received note {$grn->number} is {$grn->statusLabel()} and can no longer be edited.");
        }

        $order = filled($data['purchase_order_id'] ?? null) ? PurchaseOrder::query()->find($data['purchase_order_id']) : null;

        if (filled($data['purchase_order_id'] ?? null) && ! $order) {
            throw new PurchasingException('The selected purchase order was not found.');
        }

        if ($order && ! $order->isOpen()) {
            throw new PurchasingException("Purchase order {$order->number} is \"{$order->statusLabel()}\"; goods cannot be received against it.");
        }

        $supplierId = $order?->supplier_id ?? ($data['supplier_id'] ?? null);

        if (! $supplierId || ! Supplier::query()->whereKey($supplierId)->exists()) {
            throw new PurchasingException('Choose the supplier who delivered the goods.');
        }

        $locationId = ($data['location_id'] ?? null) ?: $order?->location_id;

        if (! $locationId || ! Location::query()->whereKey($locationId)->exists()) {
            throw new PurchasingException('Choose the location the goods were received into.');
        }

        $prepared = $this->prepareLines($lines, $order);

        if ($prepared === []) {
            throw new PurchasingException('Enter a received quantity on at least one line.');
        }

        return DB::transaction(function () use ($data, $prepared, $grn, $order, $supplierId, $locationId) {
            $date = Carbon::parse($data['received_date'] ?? today());

            $header = [
                'purchase_order_id' => $order?->id,
                'supplier_id' => $supplierId,
                'location_id' => $locationId,
                'received_date' => $date->toDateString(),
                'delivery_note_number' => $data['delivery_note_number'] ?? null,
                'notes' => $data['notes'] ?? null,
            ];

            if ($grn) {
                $grn->fill($header + ['branch_id' => Location::query()->find($locationId)?->branchId()])->save();
                $grn->items()->delete();
            } else {
                $grn = GoodsReceived::create($header + [
                    'number' => DocumentNumber::next('GRN', $date),
                    'created_by' => auth()->id(),
                ]);
                $this->audit->record($grn, 'created', "Goods received note {$grn->number} drafted");
            }

            $total = 0.0;

            foreach ($prepared as $index => $line) {
                $grn->items()->create($line + ['line_no' => $index + 1]);
                $total += $line['line_total'];
            }

            $grn->forceFill(['total_value' => Money::round($total)])->save();

            return $grn->refresh()->load('items.product');
        });
    }

    /**
     * Post the GRN: receive stock, update the purchase order and post Dr Inventory / Cr GRNI.
     */
    public function receive(GoodsReceived $grn): GoodsReceived
    {
        return DB::transaction(function () use ($grn) {
            $grn = GoodsReceived::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($grn->getKey());

            if (! $grn->isDraft()) {
                throw new PurchasingException("Goods received note {$grn->number} has already been {$grn->statusLabel()}.");
            }

            $items = $grn->items()->with('product')->get();

            if ($items->isEmpty()) {
                throw new PurchasingException("Goods received note {$grn->number} has no lines.");
            }

            $order = $grn->purchase_order_id ? PurchaseOrder::query()->withoutGlobalScopes()->lockForUpdate()->find($grn->purchase_order_id) : null;

            if ($order && ! $order->isOpen()) {
                throw new PurchasingException("Purchase order {$order->number} is \"{$order->statusLabel()}\"; goods cannot be received against it.");
            }

            $total = 0.0;

            foreach ($items as $item) {
                $product = $item->product;
                $quantity = (float) $item->quantity;

                if (! $product->isStockItem()) {
                    throw new PurchasingException("{$product->name} is a service, not a stock item. Bill it directly instead of receiving it.");
                }

                if ($item->purchase_order_item_id) {
                    $poItem = PurchaseOrderItem::query()->lockForUpdate()->find($item->purchase_order_item_id);

                    if (! $poItem || ! $order || (int) $poItem->purchase_order_id !== (int) $order->id) {
                        throw new PurchasingException("Line {$item->line_no} ({$product->name}) does not belong to purchase order {$order?->number}.");
                    }

                    $allowed = $this->allowedQuantity((float) $poItem->quantity, (float) $poItem->quantity_received);

                    if ($quantity > $allowed + 0.0005) {
                        throw new PurchasingException(sprintf(
                            '%s: receiving %s is more than the %s still outstanding on purchase order %s (ordered %s, already received %s).',
                            $product->name, $this->formatQty($quantity), $this->formatQty(max(0, $allowed)), $order->number,
                            $this->formatQty((float) $poItem->quantity), $this->formatQty((float) $poItem->quantity_received),
                        ));
                    }

                    $poItem->forceFill(['quantity_received' => round((float) $poItem->quantity_received + $quantity, 3)])->save();
                }

                $movement = $this->inventory->receive(
                    $product, $grn->location_id, $quantity, (float) $item->unit_cost,
                    'purchase_receipt', $grn, $grn->number, null, $grn->received_date,
                );

                $value = Money::round((float) ($movement?->total_cost ?? 0));
                $item->forceFill(['line_total' => $value])->save();
                $total += $value;
            }

            $total = Money::round($total);
            $supplier = $grn->supplier;
            $entry = null;

            if ($total > 0) {
                $entry = $this->posting->post(
                    date: $grn->received_date,
                    description: "Goods received {$grn->number} from {$supplier->name}" . ($order ? " (PO {$order->number})" : ''),
                    lines: [
                        ['account' => 'inventory', 'debit' => $total, 'description' => 'Stock received'],
                        ['account' => 'grni', 'credit' => $total, 'party' => $supplier, 'description' => "Goods received not invoiced - {$supplier->name}"],
                    ],
                    source: $grn,
                    reference: $grn->number,
                    branchId: $grn->branch_id,
                );
            }

            $grn->forceFill([
                'status' => GoodsReceived::STATUS_POSTED,
                'total_value' => $total,
                'journal_entry_id' => $entry?->id,
                'posted_by' => auth()->id(),
                'posted_at' => now(),
            ])->save();

            $order && $this->orders->refreshStatus($order);

            $this->audit->record($grn, 'received', 'Stock received worth ' . Money::format($total) . ($entry ? " ({$entry->number})" : ''));

            return $grn->refresh();
        });
    }

    /**
     * Void a posted GRN that has not been billed: reverse stock and the GRNI entry.
     */
    public function void(GoodsReceived $grn, string $reason): GoodsReceived
    {
        return DB::transaction(function () use ($grn, $reason) {
            $grn = GoodsReceived::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($grn->getKey());

            if ($grn->status === GoodsReceived::STATUS_VOID) {
                throw new PurchasingException("Goods received note {$grn->number} is already void.");
            }

            if ($grn->isPosted()) {
                if ($grn->hasBilledLines()) {
                    throw new PurchasingException("Goods received note {$grn->number} has been billed. Void the supplier bill first.");
                }

                $this->posting->reverseForSource($grn, "Void: {$reason}");
                $this->reverseStockFor($grn, $grn->number, today(), $grn->branch_id, "Void of {$grn->number}: {$reason}");

                foreach ($grn->items as $item) {
                    if ($item->purchase_order_item_id && ($poItem = PurchaseOrderItem::query()->lockForUpdate()->find($item->purchase_order_item_id))) {
                        $poItem->forceFill(['quantity_received' => max(0, round((float) $poItem->quantity_received - (float) $item->quantity, 3))])->save();
                    }
                }
            }

            $grn->forceFill([
                'status' => GoodsReceived::STATUS_VOID,
                'voided_by' => auth()->id(),
                'voided_at' => now(),
                'void_reason' => mb_substr($reason, 0, 255),
            ])->save();

            if ($grn->purchase_order_id && ($order = PurchaseOrder::query()->withoutGlobalScopes()->find($grn->purchase_order_id))) {
                $this->orders->refreshStatus($order);
            }

            $this->audit->record($grn, 'voided', $reason);

            return $grn;
        });
    }

    /** Recompute a GRN's billing status from its lines (called by BillService). */
    public function refreshBillingStatus(GoodsReceived $grn): GoodsReceived
    {
        $items = $grn->items()->get();
        $billed = $items->sum(fn (GoodsReceivedItem $i) => (float) $i->quantity_billed);
        $full = $items->isNotEmpty() && $items->every(fn (GoodsReceivedItem $i) => (float) $i->quantity_billed + 0.0005 >= (float) $i->quantity);

        $grn->forceFill(['billing_status' => match (true) {
            $full => GoodsReceived::BILLING_BILLED,
            $billed > 0 => GoodsReceived::BILLING_PARTIAL,
            default => GoodsReceived::BILLING_NOT_BILLED,
        }])->save();

        return $grn;
    }

    /**
     * @param array<int, array<string, mixed>> $lines
     * @return list<array<string, mixed>>
     */
    protected function prepareLines(array $lines, ?PurchaseOrder $order): array
    {
        $prepared = [];

        foreach (array_values($lines) as $index => $line) {
            $quantity = round((float) ($line['quantity'] ?? 0), 3);
            $row = $index + 1;

            if ($quantity == 0.0) {
                continue; // prefilled lines the storekeeper did not receive
            }

            $poItem = null;

            if (filled($line['purchase_order_item_id'] ?? null)) {
                $poItem = PurchaseOrderItem::query()->find($line['purchase_order_item_id']);

                if (! $poItem || ! $order || (int) $poItem->purchase_order_id !== (int) $order->id) {
                    throw new PurchasingException("Line {$row} does not belong to the selected purchase order.");
                }
            }

            $product = Product::query()->find($poItem?->product_id ?? ($line['product_id'] ?? null));

            if (! $product) {
                throw new PurchasingException("Line {$row}: choose a product.");
            }

            if (! $product->isStockItem()) {
                throw new PurchasingException("Line {$row}: {$product->name} is a service, not a stock item. Bill it directly instead of receiving it.");
            }

            if ($quantity < 0) {
                throw new PurchasingException("Line {$row} ({$product->name}): the quantity received cannot be negative.");
            }

            $unitCost = filled($line['unit_cost'] ?? null) ? round((float) $line['unit_cost'], 4) : ($poItem?->effectiveUnitCost() ?? (float) $product->cost_price);

            if ($unitCost < 0) {
                throw new PurchasingException("Line {$row} ({$product->name}): the unit cost cannot be negative.");
            }

            $prepared[] = [
                'purchase_order_item_id' => $poItem?->id,
                'product_id' => $product->id,
                'description' => ($line['description'] ?? null) ?: ($poItem?->description ?: $product->name),
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'line_total' => Money::round($quantity * $unitCost),
                'tax_category' => $poItem?->tax_category ?? $product->tax_category ?? 'standard',
            ];
        }

        return $prepared;
    }
}
