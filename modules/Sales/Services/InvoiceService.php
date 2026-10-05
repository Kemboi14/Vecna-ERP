<?php

namespace Modules\Sales\Services;

use App\Models\Scopes\BranchScope;
use Illuminate\Support\Arr;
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
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\InvoiceItem;
use Modules\Sales\Models\Order;
use Modules\Sales\Support\DocumentLines;
use Modules\Sales\Support\LineCalculator;
use Modules\Sales\Support\SalesDefaults;

/**
 * Tax invoice workflow: draft -> issued (ledger, VAT register, stock) -> paid / credited / void.
 *
 * Ledger on issue:
 *   Dr Accounts Receivable (customer)  gross
 *     Cr Sales Revenue (stock lines)    net
 *     Cr Service Revenue (other lines)  net
 *     Cr VAT Output                     VAT
 *   Dr Cost of Goods Sold / Cr Inventory at moving average cost.
 *
 * Numbers (INV-YYYY-NNNNN) are assigned inside the issue transaction, so a failed issue
 * rolls the sequence back and issued numbers have no gaps. Drafts have no number.
 */
class InvoiceService
{
    public const HEADER_FIELDS = [
        'customer_id', 'order_id', 'quotation_id', 'location_id', 'issue_date', 'due_date',
        'prices_include_vat', 'reference', 'notes', 'terms',
    ];

    public function __construct(
        protected LineCalculator $calculator,
        protected PostingService $posting,
        protected VatCalculationService $vat,
        protected InventoryService $inventory,
        protected AuditService $audit,
    ) {
    }

    /**
     * Create or update a draft invoice with recalculated lines and totals.
     *
     * @param array<string, mixed> $header customer_id, location_id, issue_date, due_date, prices_include_vat, reference, notes, terms, order_id, quotation_id
     * @param array<int, array<string, mixed>> $lines
     */
    public function saveDraft(array $header, array $lines, ?Invoice $invoice = null): Invoice
    {
        if ($invoice && ! $invoice->isEditable()) {
            throw new SalesException("Invoice {$invoice->displayNumber()} has been issued and can no longer be edited. Use a credit note or void it.");
        }

        $header = Arr::only($header, self::HEADER_FIELDS);
        $customer = SalesDefaults::customer($header['customer_id'] ?? $invoice?->customer_id);
        $pricesIncludeVat = array_key_exists('prices_include_vat', $header) && $header['prices_include_vat'] !== null
            ? (bool) $header['prices_include_vat']
            : ($invoice?->prices_include_vat ?? SalesDefaults::pricesIncludeVat());

        $calculated = $this->calculator->calculate($lines, $pricesIncludeVat);
        $issueDate = SalesDefaults::date($header['issue_date'] ?? $invoice?->issue_date);
        $dueDate = filled($header['due_date'] ?? null) ? SalesDefaults::date($header['due_date']) : null;

        if ($dueDate && $dueDate->lt($issueDate)) {
            throw new SalesException('The due date cannot be before the invoice date.');
        }

        $locationId = SalesDefaults::location($header['location_id'] ?? $invoice?->location_id) ?? SalesDefaults::locationId();

        if (! $locationId && collect($calculated['lines'])->contains('is_stock', true)) {
            throw new SalesException('Choose the stock location the goods are issued from.');
        }

        return DB::transaction(function () use ($invoice, $header, $customer, $pricesIncludeVat, $calculated, $issueDate, $dueDate, $locationId) {
            $isNew = $invoice === null;
            $invoice ??= new Invoice();

            $invoice->fill([
                'customer_id' => $customer->id,
                'order_id' => $header['order_id'] ?? $invoice->order_id,
                'quotation_id' => $header['quotation_id'] ?? $invoice->quotation_id,
                'location_id' => $locationId,
                'issue_date' => $issueDate->toDateString(),
                'due_date' => $dueDate?->toDateString(),
                'prices_include_vat' => $pricesIncludeVat,
                'reference' => array_key_exists('reference', $header) ? $header['reference'] : $invoice->reference,
                'notes' => array_key_exists('notes', $header) ? $header['notes'] : $invoice->notes,
                'terms' => array_key_exists('terms', $header) ? $header['terms'] : $invoice->terms,
            ]);

            if ($isNew) {
                $invoice->forceFill(['status' => Invoice::STATUS_DRAFT, 'created_by' => auth()->id()]);
            }

            $invoice->save();
            DocumentLines::replace($invoice, $calculated);

            $this->audit->record($invoice, $isNew ? 'created' : 'updated', sprintf(
                'Draft invoice for %s, total %s', $customer->name, Money::format($invoice->total),
            ));

            return $invoice->refresh()->load('items');
        });
    }

    /**
     * Issue a draft: assign the number, issue stock, post to the ledger and the VAT register.
     */
    public function issue(Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($invoice) {
            /** @var Invoice $invoice */
            $invoice = Invoice::query()->withoutGlobalScope(BranchScope::class)->lockForUpdate()->findOrFail($invoice->getKey());

            if (! $invoice->isDraft()) {
                throw new SalesException("Invoice {$invoice->displayNumber()} is already {$invoice->statusLabel()}.");
            }

            $items = $invoice->items()->with('product')->get();

            if ($items->isEmpty()) {
                throw new SalesException('Add at least one line before issuing the invoice.');
            }

            if ((float) $invoice->total <= 0) {
                throw new SalesException('An invoice must have a total greater than zero.');
            }

            $customer = SalesDefaults::customer($invoice->customer_id);
            $issueDate = Carbon::parse($invoice->issue_date)->startOfDay();
            $this->posting->assertPeriodOpen($issueDate);
            $this->assertWithinCreditLimit($invoice, $customer);

            if ($items->contains(fn (InvoiceItem $i) => $i->isStockLine()) && ! $invoice->location_id) {
                throw new SalesException('Choose the stock location the goods are issued from.');
            }

            $number = DocumentNumber::next('INV', $issueDate);
            $dueDate = $invoice->due_date ?? $issueDate->copy()->addDays($customer->termsDays());

            $invoice->forceFill([
                'number' => $number,
                'due_date' => $dueDate->toDateString(),
                'customer_name' => $customer->name,
                'customer_kra_pin' => $customer->kra_pin,
                'customer_address' => Invoice::addressOf($customer),
                'customer_email' => $customer->email,
                'customer_phone' => $customer->phone,
            ])->save();

            // Stock out at moving average cost; the cost is frozen on each line for COGS and credit notes.
            $costTotal = 0.0;
            $salesNet = 0.0;
            $serviceNet = 0.0;

            foreach ($items as $item) {
                if ($item->isStockLine()) {
                    $movement = $this->inventory->issue(
                        $item->product, $invoice->location_id, (float) $item->quantity, 'sale',
                        $invoice, $number, "Invoice {$number}", date: $issueDate,
                    );
                    $lineCost = Money::round(-(float) ($movement?->total_cost ?? 0));
                    $item->forceFill(['unit_cost' => $movement?->unit_cost ?? 0, 'cost_total' => $lineCost])->save();
                    $costTotal += $lineCost;
                    $salesNet += (float) $item->net_amount;
                } else {
                    $serviceNet += (float) $item->net_amount;
                }
            }

            $costTotal = Money::round($costTotal);

            $lines = [
                ['account' => 'accounts_receivable', 'debit' => (float) $invoice->total, 'party' => $customer, 'description' => "Invoice {$number} - {$customer->name}"],
                ['account' => 'sales_revenue', 'credit' => $salesNet, 'description' => "Sales {$number}"],
                ['account' => 'service_revenue', 'credit' => $serviceNet, 'description' => "Services {$number}"],
                ['account' => 'vat_output', 'credit' => (float) $invoice->vat_total, 'description' => "Output VAT {$number}"],
            ];

            if ($costTotal > 0) {
                $lines[] = ['account' => 'cogs', 'debit' => $costTotal, 'description' => "Cost of sales {$number}"];
                $lines[] = ['account' => 'inventory', 'credit' => $costTotal, 'description' => "Stock issued {$number}"];
            }

            $entry = $this->posting->post(
                date: $issueDate,
                description: "Sales invoice {$number} - {$customer->name}",
                lines: $lines,
                source: $invoice,
                reference: $number,
                branchId: $invoice->branch_id,
            );

            $this->vat->record(
                VatTransaction::OUTPUT, $invoice, $issueDate, $number,
                $this->vat->summarise($items->map(fn (InvoiceItem $i) => [
                    'tax_category' => $i->tax_category, 'net' => (float) $i->net_amount, 'vat' => (float) $i->vat_amount,
                ])),
                $customer->name, $customer->kra_pin, $entry->id,
            );

            $invoice->forceFill([
                'status' => Invoice::STATUS_ISSUED,
                'cost_total' => $costTotal,
                'balance_due' => $invoice->total,
                'issued_at' => now(),
                'issued_by' => auth()->id(),
                'journal_entry_id' => $entry->id,
            ])->save();

            $invoice->refreshStatus();

            $this->audit->record($invoice, 'issued', sprintf('Issued to %s for %s', $customer->name, Money::format($invoice->total)));

            return $invoice->refresh()->load('items');
        });
    }

    /**
     * Void an issued invoice that has no payments or credit notes: reverses ledger, VAT and stock.
     */
    public function void(Invoice $invoice, string $reason): Invoice
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new SalesException('Give a reason for voiding the invoice.');
        }

        return DB::transaction(function () use ($invoice, $reason) {
            /** @var Invoice $invoice */
            $invoice = Invoice::query()->withoutGlobalScope(BranchScope::class)->lockForUpdate()->findOrFail($invoice->getKey());

            if (! $invoice->isPosted()) {
                throw new SalesException("Only issued invoices can be voided; {$invoice->displayNumber()} is {$invoice->statusLabel()}.");
            }

            if ($invoice->activeAllocations()->exists()) {
                throw new SalesException("Invoice {$invoice->number} has payments allocated. Void or re-allocate the receipts first.");
            }

            if ($invoice->creditNotes()->where('status', '!=', 'void')->exists()) {
                throw new SalesException("Invoice {$invoice->number} has credit notes. Void the credit notes first, or credit the remaining balance instead of voiding.");
            }

            $this->posting->reverseForSource($invoice, "Void: {$reason}");
            $this->vat->reverseForSource($invoice, now(), "{$invoice->number}-VOID");
            $this->inventory->reverseFor($invoice, "Void of invoice {$invoice->number}");

            $invoice->forceFill([
                'status' => Invoice::STATUS_VOID,
                'balance_due' => 0,
                'voided_at' => now(),
                'voided_by' => auth()->id(),
                'void_reason' => mb_substr($reason, 0, 255),
            ])->save();

            if ($invoice->order_id && ($order = Order::query()->withoutGlobalScope(BranchScope::class)->find($invoice->order_id)) && (int) $order->invoice_id === (int) $invoice->id) {
                $order->forceFill(['status' => Order::STATUS_CONFIRMED, 'invoice_id' => null])->save();
                $order->items()->update(['quantity_invoiced' => 0]);
            }

            $this->audit->record($invoice, 'voided', $reason);

            return $invoice->refresh();
        });
    }

    /** Delete a draft (drafts have no number, so the sequence is unaffected). */
    public function deleteDraft(Invoice $invoice): void
    {
        if (! $invoice->isDraft()) {
            throw new SalesException("Invoice {$invoice->displayNumber()} has been issued and cannot be deleted. Void it instead.");
        }

        DB::transaction(function () use ($invoice) {
            if ($invoice->order_id && ($order = Order::query()->withoutGlobalScope(BranchScope::class)->find($invoice->order_id)) && (int) $order->invoice_id === (int) $invoice->id) {
                $order->forceFill(['status' => Order::STATUS_CONFIRMED, 'invoice_id' => null])->save();
                $order->items()->update(['quantity_invoiced' => 0]);
            }

            $this->audit->record($invoice, 'deleted', 'Draft invoice deleted');
            $invoice->items()->delete();
            $invoice->delete();
        });
    }

    /**
     * Re-derive status (overdue etc.) for open invoices; run daily from the scheduler.
     * Returns the number of invoices whose status changed.
     */
    public function refreshOverdue(): int
    {
        $changed = 0;

        Invoice::query()->withoutGlobalScope(BranchScope::class)->whereIn('status', Invoice::OPEN_STATUSES)
            ->chunkById(200, function ($invoices) use (&$changed) {
                foreach ($invoices as $invoice) {
                    $before = $invoice->status;
                    $invoice->refreshStatus();
                    $changed += (int) ($before !== $invoice->status);
                }
            });

        return $changed;
    }

    /**
     * Block an invoice that takes the customer over their credit limit, unless the user may approve it.
     */
    public function assertWithinCreditLimit(Invoice $invoice, ?\Modules\CRM\Models\Customer $customer = null): void
    {
        $customer ??= $invoice->customer;

        if ($customer === null || $customer->credit_limit === null) {
            return;
        }

        $limit = (float) $customer->credit_limit;
        $balance = $customer->balance();
        $exposure = Money::round($balance + (float) $invoice->total);

        if ($exposure <= $limit + 0.005) {
            return;
        }

        if (auth()->user()?->can('finance.approve')) {
            $this->audit->record($invoice, 'credit_limit_override', sprintf(
                'Credit limit %s exceeded (exposure %s) - approved by %s',
                Money::format($limit), Money::format($exposure), auth()->user()->name,
            ));

            return;
        }

        throw new SalesException(sprintf(
            '%s would owe %s after this invoice, above their credit limit of %s (current balance %s, available credit %s). '
            . 'Collect a payment first, or ask a user with approval rights to issue it.',
            $customer->name,
            Money::format($exposure),
            Money::format($limit),
            Money::format($balance),
            Money::format(max(0, $limit - $balance)),
        ));
    }
}
