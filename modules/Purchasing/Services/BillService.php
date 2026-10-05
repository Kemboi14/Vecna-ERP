<?php

namespace Modules\Purchasing\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\DocumentNumber;
use Modules\Core\Services\Settings;
use Modules\Core\Support\Money;
use Modules\CRM\Models\Supplier;
use Modules\Finance\Models\Account;
use Modules\Finance\Models\VatTransaction;
use Modules\Finance\Services\AuditService;
use Modules\Finance\Services\Ledger;
use Modules\Finance\Services\PostingService;
use Modules\Finance\Services\VatCalculationService;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Services\InventoryService;
use Modules\Purchasing\Exceptions\PurchasingException;
use Modules\Purchasing\Models\Bill;
use Modules\Purchasing\Models\BillItem;
use Modules\Purchasing\Models\GoodsReceived;
use Modules\Purchasing\Models\GoodsReceivedItem;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Models\PurchaseOrderItem;
use Modules\Purchasing\Services\Concerns\PurchasingHelpers;

/**
 * Supplier bills and three-way matching (purchase order - goods received - supplier invoice).
 *
 * Posting a bill:
 *   matched product line  Dr GRNI at the received cost, Dr/Cr Purchase Price Variance for the price difference
 *   direct product line   stock received into the bill's location, Dr Inventory
 *   service / expense     Dr the line's expense account
 *   claimable input VAT   Dr VAT Input (standard-rated, VAT-registered business only)
 *   withholding tax       Cr Withholding Tax Payable (deducted from what is paid to the supplier)
 *                         Cr Accounts Payable (supplier) for the amount payable
 * Input VAT goes to the VAT register under the supplier's invoice number and KRA PIN.
 */
class BillService
{
    use PurchasingHelpers;

    public function __construct(
        protected PostingService $posting,
        protected VatCalculationService $vat,
        protected InventoryService $inventory,
        protected AuditService $audit,
        protected Settings $settings,
        protected PurchaseOrderService $orders,
        protected GoodsReceiptService $receipts,
    ) {
    }

    /**
     * Prefill a bill with everything received but not yet billed on a GRN.
     *
     * @return array{data: array<string, mixed>, lines: list<array<string, mixed>>}
     */
    public function fromGoodsReceived(GoodsReceived $grn): array
    {
        if (! $grn->isPosted()) {
            throw new PurchasingException("Goods received note {$grn->number} is not posted; only received goods can be billed.");
        }

        return [
            'data' => $this->headerDefaults($grn->supplier, [
                'purchase_order_id' => $grn->purchase_order_id,
                'goods_received_id' => $grn->id,
                'location_id' => $grn->location_id,
            ]),
            'lines' => $this->grnLines($grn),
        ];
    }

    /**
     * Prefill a bill from a purchase order: unbilled received goods (from all its GRNs) plus
     * unbilled service lines.
     *
     * @return array{data: array<string, mixed>, lines: list<array<string, mixed>>}
     */
    public function fromPurchaseOrder(PurchaseOrder $order): array
    {
        $lines = [];

        foreach ($order->goodsReceipts()->where('status', GoodsReceived::STATUS_POSTED)->orderBy('id')->get() as $grn) {
            array_push($lines, ...$this->grnLines($grn));
        }

        foreach ($order->items()->with('product')->get() as $item) {
            if (! $item->isStockItem() && $item->outstandingToBill() > 0) {
                $lines[] = [
                    'line_type' => BillItem::TYPE_PRODUCT,
                    'purchase_order_item_id' => $item->id,
                    'goods_received_item_id' => null,
                    'product_id' => $item->product_id,
                    'account_id' => null,
                    'description' => $item->description,
                    'quantity' => $item->outstandingToBill(),
                    'unit_cost' => (float) $item->unit_cost,
                    'discount_percent' => (float) $item->discount_percent,
                    'tax_category' => $item->tax_category,
                ];
            }
        }

        return [
            'data' => $this->headerDefaults($order->supplier, [
                'purchase_order_id' => $order->id,
                'location_id' => $order->location_id,
            ]),
            'lines' => $lines,
        ];
    }

    /**
     * Create or update a draft bill.
     *
     * @param array<string, mixed> $data supplier_id, purchase_order_id, goods_received_id, location_id,
     *     supplier_invoice_number, supplier_invoice_date, bill_date, due_date, withholding_tax_amount, notes
     * @param array<int, array<string, mixed>> $lines line_type, product_id, account_id, purchase_order_item_id,
     *     goods_received_item_id, description, quantity, unit_cost, discount_percent, tax_category
     */
    public function save(array $data, array $lines, ?Bill $bill = null): Bill
    {
        if ($bill && ! $bill->isDraft()) {
            throw new PurchasingException("Bill {$bill->number} is {$bill->statusLabel()} and can no longer be edited. Void it and enter a new bill instead.");
        }

        $supplier = Supplier::query()->find($data['supplier_id'] ?? null);

        if (! $supplier) {
            throw new PurchasingException('Choose the supplier who issued the invoice.');
        }

        $invoiceNumber = trim((string) ($data['supplier_invoice_number'] ?? ''));

        if ($invoiceNumber === '') {
            throw new PurchasingException("Enter the supplier's invoice number exactly as printed on their tax invoice.");
        }

        $this->assertUniqueInvoiceNumber($supplier, $invoiceNumber, $bill?->id);

        $prepared = $this->prepareLines($lines, $supplier);

        if ($prepared === []) {
            throw new PurchasingException('Add at least one line with a quantity to the bill.');
        }

        $invoiceDate = Carbon::parse($data['supplier_invoice_date'] ?? today());
        $billDate = Carbon::parse(($data['bill_date'] ?? null) ?: $invoiceDate);
        $dueDate = filled($data['due_date'] ?? null)
            ? Carbon::parse($data['due_date'])
            : $invoiceDate->copy()->addDays($this->termsDays($supplier));

        if ($dueDate->lt($invoiceDate)) {
            throw new PurchasingException('The due date cannot be before the supplier invoice date.');
        }

        $locationId = ($data['location_id'] ?? null) ?: null;

        if ($locationId && ! Location::query()->whereKey($locationId)->exists()) {
            throw new PurchasingException('The selected receiving location was not found.');
        }

        return DB::transaction(function () use ($data, $prepared, $bill, $supplier, $invoiceNumber, $invoiceDate, $billDate, $dueDate, $locationId) {
            $header = [
                'supplier_id' => $supplier->id,
                'purchase_order_id' => ($data['purchase_order_id'] ?? null) ?: null,
                'goods_received_id' => ($data['goods_received_id'] ?? null) ?: null,
                'location_id' => $locationId,
                'supplier_invoice_number' => $invoiceNumber,
                'supplier_invoice_date' => $invoiceDate->toDateString(),
                'bill_date' => $billDate->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'withholding_tax_amount' => Money::round($data['withholding_tax_amount'] ?? 0),
                'notes' => $data['notes'] ?? null,
            ];

            if ($bill) {
                $bill->fill($header)->save();
                $bill->items()->delete();
            } else {
                $bill = Bill::create($header + [
                    'number' => DocumentNumber::next('BILL', $billDate),
                    'created_by' => auth()->id(),
                ]);
                $this->audit->record($bill, 'created', "Bill {$bill->number} drafted for supplier invoice {$invoiceNumber}");
            }

            $totals = ['subtotal' => 0.0, 'discount_total' => 0.0, 'vat_total' => 0.0, 'total' => 0.0];

            foreach ($prepared as $index => $line) {
                $discount = $line['discount'];
                unset($line['discount']);
                $bill->items()->create($line + ['line_no' => $index + 1]);

                $totals['subtotal'] += $line['net_amount'];
                $totals['discount_total'] += $discount;
                $totals['vat_total'] += $line['vat_amount'];
                $totals['total'] += $line['total_amount'];
            }

            $totals = array_map(fn ($v) => Money::round($v), $totals);
            $wht = Money::round($bill->withholding_tax_amount);

            if ($wht < 0 || $wht >= $totals['total']) {
                throw new PurchasingException('Withholding tax must be zero or more and less than the bill total.');
            }

            $payable = Money::round($totals['total'] - $wht);
            $bill->forceFill($totals + ['amount_payable' => $payable, 'amount_paid' => 0, 'balance_due' => $payable])->save();

            return $bill->refresh()->load('items');
        });
    }

    /**
     * Post a draft bill to Accounts Payable (see class doc for the entry).
     */
    public function post(Bill $bill): Bill
    {
        return DB::transaction(function () use ($bill) {
            $bill = Bill::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($bill->getKey());

            if (! $bill->isDraft()) {
                throw new PurchasingException("Bill {$bill->number} has already been posted ({$bill->statusLabel()}).");
            }

            $supplier = $bill->supplier;
            $items = $bill->items()->with('product')->get();

            if ($items->isEmpty() || (float) $bill->total <= 0) {
                throw new PurchasingException("Bill {$bill->number} has no lines with a value.");
            }

            $this->assertUniqueInvoiceNumber($supplier, $bill->supplier_invoice_number, $bill->id);

            $vatRegistered = (bool) $this->settings->get('company.vat_registered', true);
            $ledger = app(Ledger::class);
            $lines = [];
            $claimableVat = 0.0;
            $touchedOrders = [];
            $touchedReceipts = [];

            foreach ($items as $item) {
                $label = $item->description ?: ($item->product?->name ?? 'Line ' . $item->line_no);
                $quantity = (float) $item->quantity;
                $vat = (float) $item->vat_amount;
                $claimable = $vatRegistered && $item->tax_category === VatCalculationService::STANDARD ? $vat : 0.0;
                $claimableVat += $claimable;

                // Cost of the line to the business: net plus any VAT that cannot be reclaimed.
                $cost = Money::round((float) $item->net_amount + $vat - $claimable);
                $variance = 0.0;
                $matched = null;

                if ($item->goods_received_item_id) {
                    [$matched, $grnId, $orderId] = $this->matchReceipt($item, $bill, $supplier);
                    $touchedReceipts[$grnId] = true;
                    $orderId && $touchedOrders[$orderId] = true;

                    $lines[] = ['account' => 'grni', 'debit' => $matched, 'party' => $supplier, 'description' => "Cleared GRNI: {$label}"];
                    $variance = Money::round($cost - $matched);
                } elseif ($item->line_type === BillItem::TYPE_PRODUCT && $item->product?->isStockItem()) {
                    if (! $bill->location_id) {
                        throw new PurchasingException("Bill {$bill->number}: choose the location that received {$item->product->name}, or match the line to a goods received note.");
                    }

                    if ($item->purchase_order_item_id) {
                        $orderId = $this->bookAgainstOrderLine($item, $supplier, receiving: true);
                        $touchedOrders[$orderId] = true;
                    }

                    $unitCost = $quantity > 0 ? round($cost / $quantity, 4) : 0.0;
                    $movement = $this->inventory->receive(
                        $item->product, $bill->location_id, $quantity, $unitCost,
                        'purchase_receipt', $bill, $bill->number, "Supplier invoice {$bill->supplier_invoice_number}", $bill->bill_date,
                    );
                    $stockValue = Money::round((float) ($movement?->total_cost ?? 0));

                    $lines[] = ['account' => 'inventory', 'debit' => $stockValue, 'description' => "Stock: {$label}"];
                    $variance = Money::round($cost - $stockValue); // rounding of the unit cost only
                } else {
                    if ($item->purchase_order_item_id) {
                        $orderId = $this->bookAgainstOrderLine($item, $supplier, receiving: false);
                        $touchedOrders[$orderId] = true;
                    }

                    $account = $item->account_id ?: $ledger->account('general_expense')->id;
                    $lines[] = ['account' => (int) $account, 'debit' => $cost, 'description' => $label];
                }

                if (abs($variance) >= 0.005) {
                    $lines[] = ['account' => 'purchase_price_variance', 'debit' => $variance, 'description' => "Price variance: {$label}"];
                }

                $item->forceFill(['matched_value' => $matched, 'price_variance' => $variance])->save();
            }

            $claimableVat = Money::round($claimableVat);
            $wht = Money::round($bill->withholding_tax_amount);
            $payable = Money::round((float) $bill->total - $wht);

            $lines[] = ['account' => 'vat_input', 'debit' => $claimableVat, 'description' => "Input VAT - {$supplier->name} invoice {$bill->supplier_invoice_number}"];
            $lines[] = ['account' => 'wht_payable', 'credit' => $wht, 'description' => "Withholding tax on {$bill->supplier_invoice_number}"];
            $lines[] = ['account' => 'accounts_payable', 'credit' => $payable, 'party' => $supplier, 'description' => "{$supplier->name} invoice {$bill->supplier_invoice_number}"];

            $entry = $this->posting->post(
                date: $bill->bill_date,
                description: "Bill {$bill->number}: {$supplier->name} invoice {$bill->supplier_invoice_number}",
                lines: $lines,
                source: $bill,
                reference: $bill->supplier_invoice_number,
                branchId: $bill->branch_id,
            );

            if ($vatRegistered) {
                $byCategory = $this->vat->summarise($items->map(fn (BillItem $i) => [
                    'tax_category' => $i->tax_category,
                    'net' => (float) $i->net_amount,
                    'vat' => (float) $i->vat_amount,
                ]));

                $this->vat->record(
                    VatTransaction::INPUT, $bill, $bill->bill_date, $bill->supplier_invoice_number, $byCategory,
                    $supplier->name, $supplier->kra_pin, $entry->id,
                );
            }

            $bill->forceFill([
                'status' => Bill::STATUS_POSTED,
                'amount_payable' => $payable,
                'amount_paid' => 0,
                'balance_due' => $payable,
                'journal_entry_id' => $entry->id,
                'posted_by' => auth()->id(),
                'posted_at' => now(),
            ])->save();

            $this->refreshLinkedDocuments(array_keys($touchedReceipts), array_keys($touchedOrders));

            $this->audit->record($bill, 'posted', "Posted {$entry->number}; payable " . Money::format($payable));

            return $bill->refresh();
        });
    }

    /**
     * Void a posted bill that has no payments: reverse the ledger, VAT and any stock it received,
     * and release the matched GRN / PO quantities.
     */
    public function void(Bill $bill, string $reason): Bill
    {
        return DB::transaction(function () use ($bill, $reason) {
            $bill = Bill::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($bill->getKey());

            if ($bill->status === Bill::STATUS_VOID) {
                throw new PurchasingException("Bill {$bill->number} is already void.");
            }

            if (in_array($bill->status, [Bill::STATUS_PARTIALLY_PAID, Bill::STATUS_PAID], true) || $bill->paidFromAllocations() > 0) {
                throw new PurchasingException("Bill {$bill->number} has payments allocated to it. Void the supplier payments first.");
            }

            if ($bill->status === Bill::STATUS_POSTED) {
                $touchedOrders = [];
                $touchedReceipts = [];

                $this->posting->reverseForSource($bill, "Void: {$reason}");
                $this->vat->reverseForSource($bill, today(), $bill->supplier_invoice_number . '-VOID');
                $this->reverseStockFor($bill, $bill->number, today(), $bill->branch_id, "Void of {$bill->number}: {$reason}");

                foreach ($bill->items()->with('product')->get() as $item) {
                    $quantity = (float) $item->quantity;

                    if ($item->goods_received_item_id && ($grnItem = GoodsReceivedItem::query()->lockForUpdate()->find($item->goods_received_item_id))) {
                        $grnItem->forceFill([
                            'quantity_billed' => max(0, round((float) $grnItem->quantity_billed - $quantity, 3)),
                            'value_billed' => max(0, Money::round((float) $grnItem->value_billed - (float) $item->matched_value)),
                        ])->save();
                        $touchedReceipts[$grnItem->goods_received_id] = true;
                    }

                    if ($item->purchase_order_item_id && ($poItem = PurchaseOrderItem::query()->lockForUpdate()->find($item->purchase_order_item_id))) {
                        $changes = ['quantity_billed' => max(0, round((float) $poItem->quantity_billed - $quantity, 3))];

                        if (! $item->goods_received_item_id && $item->line_type === BillItem::TYPE_PRODUCT && $item->product?->isStockItem()) {
                            $changes['quantity_received'] = max(0, round((float) $poItem->quantity_received - $quantity, 3));
                        }

                        $poItem->forceFill($changes)->save();
                        $touchedOrders[$poItem->purchase_order_id] = true;
                    }
                }

                $this->refreshLinkedDocuments(array_keys($touchedReceipts), array_keys($touchedOrders));
            }

            $bill->forceFill([
                'status' => Bill::STATUS_VOID,
                'balance_due' => 0,
                'voided_by' => auth()->id(),
                'voided_at' => now(),
                'void_reason' => mb_substr($reason, 0, 255),
            ])->save();

            $this->audit->record($bill, 'voided', $reason);

            return $bill;
        });
    }

    /** Recompute amount paid / balance / status from live payment allocations. */
    public function refreshPaymentStatus(Bill $bill): Bill
    {
        if (! in_array($bill->status, [Bill::STATUS_POSTED, Bill::STATUS_PARTIALLY_PAID, Bill::STATUS_PAID], true)) {
            return $bill;
        }

        $paid = $bill->paidFromAllocations();
        $balance = Money::round((float) $bill->amount_payable - $paid);

        $bill->forceFill([
            'amount_paid' => $paid,
            'balance_due' => max(0, $balance),
            'status' => match (true) {
                $balance <= 0.004 => Bill::STATUS_PAID,
                $paid > 0 => Bill::STATUS_PARTIALLY_PAID,
                default => Bill::STATUS_POSTED,
            },
        ])->save();

        return $bill;
    }

    public function assertUniqueInvoiceNumber(Supplier $supplier, string $invoiceNumber, ?int $ignoreBillId = null): void
    {
        $normalised = mb_strtoupper(preg_replace('/\s+/', '', $invoiceNumber));

        $duplicate = Bill::query()->withoutGlobalScopes()
            ->where('supplier_id', $supplier->id)
            ->where('status', '!=', Bill::STATUS_VOID)
            ->when($ignoreBillId, fn ($q) => $q->whereKeyNot($ignoreBillId))
            ->get(['id', 'number', 'supplier_invoice_number'])
            ->first(fn (Bill $b) => mb_strtoupper(preg_replace('/\s+/', '', (string) $b->supplier_invoice_number)) === $normalised);

        if ($duplicate) {
            throw new PurchasingException("Invoice {$invoiceNumber} from {$supplier->name} is already recorded as bill {$duplicate->number}. A supplier invoice can only be billed once.");
        }
    }

    /**
     * Match a bill line to its GRN line: validate quantity and return the GRNI value it clears.
     *
     * @return array{0: float, 1: int, 2: int|null} [matched value, GRN id, PO id]
     */
    protected function matchReceipt(BillItem $item, Bill $bill, Supplier $supplier): array
    {
        $grnItem = GoodsReceivedItem::query()->lockForUpdate()->find($item->goods_received_item_id);
        $grn = $grnItem ? GoodsReceived::query()->withoutGlobalScopes()->find($grnItem->goods_received_id) : null;

        if (! $grnItem || ! $grn || ! $grn->isPosted()) {
            throw new PurchasingException("Line {$item->line_no}: the goods received note it is matched to is not posted (or was voided).");
        }

        if ((int) $grn->supplier_id !== (int) $supplier->id) {
            throw new PurchasingException("Line {$item->line_no}: goods received note {$grn->number} is from a different supplier.");
        }

        if ((int) $grnItem->product_id !== (int) $item->product_id) {
            throw new PurchasingException("Line {$item->line_no}: the product does not match line {$grnItem->line_no} of {$grn->number}.");
        }

        $quantity = (float) $item->quantity;
        $outstanding = $grnItem->outstandingToBill();

        if ($quantity > $outstanding + 0.0005) {
            throw new PurchasingException(sprintf(
                '%s: billing %s is more than the %s received and not yet billed on %s.',
                $item->product?->name ?? 'Line ' . $item->line_no, $this->formatQty($quantity), $this->formatQty($outstanding), $grn->number,
            ));
        }

        // The last part billed clears exactly what is left, so GRNI reaches zero to the cent.
        $matched = abs($quantity - $outstanding) < 0.0005
            ? Money::round((float) $grnItem->line_total - (float) $grnItem->value_billed)
            : Money::round($quantity * (float) $grnItem->unit_cost);

        $grnItem->forceFill([
            'quantity_billed' => round((float) $grnItem->quantity_billed + $quantity, 3),
            'value_billed' => Money::round((float) $grnItem->value_billed + $matched),
        ])->save();

        $orderId = null;

        if ($grnItem->purchase_order_item_id && ($poItem = PurchaseOrderItem::query()->lockForUpdate()->find($grnItem->purchase_order_item_id))) {
            $poItem->forceFill(['quantity_billed' => round((float) $poItem->quantity_billed + $quantity, 3)])->save();
            $orderId = (int) $poItem->purchase_order_id;
        }

        return [$matched, (int) $grn->id, $orderId];
    }

    /**
     * Bill a PO line without a GRN (services, or goods received on the bill itself).
     * Returns the purchase order id.
     */
    protected function bookAgainstOrderLine(BillItem $item, Supplier $supplier, bool $receiving): int
    {
        $poItem = PurchaseOrderItem::query()->lockForUpdate()->find($item->purchase_order_item_id);
        $order = $poItem ? PurchaseOrder::query()->withoutGlobalScopes()->find($poItem->purchase_order_id) : null;

        if (! $poItem || ! $order) {
            throw new PurchasingException("Line {$item->line_no}: the purchase order line it refers to no longer exists.");
        }

        if ((int) $order->supplier_id !== (int) $supplier->id) {
            throw new PurchasingException("Line {$item->line_no}: purchase order {$order->number} is for a different supplier.");
        }

        if (! $order->isOpen()) {
            throw new PurchasingException("Purchase order {$order->number} is \"{$order->statusLabel()}\"; it cannot be billed.");
        }

        $quantity = (float) $item->quantity;
        $done = $receiving ? (float) $poItem->quantity_received : (float) $poItem->quantity_billed;
        $allowed = $this->allowedQuantity((float) $poItem->quantity, $done);

        if ($quantity > $allowed + 0.0005) {
            throw new PurchasingException(sprintf(
                '%s: billing %s is more than the %s still outstanding on purchase order %s.',
                $item->product?->name ?? 'Line ' . $item->line_no, $this->formatQty($quantity), $this->formatQty(max(0, $allowed)), $order->number,
            ));
        }

        $changes = ['quantity_billed' => round((float) $poItem->quantity_billed + $quantity, 3)];

        if ($receiving) {
            $changes['quantity_received'] = round((float) $poItem->quantity_received + $quantity, 3);
        }

        $poItem->forceFill($changes)->save();

        return (int) $order->id;
    }

    /**
     * @param list<int> $receiptIds
     * @param list<int> $orderIds
     */
    protected function refreshLinkedDocuments(array $receiptIds, array $orderIds): void
    {
        foreach (GoodsReceived::query()->withoutGlobalScopes()->whereKey($receiptIds)->get() as $grn) {
            $this->receipts->refreshBillingStatus($grn);
        }

        foreach (PurchaseOrder::query()->withoutGlobalScopes()->whereKey($orderIds)->get() as $order) {
            $this->orders->refreshStatus($order);
        }
    }

    /** @return list<array<string, mixed>> */
    protected function grnLines(GoodsReceived $grn): array
    {
        return $grn->items()->with(['product', 'purchaseOrderItem'])->get()
            ->filter(fn (GoodsReceivedItem $i) => $i->outstandingToBill() > 0)
            ->map(fn (GoodsReceivedItem $i) => [
                'line_type' => BillItem::TYPE_PRODUCT,
                'goods_received_item_id' => $i->id,
                'purchase_order_item_id' => $i->purchase_order_item_id,
                'product_id' => $i->product_id,
                'account_id' => null,
                'description' => $i->description,
                'quantity' => $i->outstandingToBill(),
                'unit_cost' => (float) $i->unit_cost,
                'discount_percent' => 0,
                'tax_category' => $i->purchaseOrderItem?->tax_category ?? $i->tax_category,
            ])->values()->all();
    }

    /** @return array<string, mixed> */
    protected function headerDefaults(?Supplier $supplier, array $extra): array
    {
        $today = today();

        return $extra + [
            'supplier_id' => $supplier?->id,
            'supplier_invoice_date' => $today->toDateString(),
            'bill_date' => $today->toDateString(),
            'due_date' => $today->copy()->addDays($supplier ? $this->termsDays($supplier) : 30)->toDateString(),
            'withholding_tax_amount' => 0,
        ];
    }

    public function termsDays(Supplier $supplier): int
    {
        return (int) ($supplier->payment_terms_days ?? $this->settings->get('purchasing.payment_terms_days', 30));
    }

    /**
     * @param array<int, array<string, mixed>> $lines
     * @return list<array<string, mixed>>
     */
    protected function prepareLines(array $lines, Supplier $supplier): array
    {
        $prepared = [];

        foreach (array_values($lines) as $index => $line) {
            $row = $index + 1;
            $quantity = round((float) ($line['quantity'] ?? 0), 3);
            $type = ($line['line_type'] ?? null) ?: (filled($line['product_id'] ?? null) || filled($line['goods_received_item_id'] ?? null) ? BillItem::TYPE_PRODUCT : BillItem::TYPE_EXPENSE);

            if ($quantity == 0.0) {
                continue; // prefilled lines not on this invoice
            }

            if (! array_key_exists($type, BillItem::TYPES)) {
                throw new PurchasingException("Line {$row}: unknown line type \"{$type}\".");
            }

            $grnItem = filled($line['goods_received_item_id'] ?? null) ? GoodsReceivedItem::query()->with('goodsReceived')->find($line['goods_received_item_id']) : null;

            if (filled($line['goods_received_item_id'] ?? null) && (! $grnItem || (int) $grnItem->goodsReceived?->supplier_id !== (int) $supplier->id)) {
                throw new PurchasingException("Line {$row}: the matched goods received line was not found for this supplier.");
            }

            $productId = $grnItem?->product_id ?? ($line['product_id'] ?? null);
            $product = $type === BillItem::TYPE_PRODUCT ? Product::query()->find($productId) : null;
            $accountId = ($line['account_id'] ?? null) ?: null;

            if ($type === BillItem::TYPE_PRODUCT && ! $product) {
                throw new PurchasingException("Line {$row}: choose a product (or change the line to an expense line).");
            }

            if ($type === BillItem::TYPE_EXPENSE) {
                $account = Account::query()->find($accountId);

                if (! $account || ! $account->is_postable || ! $account->is_active) {
                    throw new PurchasingException("Line {$row}: choose an active expense account.");
                }

                if (in_array($account->system_key, ['accounts_payable', 'grni', 'vat_input', 'inventory'], true) || $account->is_cash_account) {
                    throw new PurchasingException("Line {$row}: {$account->name} is a control account and cannot be used on a bill line.");
                }
            }

            $name = $product?->name ?? ($line['description'] ?? 'Line ' . $row);

            if ($quantity < 0) {
                throw new PurchasingException("Line {$row} ({$name}): the quantity cannot be negative. Record supplier credits as a separate document.");
            }

            $unitCost = round((float) ($line['unit_cost'] ?? 0), 4);

            if ($unitCost < 0) {
                throw new PurchasingException("Line {$row} ({$name}): the unit cost cannot be negative.");
            }

            $discount = (float) ($line['discount_percent'] ?? 0);

            if ($discount < 0 || $discount > 100) {
                throw new PurchasingException("Line {$row} ({$name}): the discount must be between 0% and 100%.");
            }

            $category = $this->assertTaxCategory(($line['tax_category'] ?? null) ?: ($product?->tax_category ?? VatCalculationService::STANDARD));

            $prepared[] = [
                'line_type' => $type,
                'product_id' => $product?->id,
                'account_id' => $type === BillItem::TYPE_EXPENSE || ($product && ! $product->isStockItem()) ? $accountId : null,
                'purchase_order_item_id' => $grnItem?->purchase_order_item_id ?? (($line['purchase_order_item_id'] ?? null) ?: null),
                'goods_received_item_id' => $grnItem?->id,
                'description' => ($line['description'] ?? null) ?: ($product?->name ?? 'Expense'),
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'discount_percent' => $discount,
                'tax_category' => $category,
            ] + $this->lineAmounts($quantity, $unitCost, $discount, $category);
        }

        return $prepared;
    }
}
