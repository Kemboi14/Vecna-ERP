@extends('sales::pdf.layout')

@section('watermark')
    @if($document->isVoid())<div class="watermark">VOID</div>@endif
@endsection

@section('meta')
    <table class="doc-meta" style="width: auto; margin-left: auto; margin-top: 6px;">
        <tr><td class="label">Credit note no.</td><td class="bold">{{ $document->number }}</td></tr>
        <tr><td class="label">Date</td><td>{{ $document->credit_date?->format('d M Y') }}</td></tr>
        <tr><td class="label">Original invoice</td><td class="bold">{{ $document->invoice?->number }}</td></tr>
        <tr><td class="label">Invoice date</td><td>{{ $document->invoice?->issue_date?->format('d M Y') }}</td></tr>
    </table>
@endsection

@section('content')
    <table>
        <tr>
            <td style="width: 55%; vertical-align: top;">@include('sales::pdf.partials.bill-to', ['heading' => 'Credited to'])</td>
            <td style="width: 45%; vertical-align: top; padding-left: 12px;">
                <div class="box">
                    <h2>Reason</h2>
                    <div>{{ $document->reasonLabel() }}</div>
                    @if($document->restockLocation)<div class="muted">Goods returned to {{ $document->restockLocation->name }}</div>@endif
                    @if($document->isVoid())<div class="badge badge-void" style="margin-top: 4px;">Void: {{ $document->void_reason }}</div>@endif
                </div>
            </td>
        </tr>
    </table>

    @include('sales::pdf.partials.lines', ['items' => $document->items])
    @include('sales::pdf.partials.totals', ['totalLabel' => 'Total credit (KES)'])
    @include('sales::pdf.partials.etims')

    @if($document->notes)
        <div class="section"><h2>Notes</h2><div>{!! nl2br(e($document->notes)) !!}</div></div>
    @endif

    <div class="section small muted">
        This credit note reduces the amount payable on invoice {{ $document->invoice?->number }} and the output VAT declared on it.
    </div>
@endsection
