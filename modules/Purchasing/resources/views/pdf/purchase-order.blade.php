@php
    use Modules\Core\Support\Money;
    $currency = $company['currency'];
    $supplier = $order->supplier;
    $categories = collect(config('kenya.vat.categories'));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Purchase Order {{ $order->number }}</title>
    @include('purchasing::pdf.partials.styles')
</head>
<body>
<div class="footer">
    {{ $company['name'] }} · Purchase order {{ $order->number }} · Please quote this number on your delivery note and tax invoice.
</div>

@include('purchasing::pdf.partials.letterhead', [
    'title' => 'PURCHASE ORDER',
    'number' => $order->number,
    'badge' => $order->isDraft() ? 'Draft - not approved' : ($order->status === 'cancelled' ? 'Cancelled' : null),
])

<table class="boxes">
    <tr>
        <td>
            <div class="box">
                <div class="box-title">Supplier</div>
                <div class="bold">{{ $supplier?->name }}</div>
                @if ($supplier?->contact_person)<div>Attn: {{ $supplier->contact_person }}</div>@endif
                @if ($supplier?->address)<div>{{ $supplier->address }}</div>@endif
                @if ($supplier?->city)<div>{{ $supplier->city }}</div>@endif
                <div>{{ collect([$supplier?->phone, $supplier?->email])->filter()->implode(' | ') }}</div>
                @if ($supplier?->kra_pin)<div>KRA PIN: {{ $supplier->kra_pin }}</div>@endif
            </div>
        </td>
        <td>
            <div class="box last">
                <table class="meta">
                    <tr><td class="label">Order date</td><td>{{ $order->order_date?->format('d M Y') }}</td></tr>
                    <tr><td class="label">Expected delivery</td><td>{{ $order->expected_date?->format('d M Y') ?? 'On agreement' }}</td></tr>
                    <tr><td class="label">Deliver to</td><td>{{ $order->location?->name ?? $company['name'] }}</td></tr>
                    @if ($order->supplier_reference)
                        <tr><td class="label">Your reference</td><td>{{ $order->supplier_reference }}</td></tr>
                    @endif
                    <tr><td class="label">Payment terms</td><td>{{ $supplier?->payment_terms_days ?? 30 }} days from invoice</td></tr>
                    <tr><td class="label">Currency</td><td>{{ $currency }}</td></tr>
                </table>
            </div>
        </td>
    </tr>
</table>

<table class="lines">
    <thead>
    <tr>
        <th style="width: 4%;">#</th>
        <th style="width: 34%;">Item</th>
        <th class="right" style="width: 10%;">Qty</th>
        <th class="right" style="width: 13%;">Unit cost</th>
        <th class="right" style="width: 8%;">Disc.</th>
        <th style="width: 10%;">VAT</th>
        <th class="right" style="width: 21%;">Amount (excl. VAT)</th>
    </tr>
    </thead>
    <tbody>
    @foreach ($order->items as $item)
        <tr>
            <td>{{ $loop->iteration }}</td>
            <td>
                <div class="bold">{{ $item->description ?: $item->product?->name }}</div>
                <div class="muted small">{{ $item->product?->sku }}</div>
            </td>
            <td class="right">{{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }} {{ $item->product?->unit?->short_name }}</td>
            <td class="right">{{ number_format((float) $item->unit_cost, 2) }}</td>
            <td class="right">{{ (float) $item->discount_percent > 0 ? rtrim(rtrim(number_format((float) $item->discount_percent, 2), '0'), '.') . '%' : '-' }}</td>
            <td>{{ $categories[$item->tax_category]['label'] ?? $item->tax_category }}</td>
            <td class="right">{{ number_format((float) $item->net_amount, 2) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="totals">
    <tr><td>Subtotal (excl. VAT)</td><td class="right">{{ Money::format($order->subtotal, $currency) }}</td></tr>
    @if ((float) $order->discount_total > 0)
        <tr><td class="muted">Includes discounts of</td><td class="right muted">{{ Money::format($order->discount_total, $currency) }}</td></tr>
    @endif
    <tr><td>VAT</td><td class="right">{{ Money::format($order->vat_total, $currency) }}</td></tr>
    <tr class="grand"><td>Order total</td><td class="right">{{ Money::format($order->total, $currency) }}</td></tr>
</table>

@if ($order->notes || $order->terms)
    <div class="notes">
        @if ($order->notes)<div><span class="bold">Notes:</span> {!! nl2br(e($order->notes)) !!}</div>@endif
        @if ($order->terms)<div style="margin-top: 4px;"><span class="bold">Terms:</span> {!! nl2br(e($order->terms)) !!}</div>@endif
    </div>
@endif

<div class="notes small">
    Deliveries must be accompanied by a delivery note quoting {{ $order->number }}. Goods are accepted subject to inspection;
    quantities above those ordered will not be accepted. Please send a KRA-compliant tax invoice showing our KRA PIN.
</div>

<table class="signatures">
    <tr>
        <td>
            <div class="sign-line">Prepared by: {{ $order->creator?->name }}</div>
        </td>
        <td>
            <div class="sign-line">
                Approved by: {{ $order->approver?->name }}
                @if ($order->approved_at) <span class="muted">({{ $order->approved_at->format('d M Y') }})</span>@endif
            </div>
        </td>
        <td>
            <div class="sign-line">Supplier acceptance &amp; date</div>
        </td>
    </tr>
</table>
</body>
</html>
