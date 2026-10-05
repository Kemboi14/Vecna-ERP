<?php

namespace Modules\Sales\Services;

use App\Models\Scopes\BranchScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\DocumentNumber;
use Modules\Core\Support\Money;
use Modules\Finance\Models\VatTransaction;
use Modules\Finance\Services\AuditService;
use Modules\Finance\Services\PostingService;
use Modules\Finance\Services\VatCalculationService;
use Modules\Inventory\Services\InventoryService;
use Modules\Sales\Exceptions\SalesException;
use Modules\Sales\Models\CreditNote;
use Modules\Sales\Models\CreditNoteItem;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\InvoiceItem;
use Modules\Sales\Support\SalesDefaults;

/**
 * Credit notes against issued invoices (VAT Act s.16: credit notes must reference the invoice).
 *
 * Ledger:
 *   Dr Sales Returns (net) + Dr VAT Output (VAT) / Cr Accounts Receivable (customer, gross)
 *   if goods come back: Dr Inventory / Cr COGS at the cost frozen on the invoice line.
 *
 * The credit reduces the invoice balance; any part above the open balance (e.g. the invoice
 * was already paid) remains as a credit on the customer's account.
 */
class CreditNoteService
{
    public function __construct(
        protected PostingService $posting,
        protected VatCalculationService $vat,
        protected InventoryService $inventory,
        protected AuditService $audit,
    ) {
    }

    /**
     * @param array<int, array{invoice_item_id: int, quantity: float, restock?: bool}> $lines empty = credit everything not yet credited
     */
    public function create(
        Invoice $invoice,
        string $reason,
        array $lines = [],
        \DateTimeInterface|string|null $date = null,
        ?int $restockLocationId = null,
        ?string $notes = null,
    ): CreditNote {
        if (trim($reason) === '') {
            throw new SalesException('Give a reason for the credit note.');
        }

        $creditDate = SalesDefaults::date($date);
        $restockLocationId = SalesDefaults::location($restockLocationId);

        return DB::transaction(function () use ($invoice, $reason, $lines, $creditDate, $restockLocationId, $notes) {
            /** @var Invoice $invoice */
            $invoice = Invoice::query()->withoutGlobalScope(BranchScope::class)->lockForUpdate()->findOrFail($invoice->getKey());

            if (! $invoice->isPosted()) {
                throw new SalesException("Credit notes can only be raised against issued invoices; {$invoice->displayNumber()} is {$invoice->statusLabel()}.");
            }

            if ($creditDate->lt($invoice->issue_date)) {
                throw new SalesException('A credit note cannot be dated before its invoice.');
            }

            $this->posting->assertPeriodOpen($creditDate);

            $items = $invoice->items()->with('product')->get()->keyBy('id');
            $requested = $lines === []
                ? $items->filter(fn (InvoiceItem $i) => $i->remainingQuantity() > 0)
                    ->map(fn (InvoiceItem $i) => ['invoice_item_id' => $i->id, 'quantity' => $i->remainingQuantity()])->values()->all()
                : $lines;

            $prepared = [];

            foreach ($requested as $line) {
                $qty = round((float) ($line['quantity'] ?? 0), 3);

                if ($qty == 0.0) {
                    continue;
                }

                /** @var InvoiceItem|null $item */
                $item = $items->get((int) ($line['invoice_item_id'] ?? 0));

                if (! $item) {
                    throw new SalesException("The credited line does not belong to invoice {$invoice->number}.");
                }

                if ($qty < 0) {
                    throw new SalesException("{$item->description}: the credited quantity must be positive.");
                }

                $remaining = $item->remainingQuantity();

                if ($qty > $remaining + 0.0005) {
                    throw new SalesException(sprintf(
                        '%s: only %s of %s can still be credited (%s already credited).',
                        $item->description, rtrim(rtrim(number_format($remaining, 3), '0'), '.'),
                        rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.'),
                        rtrim(rtrim(number_format((float) $item->quantity_credited, 3), '0'), '.'),
                    ));
                }

                $restock = ($line['restock'] ?? true) && $restockLocationId !== null && $item->isStockLine();
                $prepared[] = $this->creditLine($item, $qty, abs($qty - $remaining) < 0.0005, $restock);
            }

            if ($prepared === []) {
                throw new SalesException('Choose at least one line and quantity to credit.');
            }

            $subtotal = Money::round(array_sum(array_column($prepared, 'net_amount')));
            $vatTotal = Money::round(array_sum(array_column($prepared, 'vat_amount')));
            $total = Money::round(array_sum(array_column($prepared, 'line_total')));

            if ($total > $invoice->uncreditedAmount() + 0.005) {
                throw new SalesException(sprintf(
                    'The credit (%s) exceeds the uncredited amount of invoice %s (%s).',
                    Money::format($total), $invoice->number, Money::format($invoice->uncreditedAmount()),
                ));
            }

            $customer = $invoice->customer;
            $number = DocumentNumber::next('CN', $creditDate);
            $openBefore = (float) $invoice->balance_due;

            $creditNote = new CreditNote([
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'branch_id' => $invoice->branch_id,
                'restock_location_id' => $restockLocationId,
                'credit_date' => $creditDate->toDateString(),
                'reason' => mb_substr(trim($reason), 0, 255),
                'notes' => $notes,
            ]);
            $creditNote->forceFill([
                'number' => $number,
                'status' => CreditNote::STATUS_ISSUED,
                'prices_include_vat' => $invoice->prices_include_vat,
                'subtotal' => $subtotal,
                'vat_total' => $vatTotal,
                'total' => $total,
                'amount_applied' => Money::round(min($total, $openBefore)),
                'customer_name' => $invoice->customer_name ?? $customer->name,
                'customer_kra_pin' => $invoice->customer_kra_pin ?? $customer->kra_pin,
                'customer_address' => $invoice->customer_address ?? CreditNote::addressOf($customer),
                'created_by' => auth()->id(),
                'issued_at' => now(),
                'issued_by' => auth()->id(),
            ])->save();

            $costTotal = 0.0;

            foreach ($prepared as $index => $line) {
                $item = $line['item'];
                $row = new CreditNoteItem([
                    'invoice_item_id' => $item->id,
                    'line_no' => $index + 1,
                    'product_id' => $item->product_id,
                    'description' => $item->description,
                    'quantity' => $line['quantity'],
                    'unit_price' => $item->unit_price,
                    'discount_percent' => $item->discount_percent,
                    'tax_category' => $item->tax_category,
                    'vat_rate' => $item->vat_rate,
                    'net_amount' => $line['net_amount'],
                    'vat_amount' => $line['vat_amount'],
                    'line_total' => $line['line_total'],
                    'restock' => $line['restock'],
                ]);

                if ($line['restock']) {
                    $unitCost = (float) $item->unit_cost;
                    $this->inventory->receive(
                        $item->product, $restockLocationId, $line['quantity'], $unitCost, 'sale_return',
                        $creditNote, $number, "Credit note {$number} for {$invoice->number}", $creditDate,
                    );
                    $lineCost = Money::round($line['quantity'] * $unitCost);
                    $row->forceFill(['unit_cost' => $unitCost, 'cost_total' => $lineCost]);
                    $costTotal += $lineCost;
                }

                $creditNote->items()->save($row);
                $item->forceFill(['quantity_credited' => round((float) $item->quantity_credited + $line['quantity'], 3)])->save();
            }

            $costTotal = Money::round($costTotal);

            $ledgerLines = [
                ['account' => 'sales_returns', 'debit' => $subtotal, 'description' => "Credit note {$number} on {$invoice->number}"],
                ['account' => 'vat_output', 'debit' => $vatTotal, 'description' => "Output VAT reversed {$number}"],
                ['account' => 'accounts_receivable', 'credit' => $total, 'party' => $customer, 'description' => "Credit note {$number} - {$customer->name}"],
            ];

            if ($costTotal > 0) {
                $ledgerLines[] = ['account' => 'inventory', 'debit' => $costTotal, 'description' => "Goods returned {$number}"];
                $ledgerLines[] = ['account' => 'cogs', 'credit' => $costTotal, 'description' => "Cost of returns {$number}"];
            }

            $entry = $this->posting->post(
                date: $creditDate,
                description: "Credit note {$number} for invoice {$invoice->number} - {$customer->name}",
                lines: $ledgerLines,
                source: $creditNote,
                reference: $number,
                branchId: $creditNote->branch_id,
            );

            $this->vat->record(
                VatTransaction::OUTPUT, $creditNote, $creditDate, $number,
                $this->vat->summarise(array_map(fn ($l) => [
                    'tax_category' => $l['item']->tax_category, 'net' => $l['net_amount'], 'vat' => $l['vat_amount'],
                ], $prepared)),
                $creditNote->customer_name, $creditNote->customer_kra_pin, $entry->id, -1,
            );

            $creditNote->forceFill(['journal_entry_id' => $entry->id, 'cost_total' => $costTotal])->save();
            $invoice->refreshStatus();

            $this->audit->record($creditNote, 'issued', sprintf('Credit %s against invoice %s: %s', Money::format($total), $invoice->number, $reason));
            $this->audit->record($invoice, 'credited', sprintf('Credit note %s for %s', $number, Money::format($total)));

            return $creditNote->refresh()->load('items');
        });
    }

    /**
     * Void a credit note: reverse its ledger entry, VAT and any restocked goods.
     */
    public function void(CreditNote $creditNote, string $reason): CreditNote
    {
        if (trim($reason) === '') {
            throw new SalesException('Give a reason for voiding the credit note.');
        }

        return DB::transaction(function () use ($creditNote, $reason) {
            $creditNote = CreditNote::query()->withoutGlobalScope(BranchScope::class)->lockForUpdate()->findOrFail($creditNote->getKey());

            if ($creditNote->isVoid()) {
                throw new SalesException("Credit note {$creditNote->number} is already void.");
            }

            $this->posting->reverseForSource($creditNote, "Void: {$reason}");
            $this->vat->reverseForSource($creditNote, now(), "{$creditNote->number}-VOID");
            $this->inventory->reverseFor($creditNote, "Void of credit note {$creditNote->number}");

            foreach ($creditNote->items()->with('invoiceItem')->get() as $row) {
                $item = $row->invoiceItem;
                $item?->forceFill(['quantity_credited' => max(0, round((float) $item->quantity_credited - (float) $row->quantity, 3))])->save();
            }

            $creditNote->forceFill([
                'status' => CreditNote::STATUS_VOID,
                'voided_at' => now(),
                'voided_by' => auth()->id(),
                'void_reason' => mb_substr(trim($reason), 0, 255),
            ])->save();

            Invoice::query()->withoutGlobalScope(BranchScope::class)->find($creditNote->invoice_id)?->refreshStatus();

            $this->audit->record($creditNote, 'voided', $reason);

            return $creditNote->refresh();
        });
    }

    /**
     * Amounts for crediting $qty of an invoice line. A final credit of a line takes exactly what is
     * left, so crediting a line in parts never leaves or over-credits a cent.
     *
     * @return array{item: InvoiceItem, quantity: float, net_amount: float, vat_amount: float, line_total: float, restock: bool}
     */
    protected function creditLine(InvoiceItem $item, float $qty, bool $isFinal, bool $restock): array
    {
        if ($isFinal) {
            $already = CreditNoteItem::query()
                ->where('invoice_item_id', $item->id)
                ->whereHas('creditNote', fn ($q) => $q->withoutGlobalScope(BranchScope::class)->where('status', CreditNote::STATUS_ISSUED))
                ->selectRaw('coalesce(sum(net_amount), 0) as net, coalesce(sum(vat_amount), 0) as vat')
                ->first();
            $net = Money::round((float) $item->net_amount - (float) $already->net);
            $vat = Money::round((float) $item->vat_amount - (float) $already->vat);
        } else {
            $ratio = $qty / (float) $item->quantity;
            $net = Money::round((float) $item->net_amount * $ratio);
            $vat = Money::round((float) $item->vat_amount * $ratio);
        }

        return [
            'item' => $item,
            'quantity' => $qty,
            'net_amount' => $net,
            'vat_amount' => $vat,
            'line_total' => Money::round($net + $vat),
            'restock' => $restock,
        ];
    }
}
