<?php

namespace Modules\Purchasing\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\DocumentNumber;
use Modules\Core\Services\Settings;
use Modules\Core\Support\Money;
use Modules\CRM\Models\Supplier;
use Modules\Finance\Services\AuditService;
use Modules\Inventory\Models\Product;
use Modules\Purchasing\Exceptions\PurchasingException;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Models\PurchaseOrderItem;
use Modules\Purchasing\Services\Concerns\PurchasingHelpers;

/**
 * Purchase order workflow: draft -> approved -> sent -> (partially_)received -> closed, or cancelled.
 *
 * A purchase order has no ledger effect; receipts (GRN) and supplier bills post to the ledger.
 * Approval needs "purchasing.manage", plus "finance.approve" when the order total exceeds the
 * optional "purchasing.approval_threshold" setting.
 */
class PurchaseOrderService
{
    use PurchasingHelpers;

    public function __construct(protected AuditService $audit, protected Settings $settings)
    {
    }

    /**
     * Create or update a draft purchase order with its lines.
     *
     * @param array<string, mixed> $data supplier_id, location_id, order_date, expected_date, supplier_reference, notes, terms
     * @param array<int, array<string, mixed>> $lines product_id, description, quantity, unit_cost, discount_percent, tax_category
     */
    public function save(array $data, array $lines, ?PurchaseOrder $order = null): PurchaseOrder
    {
        if ($order && ! $order->isDraft()) {
            throw new PurchasingException("Purchase order {$order->number} is {$order->statusLabel()} and can no longer be edited.");
        }

        $supplier = Supplier::query()->find($data['supplier_id'] ?? null);

        if (! $supplier) {
            throw new PurchasingException('Choose the supplier for this purchase order.');
        }

        if (! $supplier->is_active && ! $order) {
            throw new PurchasingException("Supplier {$supplier->name} is inactive.");
        }

        $prepared = $this->prepareLines($lines);

        if ($prepared === []) {
            throw new PurchasingException('Add at least one line with a quantity to the purchase order.');
        }

        return DB::transaction(function () use ($data, $prepared, $order, $supplier) {
            $date = Carbon::parse($data['order_date'] ?? today());

            $header = [
                'supplier_id' => $supplier->id,
                'location_id' => $data['location_id'] ?? null,
                'order_date' => $date->toDateString(),
                'expected_date' => $data['expected_date'] ?? null,
                'supplier_reference' => $data['supplier_reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'terms' => $data['terms'] ?? $order?->terms ?? $this->settings->get('purchasing.order_terms'),
            ];

            if ($order) {
                $order->fill($header)->save();
                $order->items()->delete();
            } else {
                $order = PurchaseOrder::create($header + [
                    'number' => DocumentNumber::next('PO', $date),
                    'created_by' => auth()->id(),
                ]);
                $this->audit->record($order, 'created', "Purchase order {$order->number} drafted");
            }

            $totals = ['subtotal' => 0.0, 'discount_total' => 0.0, 'vat_total' => 0.0, 'total' => 0.0];

            foreach ($prepared as $index => $line) {
                $discount = $line['discount'];
                unset($line['discount']);
                $order->items()->create($line + ['line_no' => $index + 1]);

                $totals['subtotal'] += $line['net_amount'];
                $totals['discount_total'] += $discount;
                $totals['vat_total'] += $line['vat_amount'];
                $totals['total'] += $line['total_amount'];
            }

            $order->forceFill(array_map(fn ($v) => Money::round($v), $totals))->save();

            return $order->refresh()->load('items.product');
        });
    }

    public function approve(PurchaseOrder $order): PurchaseOrder
    {
        $user = auth()->user();

        if (! $user || ! $user->can('purchasing.manage')) {
            throw new PurchasingException('You do not have permission to approve purchase orders.');
        }

        return DB::transaction(function () use ($order, $user) {
            $order = $this->lock($order);
            $this->assertStatus($order, [PurchaseOrder::STATUS_DRAFT], 'approved');

            if ($order->items()->count() === 0 || (float) $order->total <= 0) {
                throw new PurchasingException("Purchase order {$order->number} has no lines with a value. Add lines before approving.");
            }

            $threshold = $this->settings->get('purchasing.approval_threshold');

            if ($threshold !== null && $threshold !== '' && (float) $order->total > (float) $threshold && ! $user->can('finance.approve')) {
                throw new PurchasingException(sprintf(
                    'Purchase order %s (%s) is above the approval limit of %s. A user with finance approval rights must approve it.',
                    $order->number, Money::format($order->total), Money::format((float) $threshold),
                ));
            }

            $order->forceFill([
                'status' => PurchaseOrder::STATUS_APPROVED,
                'approved_by' => $user->id,
                'approved_at' => now(),
            ])->save();

            $this->audit->record($order, 'approved', 'Approved for ' . Money::format($order->total));

            return $order;
        });
    }

    /** Mark the order as sent to the supplier (e-mailed / printed). */
    public function send(PurchaseOrder $order): PurchaseOrder
    {
        return DB::transaction(function () use ($order) {
            $order = $this->lock($order);
            $this->assertStatus($order, [PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_SENT], 'sent');

            $order->forceFill([
                'status' => PurchaseOrder::STATUS_SENT,
                'sent_at' => now(),
            ])->save();

            $this->audit->record($order, 'sent', 'Sent to supplier');

            return $order;
        });
    }

    /** Cancel an order that nothing has been received or billed against. */
    public function cancel(PurchaseOrder $order, string $reason): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $reason) {
            $order = $this->lock($order);
            $this->assertStatus($order, [PurchaseOrder::STATUS_DRAFT, PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_SENT], 'cancelled');

            $touched = $order->items()->where(fn ($q) => $q->where('quantity_received', '>', 0)->orWhere('quantity_billed', '>', 0))->exists();

            if ($touched) {
                throw new PurchasingException("Goods or bills are already recorded against {$order->number}. Close the order instead of cancelling it.");
            }

            $order->forceFill([
                'status' => PurchaseOrder::STATUS_CANCELLED,
                'cancelled_by' => auth()->id(),
                'cancelled_at' => now(),
                'cancellation_reason' => mb_substr($reason, 0, 255),
            ])->save();

            $this->audit->record($order, 'cancelled', $reason);

            return $order;
        });
    }

    /** Close an open order: quantities not yet received are no longer expected. */
    public function close(PurchaseOrder $order, ?string $reason = null): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $reason) {
            $order = $this->lock($order);
            $this->assertStatus($order, PurchaseOrder::OPEN_STATUSES, 'closed');

            $order->forceFill([
                'status' => PurchaseOrder::STATUS_CLOSED,
                'closed_by' => auth()->id(),
                'closed_at' => now(),
            ])->save();

            $this->audit->record($order, 'closed', $reason ?: 'Closed');

            return $order;
        });
    }

    /**
     * Recompute receiving and billing status from the line quantities.
     * Called by the goods receipt and bill services after every change.
     */
    public function refreshStatus(PurchaseOrder $order): PurchaseOrder
    {
        $items = $order->items()->with('product')->get();

        if (in_array($order->status, PurchaseOrder::OPEN_STATUSES, true)) {
            $stockLines = $items->filter(fn (PurchaseOrderItem $i) => $i->isStockItem());
            $received = $stockLines->sum(fn ($i) => (float) $i->quantity_received);
            $complete = $stockLines->isNotEmpty() && $stockLines->every(fn ($i) => (float) $i->quantity_received + 0.0005 >= (float) $i->quantity);

            $order->status = match (true) {
                $complete => PurchaseOrder::STATUS_RECEIVED,
                $received > 0 => PurchaseOrder::STATUS_PARTIALLY_RECEIVED,
                $order->sent_at !== null => PurchaseOrder::STATUS_SENT,
                default => PurchaseOrder::STATUS_APPROVED,
            };
        }

        $billed = $items->sum(fn ($i) => (float) $i->quantity_billed);
        $fullyBilled = $items->isNotEmpty() && $items->every(fn ($i) => (float) $i->quantity_billed + 0.0005 >= (float) $i->quantity);

        $order->billing_status = match (true) {
            $fullyBilled => PurchaseOrder::BILLING_BILLED,
            $billed > 0 => PurchaseOrder::BILLING_PARTIAL,
            default => PurchaseOrder::BILLING_NOT_BILLED,
        };

        $order->save();

        return $order;
    }

    /**
     * @param array<int, array<string, mixed>> $lines
     * @return list<array<string, mixed>>
     */
    protected function prepareLines(array $lines): array
    {
        $prepared = [];

        foreach (array_values($lines) as $index => $line) {
            $quantity = round((float) ($line['quantity'] ?? 0), 3);

            if (empty($line['product_id']) && $quantity == 0.0) {
                continue;
            }

            $product = Product::query()->find($line['product_id'] ?? null);
            $row = $index + 1;

            if (! $product) {
                throw new PurchasingException("Line {$row}: choose a product.");
            }

            if ($quantity <= 0) {
                throw new PurchasingException("Line {$row} ({$product->name}): the quantity must be greater than zero.");
            }

            $unitCost = round((float) ($line['unit_cost'] ?? 0), 4);

            if ($unitCost < 0) {
                throw new PurchasingException("Line {$row} ({$product->name}): the unit cost cannot be negative.");
            }

            $discount = (float) ($line['discount_percent'] ?? 0);

            if ($discount < 0 || $discount > 100) {
                throw new PurchasingException("Line {$row} ({$product->name}): the discount must be between 0% and 100%.");
            }

            $category = $this->assertTaxCategory($line['tax_category'] ?? $product->tax_category);

            $prepared[] = [
                'product_id' => $product->id,
                'description' => ($line['description'] ?? null) ?: $product->name,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'discount_percent' => $discount,
                'tax_category' => $category,
            ] + $this->lineAmounts($quantity, $unitCost, $discount, $category);
        }

        return $prepared;
    }

    protected function lock(PurchaseOrder $order): PurchaseOrder
    {
        return PurchaseOrder::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($order->getKey());
    }

    /** @param list<string> $allowed */
    protected function assertStatus(PurchaseOrder $order, array $allowed, string $action): void
    {
        if (! in_array($order->status, $allowed, true)) {
            throw new PurchasingException("Purchase order {$order->number} cannot be {$action} while it is \"{$order->statusLabel()}\".");
        }
    }
}
