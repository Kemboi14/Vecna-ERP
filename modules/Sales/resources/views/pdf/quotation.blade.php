@extends('sales::pdf.layout')

@section('watermark')
    @if(in_array($document->status, ['declined', 'expired']))<div class="watermark">{{ strtoupper($document->statusLabel()) }}</div>@endif
@endsection

@section('meta')
    <table class="doc-meta" style="width: auto; margin-left: auto; margin-top: 6px;">
        <tr><td class="label">Quotation no.</td><td class="bold">{{ $document->number }}</td></tr>
        <tr><td class="label">Date</td><td>{{ $document->issue_date?->format('d M Y') }}</td></tr>
        <tr><td class="label">Valid until</td><td>{{ $document->valid_until?->format('d M Y') ?? '-' }}</td></tr>
        @if($document->reference)<tr><td class="label">Your ref.</td><td>{{ $document->reference }}</td></tr>@endif
    </table>
@endsection

@section('content')
    <table>
        <tr>
            <td style="width: 55%; vertical-align: top;">@include('sales::pdf.partials.bill-to', ['heading' => 'Quotation for'])</td>
            <td style="width: 45%; vertical-align: top; padding-left: 12px;" class="small">
                This quotation is valid until {{ $document->valid_until?->format('d M Y') ?? 'further notice' }}.
                Prices are in Kenya Shillings and {{ $document->prices_include_vat ? 'include' : 'exclude' }} VAT where applicable.
                This is not a tax invoice.
            </td>
        </tr>
    </table>

    @include('sales::pdf.partials.lines', ['items' => $document->items])
    @include('sales::pdf.partials.totals', ['totalLabel' => 'Total (KES)'])

    @if($document->terms || $document->notes)
        <div class="section">
            @if($document->notes)<h2>Notes</h2><div>{!! nl2br(e($document->notes)) !!}</div>@endif
            @if($document->terms)<h2 style="margin-top: 6px;">Terms and conditions</h2><div class="small">{!! nl2br(e($document->terms)) !!}</div>@endif
        </div>
    @endif

    <table class="section">
        <tr>
            <td style="width: 50%;">Prepared by: {{ $document->creator?->name ?? '-' }}</td>
            <td style="width: 50%;">Accepted by (name, signature, date): ____________________________</td>
        </tr>
    </table>
@endsection
