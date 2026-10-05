<?php

namespace Modules\Sales\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\DocumentNumber;
use Modules\Core\Support\Money;
use Modules\Finance\Services\AuditService;
use Modules\Sales\Exceptions\SalesException;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\Order;
use Modules\Sales\Models\OrderItem;
use Modules\Sales\Support\DocumentLines;
use Modules\Sales\Support\LineCalculator;
use Modules\Sales\Support\SalesDefaults;

/**
 * Sales order workflow: draft -> confirmed -> invoiced (one invoice for the whole order);
 * draft/confirmed -> cancelled. Orders have no accounting effect; the invoice does.
 */
class OrderService
{
    public const HEADER_FIELDS = [
        'customer_id', 'quotation_id', 'location_id', 'order_date', 'expected_delivery_date',
        'prices_include_vat', 'reference', 'notes', 'terms',
    ];

    public function __construct(
        protected LineCalculator $calculator,
        protected AuditService $audit,
    ) {
    }

    /** @param array<int, array<string, mixed>> $lines */
    public function create(array $header, array $lines): Order
    {
        return $this->save(new Order(), $header, $lines);
    }

    /** @param array<int, array<string, mixed>> $lines */
    public function update(Order $order, array $header, array $lines): Order
    {
        if (! $order->isEditable()) {
            throw new SalesException("Sales order {$order->number} is {$order->statusLabel()} and can no longer be edited.");
        }

        return $this->save($order, $header, $lines);
    }

    public function confirm(Order $order): Order
    {
        if ($order->status !== Order::STATUS_DRAFT) {
            throw new SalesException("Sales order {$order->number} is already {$order->statusLabel()}.");
        }

        if ($order->items()->count() === 0) {
            throw new SalesException('Add at least one line before confirming the order.');
        }

        $customer = SalesDefaults::customer($order->customer_id);

        $order->forceFill([
            'status' => Order::STATUS_CONFIRMED,
            'confirmed_at' => now(),
            'confirmed_by' => auth()->id(),
            'customer_name' => $customer->name,
            'customer_kra_pin' => $customer->kra_pin,
            'customer_address' => Order::addressOf($customer),
        ])->save();

        $this->audit->record($order, 'confirmed', "Order confirmed for {$customer->name}");

        return $order;
    }

    public function cancel(Order $order, string $reason): Order
    {
        if (! in_array($order->status, [Order::STATUS_DRAFT, Order::STATUS_CONFIRMED], true)) {
            throw new SalesException("Sales order {$order->number} is {$order->statusLabel()} and cannot be cancelled.");
        }

        if (trim($reason) === '') {
            throw new SalesException('Give a reason for cancelling the order.');
        }

        $order->forceFill([
            'status' => Order::STATUS_CANCELLED,
            'cancelled_at' => now(),
            'cancelled_by' => auth()->id(),
            'cancel_reason' => mb_substr(trim($reason), 0, 255),
        ])->save();

        $this->audit->record($order, 'cancelled', $reason);

        return $order;
    }

    /** Creates a DRAFT invoice for the whole order; issue it through InvoiceService::issue(). */
    public function convertToInvoice(Order $order): Invoice
    {
        if ($order->status !== Order::STATUS_CONFIRMED) {
            throw new SalesException("Only confirmed orders can be invoiced; {$order->number} is {$order->statusLabel()}.");
        }

        return DB::transaction(function () use ($order) {
            $items = $order->items()->get();

            $invoice = app(InvoiceService::class)->saveDraft([
                'customer_id' => $order->customer_id,
                'order_id' => $order->id,
                'quotation_id' => $order->quotation_id,
                'location_id' => $order->location_id,
                'issue_date' => today()->toDateString(),
                'prices_include_vat' => $order->prices_include_vat,
                'reference' => $order->reference ?: $order->number,
                'notes' => $order->notes,
                'terms' => $order->terms,
            ], $items->map(fn (OrderItem $item) => $item->toLineInput())->all());

            // Link invoice lines back to order lines (same order of lines).
            foreach ($invoice->items->values() as $index => $invoiceItem) {
                if ($orderItem = $items->values()->get($index)) {
                    $invoiceItem->forceFill(['order_item_id' => $orderItem->id])->save();
                    $orderItem->forceFill(['quantity_invoiced' => $orderItem->quantity])->save();
                }
            }

            $order->forceFill(['status' => Order::STATUS_INVOICED, 'invoice_id' => $invoice->id])->save();
            $this->audit->record($order, 'invoiced', 'Draft invoice created from the order');

            return $invoice->refresh()->load('items');
        });
    }

    public function delete(Order $order): void
    {
        if (! $order->isEditable()) {
            throw new SalesException("Only draft orders can be deleted; cancel {$order->number} instead.");
        }

        $this->audit->record($order, 'deleted', 'Draft order deleted');
        $order->delete();
    }

    /** @param array<int, array<string, mixed>> $lines */
    protected function save(Order $order, array $header, array $lines): Order
    {
        $header = Arr::only($header, self::HEADER_FIELDS);
        $customer = SalesDefaults::customer($header['customer_id'] ?? $order->customer_id);
        $pricesIncludeVat = isset($header['prices_include_vat'])
            ? (bool) $header['prices_include_vat']
            : ($order->exists ? (bool) $order->prices_include_vat : SalesDefaults::pricesIncludeVat());
        $calculated = $this->calculator->calculate($lines, $pricesIncludeVat);
        $orderDate = SalesDefaults::date($header['order_date'] ?? $order->order_date);
        $delivery = filled($header['expected_delivery_date'] ?? null) ? SalesDefaults::date($header['expected_delivery_date']) : null;

        if ($delivery && $delivery->lt($orderDate)) {
            throw new SalesException('The delivery date cannot be before the order date.');
        }

        return DB::transaction(function () use ($order, $header, $customer, $pricesIncludeVat, $calculated, $orderDate, $delivery) {
            $isNew = ! $order->exists;

            $order->fill([
                'customer_id' => $customer->id,
                'quotation_id' => $header['quotation_id'] ?? $order->quotation_id,
                'location_id' => SalesDefaults::location($header['location_id'] ?? $order->location_id) ?? SalesDefaults::locationId(),
                'order_date' => $orderDate->toDateString(),
                'expected_delivery_date' => $delivery?->toDateString(),
                'prices_include_vat' => $pricesIncludeVat,
                'reference' => array_key_exists('reference', $header) ? $header['reference'] : $order->reference,
                'notes' => array_key_exists('notes', $header) ? $header['notes'] : $order->notes,
                'terms' => array_key_exists('terms', $header) ? $header['terms'] : $order->terms,
            ]);

            if ($isNew) {
                $order->forceFill([
                    'number' => DocumentNumber::next('SO', $orderDate),
                    'status' => Order::STATUS_DRAFT,
                    'created_by' => auth()->id(),
                ]);
            }

            $order->save();
            DocumentLines::replace($order, $calculated);
            $this->audit->record($order, $isNew ? 'created' : 'updated', sprintf('Sales order for %s, total %s', $customer->name, Money::format($order->total)));

            return $order->refresh()->load('items');
        });
    }
}
