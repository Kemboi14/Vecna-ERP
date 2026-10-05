@php use Modules\Core\Support\Money; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Receipt {{ $sale->number }}</title>
    <style>
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eee; font-family: "Courier New", ui-monospace, monospace; font-size: 12px; color: #000; }
        .receipt { width: 80mm; margin: 0 auto; padding: 4mm 4mm 8mm; background: #fff; }
        .center { text-align: center; }
        .right { text-align: right; }
        .bold { font-weight: 700; }
        .big { font-size: 15px; }
        hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 1px 0; }
        .void { border: 2px solid #000; padding: 4px; text-align: center; font-weight: 700; font-size: 16px; margin: 6px 0; }
        .actions { width: 80mm; margin: 8px auto; display: flex; gap: 8px; }
        .actions button { flex: 1; padding: 8px; font-size: 14px; }
        @media print { body { background: #fff; } .actions { display: none; } .receipt { padding-bottom: 12mm; } }
    </style>
</head>
<body>
<div class="actions">
    <button type="button" onclick="window.print()">Print</button>
    <button type="button" onclick="window.close()">Close</button>
</div>
<div class="receipt">
    <div class="center bold big">{{ $company['name'] }}</div>
    @if ($company['legal_name'] && $company['legal_name'] !== $company['name'])
        <div class="center">{{ $company['legal_name'] }}</div>
    @endif
    @if ($company['address'] || $company['city'])
        <div class="center">{{ collect([$company['address'], $company['city']])->filter()->implode(', ') }}</div>
    @endif
    @if ($company['phone'])<div class="center">Tel: {{ $company['phone'] }}</div>@endif
    @if ($company['kra_pin'])<div class="center">PIN: {{ $company['kra_pin'] }}</div>@endif

    <hr>
    <div class="center bold">{{ $company['vat_registered'] ? 'TAX INVOICE / CASH SALE' : 'CASH SALE RECEIPT' }}</div>
    <table>
        <tr><td>Receipt</td><td class="right">{{ $sale->number }}</td></tr>
        <tr><td>Date</td><td class="right">{{ $sale->sold_at->format('d M Y H:i') }}</td></tr>
        <tr><td>Till</td><td class="right">{{ $sale->register?->name }}</td></tr>
        <tr><td>Served by</td><td class="right">{{ $sale->cashier?->name }}</td></tr>
        <tr><td>Customer</td><td class="right">{{ $sale->counterpartyName() }}</td></tr>
        @if ($sale->customer_kra_pin)
            <tr><td>Customer PIN</td><td class="right">{{ $sale->customer_kra_pin }}</td></tr>
        @endif
    </table>

    @if ($sale->isVoided())
        <div class="void">*** VOIDED {{ $sale->voided_at?->format('d M Y H:i') }} ***</div>
    @endif

    <hr>
    <table>
        @foreach ($sale->items as $item)
            <tr><td colspan="2">{{ $item->description }}{{ $item->tax_category !== 'standard' ? ' (' . ($item->tax_category === 'zero_rated' ? 'Z' : 'E') . ')' : '' }}</td></tr>
            <tr>
                <td>&nbsp; {{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }} x {{ number_format((float) $item->unit_price, 2) }}{{ (float) $item->discount_percent > 0 ? ' -' . rtrim(rtrim(number_format((float) $item->discount_percent, 2), '0'), '.') . '%' : '' }}</td>
                <td class="right">{{ number_format((float) $item->total, 2) }}</td>
            </tr>
        @endforeach
    </table>
    <hr>
    <table>
        @if ((float) $sale->discount_total > 0)
            <tr><td>Discounts</td><td class="right">-{{ number_format((float) $sale->discount_total, 2) }}</td></tr>
        @endif
        <tr class="bold big"><td>TOTAL</td><td class="right">{{ Money::format($sale->total) }}</td></tr>
        @foreach ($sale->payments as $payment)
            <tr>
                <td>{{ $payment->method_label }}{{ $payment->reference ? ' ' . $payment->reference : '' }}</td>
                <td class="right">{{ number_format((float) ($payment->tendered ?? $payment->amount), 2) }}</td>
            </tr>
        @endforeach
        @if ((float) $sale->change_due > 0)
            <tr class="bold"><td>CHANGE</td><td class="right">{{ number_format((float) $sale->change_due, 2) }}</td></tr>
        @endif
    </table>

    @if ($company['vat_registered'])
        <hr>
        <table>
            <tr class="bold"><td>VAT</td><td class="right">Taxable</td><td class="right">VAT</td></tr>
            @foreach ($vatSummary as $category => $amounts)
                <tr>
                    <td>{{ $categories[$category]['label'] ?? $category }}</td>
                    <td class="right">{{ number_format($amounts['net'], 2) }}</td>
                    <td class="right">{{ number_format($amounts['vat'], 2) }}</td>
                </tr>
            @endforeach
            <tr class="bold"><td>Total VAT</td><td></td><td class="right">{{ number_format((float) $sale->vat_total, 2) }}</td></tr>
        </table>
    @endif

    @if ($sale->refunds->isNotEmpty())
        <hr>
        @foreach ($sale->refunds as $refund)
            <div>Refund {{ $refund->number }} {{ $refund->refunded_at->format('d M Y') }}: -{{ number_format((float) $refund->total, 2) }}</div>
        @endforeach
    @endif

    @if ($sale->etims_invoice_number)
        <hr>
        <div>eTIMS invoice: {{ $sale->etims_invoice_number }}</div>
        @if ($sale->etims_receipt_signature)<div>Signature: {{ $sale->etims_receipt_signature }}</div>@endif
    @endif

    <hr>
    @if ($footer)<div class="center">{{ $footer }}</div>@endif
    <div class="center" style="margin-top:4px">Prices in KES{{ $sale->prices_include_vat ? ', VAT inclusive' : '' }}</div>
</div>
@if ($autoPrint)
    <script>window.addEventListener('load', () => setTimeout(() => window.print(), 200));</script>
@endif
</body>
</html>
