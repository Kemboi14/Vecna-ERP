@php
    use Modules\Core\Support\Money;
    $currency = $company['currency'];
    $supplier = $payment->supplier;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Remittance Advice {{ $payment->number }}</title>
    @include('purchasing::pdf.partials.styles')
</head>
<body>
<div class="footer">
    {{ $company['name'] }} · Remittance advice {{ $payment->number }} · Please contact us within 7 days if any amount differs from your records.
</div>

@include('purchasing::pdf.partials.letterhead', [
    'title' => 'REMITTANCE ADVICE',
    'number' => $payment->number,
    'badge' => $payment->isVoid() ? 'Void' : null,
])

<table class="boxes">
    <tr>
        <td>
            <div class="box">
                <div class="box-title">Paid to</div>
                <div class="bold">{{ $supplier?->name }}</div>
                @if ($supplier?->address)<div>{{ $supplier->address }}</div>@endif
                @if ($supplier?->city)<div>{{ $supplier->city }}</div>@endif
                @if ($supplier?->kra_pin)<div>KRA PIN: {{ $supplier->kra_pin }}</div>@endif
                @if ($payment->method === 'mpesa' && $supplier?->mpesa_paybill)
                    <div>M-Pesa paybill {{ $supplier->mpesa_paybill }} {{ $supplier->mpesa_account ? 'A/C ' . $supplier->mpesa_account : '' }}</div>
                @elseif ($supplier?->bank_account_number)
                    <div>{{ $supplier->bank_name }} A/C {{ $supplier->bank_account_number }}</div>
                @endif
            </div>
        </td>
        <td>
            <div class="box last">
                <table class="meta">
                    <tr><td class="label">Payment date</td><td>{{ $payment->payment_date?->format('d M Y') }}</td></tr>
                    <tr><td class="label">Method</td><td>{{ $payment->methodLabel() }}</td></tr>
                    @if ($payment->reference)
                        <tr><td class="label">Reference</td><td>{{ $payment->reference }}</td></tr>
                    @endif
                    <tr><td class="label">Paid from</td><td>{{ $payment->account?->name }}</td></tr>
                    <tr><td class="label">Amount paid</td><td class="bold">{{ Money::format($payment->amount, $currency) }}</td></tr>
                </table>
            </div>
        </td>
    </tr>
</table>

<table class="lines">
    <thead>
    <tr>
        <th style="width: 18%;">Your invoice</th>
        <th style="width: 16%;">Our ref.</th>
        <th style="width: 14%;">Invoice date</th>
        <th class="right" style="width: 17%;">Invoice amount</th>
        <th class="right" style="width: 15%;">WHT deducted</th>
        <th class="right" style="width: 20%;">Amount paid</th>
    </tr>
    </thead>
    <tbody>
    @forelse ($payment->allocations as $allocation)
        <tr>
            <td class="bold">{{ $allocation->bill?->supplier_invoice_number }}</td>
            <td>{{ $allocation->bill?->number }}</td>
            <td>{{ $allocation->bill?->supplier_invoice_date?->format('d M Y') }}</td>
            <td class="right">{{ number_format((float) $allocation->bill?->total, 2) }}</td>
            <td class="right">{{ (float) $allocation->bill?->withholding_tax_amount > 0 ? number_format((float) $allocation->bill->withholding_tax_amount, 2) : '-' }}</td>
            <td class="right">{{ number_format((float) $allocation->amount, 2) }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="center muted">Payment on account (not yet allocated to invoices).</td></tr>
    @endforelse
    </tbody>
</table>

<table class="totals">
    <tr><td>Allocated to invoices</td><td class="right">{{ Money::format($payment->allocated_amount, $currency) }}</td></tr>
    @if ((float) $payment->unallocated_amount > 0)
        <tr><td>Paid on account</td><td class="right">{{ Money::format($payment->unallocated_amount, $currency) }}</td></tr>
    @endif
    <tr class="grand"><td>Total paid</td><td class="right">{{ Money::format($payment->amount, $currency) }}</td></tr>
</table>

@if ($payment->allocations->contains(fn ($a) => (float) $a->bill?->withholding_tax_amount > 0))
    <div class="notes small">
        Withholding tax has been deducted where shown and will be remitted to KRA; a withholding tax certificate will be issued from iTax.
    </div>
@endif

@if ($payment->notes)
    <div class="notes"><span class="bold">Notes:</span> {!! nl2br(e($payment->notes)) !!}</div>
@endif

<table class="signatures">
    <tr>
        <td><div class="sign-line">Prepared by: {{ $payment->creator?->name }}</div></td>
        <td><div class="sign-line">Authorised signature</div></td>
        <td></td>
    </tr>
</table>
</body>
</html>
