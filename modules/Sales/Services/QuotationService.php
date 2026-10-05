<?php

namespace Modules\Sales\Services;

use App\Models\Scopes\BranchScope;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\DocumentNumber;
use Modules\Core\Support\Money;
use Modules\Finance\Services\AuditService;
use Modules\Sales\Exceptions\SalesException;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\Order;
use Modules\Sales\Models\Quotation;
use Modules\Sales\Models\QuotationItem;
use Modules\Sales\Support\DocumentLines;
use Modules\Sales\Support\LineCalculator;
use Modules\Sales\Support\SalesDefaults;

/**
 * Quotation workflow. Quotations have no accounting effect.
 * draft -> sent -> accepted | declined | expired; sent/accepted -> converted (order or invoice).
 */
class QuotationService
{
    public const HEADER_FIELDS = ['customer_id', 'location_id', 'issue_date', 'valid_until', 'prices_include_vat', 'reference', 'notes', 'terms'];

    public function __construct(
        protected LineCalculator $calculator,
        protected AuditService $audit,
    ) {
    }

    /** @param array<int, array<string, mixed>> $lines */
    public function create(array $header, array $lines): Quotation
    {
        return $this->save(new Quotation(), $header, $lines);
    }

    /** @param array<int, array<string, mixed>> $lines */
    public function update(Quotation $quotation, array $header, array $lines): Quotation
    {
        if (! $quotation->isEditable()) {
            throw new SalesException("Quotation {$quotation->number} has been {$quotation->statusLabel()} and can no longer be edited.");
        }

        return $this->save($quotation, $header, $lines);
    }

    public function send(Quotation $quotation): Quotation
    {
        $this->assertStatus($quotation, [Quotation::STATUS_DRAFT], 'sent');

        if ($quotation->items()->count() === 0) {
            throw new SalesException('Add at least one line before sending the quotation.');
        }

        $customer = $quotation->customer;
        $quotation->forceFill([
            'status' => Quotation::STATUS_SENT,
            'sent_at' => now(),
            'customer_name' => $customer->name,
            'customer_kra_pin' => $customer->kra_pin,
            'customer_address' => Quotation::addressOf($customer),
        ])->save();

        $this->audit->record($quotation, 'sent', "Quotation sent to {$customer->name}");

        return $quotation;
    }

    public function accept(Quotation $quotation): Quotation
    {
        $this->assertStatus($quotation, [Quotation::STATUS_SENT], 'accepted');

        if ($quotation->isExpired()) {
            throw new SalesException("Quotation {$quotation->number} expired on {$quotation->valid_until->format('d M Y')}. Revise it as a new quotation.");
        }

        $quotation->forceFill(['status' => Quotation::STATUS_ACCEPTED, 'accepted_at' => now()])->save();
        $this->audit->record($quotation, 'accepted', 'Customer accepted the quotation');

        return $quotation;
    }

    public function decline(Quotation $quotation, ?string $reason = null): Quotation
    {
        $this->assertStatus($quotation, [Quotation::STATUS_SENT, Quotation::STATUS_ACCEPTED], 'declined');

        $quotation->forceFill([
            'status' => Quotation::STATUS_DECLINED,
            'declined_at' => now(),
            'decline_reason' => $reason ? mb_substr($reason, 0, 255) : null,
        ])->save();
        $this->audit->record($quotation, 'declined', $reason ?: 'Customer declined the quotation');

        return $quotation;
    }

    public function expire(Quotation $quotation): Quotation
    {
        $this->assertStatus($quotation, [Quotation::STATUS_DRAFT, Quotation::STATUS_SENT], 'expired');

        $quotation->forceFill(['status' => Quotation::STATUS_EXPIRED])->save();
        $this->audit->record($quotation, 'expired', 'Quotation marked as expired');

        return $quotation;
    }

    /** Mark sent quotations past their validity date as expired (scheduler). */
    public function expireOverdue(): int
    {
        $count = 0;

        Quotation::query()->withoutGlobalScope(BranchScope::class)
            ->where('status', Quotation::STATUS_SENT)
            ->whereDate('valid_until', '<', today())
            ->each(function (Quotation $quotation) use (&$count) {
                $this->expire($quotation);
                $count++;
            });

        return $count;
    }

    public function convertToOrder(Quotation $quotation): Order
    {
        $this->assertConvertible($quotation);

        return DB::transaction(function () use ($quotation) {
            $order = app(OrderService::class)->create([
                'customer_id' => $quotation->customer_id,
                'quotation_id' => $quotation->id,
                'location_id' => $quotation->location_id,
                'order_date' => today()->toDateString(),
                'prices_include_vat' => $quotation->prices_include_vat,
                'reference' => $quotation->reference,
                'notes' => $quotation->notes,
                'terms' => $quotation->terms,
            ], $this->linesOf($quotation));

            $quotation->forceFill(['status' => Quotation::STATUS_CONVERTED, 'converted_order_id' => $order->id])->save();
            $this->audit->record($quotation, 'converted', "Converted to sales order {$order->number}");

            return $order;
        });
    }

    /** Creates a DRAFT invoice from the quotation; issue it through InvoiceService::issue(). */
    public function convertToInvoice(Quotation $quotation): Invoice
    {
        $this->assertConvertible($quotation);

        return DB::transaction(function () use ($quotation) {
            $invoice = app(InvoiceService::class)->saveDraft([
                'customer_id' => $quotation->customer_id,
                'quotation_id' => $quotation->id,
                'location_id' => $quotation->location_id,
                'issue_date' => today()->toDateString(),
                'prices_include_vat' => $quotation->prices_include_vat,
                'reference' => $quotation->reference,
                'notes' => $quotation->notes,
            ], $this->linesOf($quotation));

            $quotation->forceFill(['status' => Quotation::STATUS_CONVERTED, 'converted_invoice_id' => $invoice->id])->save();
            $this->audit->record($quotation, 'converted', 'Converted to a draft invoice');

            return $invoice;
        });
    }

    public function delete(Quotation $quotation): void
    {
        if (! $quotation->isEditable()) {
            throw new SalesException("Only draft quotations can be deleted; {$quotation->number} is {$quotation->statusLabel()}.");
        }

        $this->audit->record($quotation, 'deleted', 'Draft quotation deleted');
        $quotation->delete();
    }

    /** @param array<int, array<string, mixed>> $lines */
    protected function save(Quotation $quotation, array $header, array $lines): Quotation
    {
        $header = Arr::only($header, self::HEADER_FIELDS);
        $customer = SalesDefaults::customer($header['customer_id'] ?? $quotation->customer_id);
        $pricesIncludeVat = isset($header['prices_include_vat'])
            ? (bool) $header['prices_include_vat']
            : ($quotation->exists ? (bool) $quotation->prices_include_vat : SalesDefaults::pricesIncludeVat());
        $calculated = $this->calculator->calculate($lines, $pricesIncludeVat);
        $issueDate = SalesDefaults::date($header['issue_date'] ?? $quotation->issue_date);
        $validUntil = filled($header['valid_until'] ?? null)
            ? SalesDefaults::date($header['valid_until'])
            : ($quotation->valid_until ?? $issueDate->copy()->addDays((int) app(\Modules\Core\Services\Settings::class)->get('sales.quotation_validity_days', 30)));

        if ($validUntil->lt($issueDate)) {
            throw new SalesException('"Valid until" cannot be before the quotation date.');
        }

        return DB::transaction(function () use ($quotation, $header, $customer, $pricesIncludeVat, $calculated, $issueDate, $validUntil) {
            $isNew = ! $quotation->exists;

            $quotation->fill([
                'customer_id' => $customer->id,
                'location_id' => SalesDefaults::location($header['location_id'] ?? $quotation->location_id) ?? SalesDefaults::locationId(),
                'issue_date' => $issueDate->toDateString(),
                'valid_until' => $validUntil->toDateString(),
                'prices_include_vat' => $pricesIncludeVat,
                'reference' => array_key_exists('reference', $header) ? $header['reference'] : $quotation->reference,
                'notes' => array_key_exists('notes', $header) ? $header['notes'] : $quotation->notes,
                'terms' => array_key_exists('terms', $header) ? $header['terms'] : $quotation->terms,
            ]);

            if ($isNew) {
                $quotation->forceFill([
                    'number' => DocumentNumber::next('QUO', $issueDate),
                    'status' => Quotation::STATUS_DRAFT,
                    'created_by' => auth()->id(),
                ]);
            }

            $quotation->save();
            DocumentLines::replace($quotation, $calculated);
            $this->audit->record($quotation, $isNew ? 'created' : 'updated', sprintf('Quotation for %s, total %s', $customer->name, Money::format($quotation->total)));

            return $quotation->refresh()->load('items');
        });
    }

    /** @return list<array<string, mixed>> */
    protected function linesOf(Quotation $quotation): array
    {
        return $quotation->items->map(fn (QuotationItem $item) => $item->toLineInput())->all();
    }

    protected function assertConvertible(Quotation $quotation): void
    {
        if (! $quotation->canBeConverted()) {
            throw new SalesException("Only sent or accepted quotations can be converted; {$quotation->number} is {$quotation->statusLabel()}.");
        }

        if ($quotation->isExpired()) {
            throw new SalesException("Quotation {$quotation->number} expired on {$quotation->valid_until->format('d M Y')}.");
        }
    }

    /** @param list<string> $from */
    protected function assertStatus(Quotation $quotation, array $from, string $to): void
    {
        if (! in_array($quotation->status, $from, true)) {
            throw new SalesException("Quotation {$quotation->number} is {$quotation->statusLabel()} and cannot be marked as {$to}.");
        }
    }
}
