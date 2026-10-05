<?php

namespace Modules\POS\Services;

use Illuminate\Support\Facades\DB;
use Modules\Core\Services\DocumentNumber;
use Modules\Core\Support\Money;
use Modules\Finance\Models\VatTransaction;
use Modules\Finance\Services\AuditService;
use Modules\Finance\Services\Ledger;
use Modules\Finance\Services\PostingService;
use Modules\Finance\Services\VatCalculationService;
use Modules\Inventory\Services\InventoryService;
use Modules\POS\Exceptions\PosException;
use Modules\POS\Models\PosRefund;
use Modules\POS\Models\PosShift;
use Modules\POS\Models\Sale;
use Modules\POS\Models\SaleItem;
use Modules\POS\Models\SalePayment;

/**
 * Goods returned against a POS sale (partial or full).
 *
 * Amounts are refunded at what the customer paid for each unit (after discounts). Returned
 * stock goes back to the sale's location at the cost it left at.
 *
 * Ledger:  Dr Sales Returns (net) + Dr VAT Output / Cr payment account (refund paid out)
 *          Dr Inventory / Cr Cost of Goods Sold (at the original unit cost)
 * The VAT register gets negative output rows in the current period (a credit against the sale).
 *
 * Cash refunds are paid from the refunding cashier's open shift, so they reduce that
 * shift's expected cash.
 */
class RefundService
{
    public const METHODS = [SalePayment::METHOD_CASH, SalePayment::METHOD_MPESA, SalePayment::METHOD_CARD, SalePayment::METHOD_BANK];

    public function __construct(
        protected PostingService $posting,
        protected VatCalculationService $vat,
        protected InventoryService $inventory,
        protected Ledger $ledger,
        protected AuditService $audit,
    ) {
    }

    /**
     * @param array<int|string, float|int|string> $quantities sale_item_id => quantity to return
     */
    public function refund(Sale $sale, array $quantities, string $method, string $reason, ?string $reference = null): PosRefund
    {
        $user = auth()->user();
        $reason = trim($reason);

        if (! $user || ! $user->can('pos.void')) {
            throw new PosException('You do not have permission to refund sales. Ask a supervisor.');
        }

        if (! in_array($method, self::METHODS, true)) {
            throw new PosException("Choose how the refund is paid (cash, M-Pesa, card or bank); \"{$method}\" is not valid.");
        }

        if (mb_strlen($reason) < 3) {
            throw new PosException('Give a reason for the refund.');
        }

        $quantities = array_filter(
            array_map(fn ($q) => round((float) $q, 3), $quantities),
            fn ($q) => $q > 0,
        );

        if ($quantities === []) {
            throw new PosException('Choose at least one item and quantity to return.');
        }

        $shift = PosShift::openFor($user);

        if ($method === SalePayment::METHOD_CASH && ! $shift) {
            throw new PosException('Open a shift before paying out a cash refund, so the till balances.');
        }

        return DB::transaction(function () use ($sale, $quantities, $method, $reason, $reference, $user, $shift) {
            $sale = Sale::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($sale->id);

            if (! $sale->canBeRefunded()) {
                throw new PosException("Sale {$sale->number} is " . (Sale::STATUSES[$sale->status] ?? $sale->status) . ' and cannot be refunded.');
            }

            $items = $sale->items()->with('product')->get()->keyBy('id');
            $date = now();

            $refund = new PosRefund(['reference' => filled($reference) ? trim($reference) : null]);
            $refund->forceFill([
                'number' => DocumentNumber::next('PRF', $date),
                'sale_id' => $sale->id,
                'shift_id' => $shift?->id,
                'user_id' => $user->id,
                'refunded_at' => $date,
                'method' => $method,
                'reason' => mb_substr($reason, 0, 255),
            ])->save();

            $vatLines = [];
            $net = $vat = $cost = 0.0;

            foreach ($quantities as $itemId => $quantity) {
                /** @var SaleItem|null $item */
                $item = $items->get((int) $itemId);

                if (! $item) {
                    throw new PosException("Line #{$itemId} is not on sale {$sale->number}.");
                }

                if ($quantity > $item->refundableQuantity() + 0.0005) {
                    throw new PosException(sprintf(
                        'Only %s of %s can still be returned on sale %s.',
                        rtrim(rtrim(number_format($item->refundableQuantity(), 3), '0'), '.') ?: '0', $item->description, $sale->number,
                    ));
                }

                // Cumulative rounding: the last return of a line refunds exactly what is left.
                $before = (float) $item->qty_refunded / (float) $item->quantity;
                $after = ((float) $item->qty_refunded + $quantity) / (float) $item->quantity;
                $lineNet = Money::round(Money::round((float) $item->net * $after) - Money::round((float) $item->net * $before));
                $lineVat = Money::round(Money::round((float) $item->vat * $after) - Money::round((float) $item->vat * $before));

                $movement = $item->product
                    ? $this->inventory->receive($item->product, $sale->location_id, $quantity, (float) $item->unit_cost,
                        'sale_return', $sale, $refund->number, "Return on {$sale->number}: {$reason}", $date)
                    : null;
                $lineCost = $movement ? Money::round((float) $movement->total_cost) : 0.0;

                $refund->items()->create([
                    'sale_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'quantity' => $quantity,
                    'tax_category' => $item->tax_category,
                    'net' => $lineNet,
                    'vat' => $lineVat,
                    'total' => Money::round($lineNet + $lineVat),
                    'unit_cost' => (float) $item->unit_cost,
                    'cost_total' => $lineCost,
                ]);

                $item->forceFill(['qty_refunded' => round((float) $item->qty_refunded + $quantity, 3)])->save();

                $vatLines[] = ['tax_category' => $item->tax_category, 'net' => $lineNet, 'vat' => $lineVat];
                $net += $lineNet;
                $vat += $lineVat;
                $cost += $lineCost;
            }

            $net = Money::round($net);
            $vat = Money::round($vat);
            $total = Money::round($net + $vat);
            $cost = Money::round($cost);

            if ($total <= 0) {
                throw new PosException('The refund amount must be greater than zero.');
            }

            $journal = [
                ['account' => 'sales_returns', 'debit' => $net, 'description' => "Return on {$sale->number}"],
                ['account' => 'vat_output', 'debit' => $vat, 'description' => "Output VAT reversed {$refund->number}"],
                ['account' => $this->ledger->paymentAccount($method), 'credit' => $total, 'description' => 'Refund paid (' . (SalePayment::METHODS[$method] ?? $method) . ')'],
            ];

            if ($cost > 0) {
                $journal[] = ['account' => 'inventory', 'debit' => $cost, 'description' => "Stock returned {$refund->number}"];
                $journal[] = ['account' => 'cogs', 'credit' => $cost, 'description' => "Cost of returned goods {$refund->number}"];
            }

            $entry = $this->posting->post(
                date: $date,
                description: "POS refund {$refund->number} on {$sale->number}",
                lines: $journal,
                source: $sale,
                reference: $refund->number,
                branchId: $sale->branch_id,
            );

            $this->vat->record(
                VatTransaction::OUTPUT, $sale, $date, $refund->number, $this->vat->summarise($vatLines),
                $sale->counterpartyName(), $sale->customer_kra_pin, $entry->id, -1,
            );

            $refund->forceFill([
                'subtotal' => $net,
                'vat_total' => $vat,
                'total' => $total,
                'cost_total' => $cost,
                'journal_entry_id' => $entry->id,
            ])->save();

            $fullyReturned = $sale->items()->get()->every(fn (SaleItem $i) => $i->refundableQuantity() <= 0.0005);

            $sale->forceFill([
                'refunded_total' => Money::round((float) $sale->refunded_total + $total),
                'status' => $fullyReturned ? Sale::STATUS_REFUNDED : Sale::STATUS_PARTIALLY_REFUNDED,
                'last_refunded_at' => $date,
            ])->save();

            $this->audit->record($sale, 'refunded', sprintf(
                'Refund %s of %s by %s: %s', $refund->number, Money::format($total), SalePayment::METHODS[$method] ?? $method, $reason,
            ));

            return $refund->refresh()->load('items');
        });
    }
}
