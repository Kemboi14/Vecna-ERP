@extends('sales::pdf.layout')
@php($m = fn ($v) => \Modules\Core\Support\Money::format($v))

@section('watermark')
    @if($document->isVoid())<div class="watermark">VOID</div>@endif
@endsection

@section('meta')
    <table class="doc-meta" style="width: auto; margin-left: auto; margin-top: 6px;">
        <tr><td class="label">Receipt no.</td><td class="bold">{{ $document->number }}</td></tr>
        <tr><td class="label">Date</td><td>{{ $document->receipt_date?->format('d M Y') }}</td></tr>
        <tr><td class="label">Method</td><td>{{ $document->methodLabel() }}</td></tr>
        @if($document->reference)<tr><td class="label">Reference</td><td>{{ $document->reference }}</td></tr>@endif
    </table>
@endsection

@section('content')
    <table>
        <tr>
            <td style="width: 55%; vertical-align: top;">@include('sales::pdf.partials.bill-to', ['heading' => 'Received from'])</td>
            <td style="width: 45%; vertical-align: top; padding-left: 12px;">
                <div class="box">
                    <h2>Amount received</h2>
                    <div style="font-size: 16px;" class="bold">{{ $m($document->amount) }}</div>
                    @if($document->isVoid())<div class="badge badge-void" style="margin-top: 4px;">Void: {{ $document->void_reason }}</div>@endif
                </div>
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr><th>Applied to invoice</th><th>Invoice date</th><th class="right">Invoice total</th><th class="right">Amount applied</th></tr>
        </thead>
        <tbody>
            @forelse($document->allocations->whereNull('reversed_at') as $allocation)
                <tr>
                    <td>{{ $allocation->invoice?->number }}</td>
                    <td>{{ $allocation->invoice?->issue_date?->format('d M Y') }}</td>
                    <td class="right">{{ $m($allocation->invoice?->total) }}</td>
                    <td class="right">{{ $m($allocation->amount) }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">Not applied to any invoice - held as credit on account.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="totals section" style="width: 45%; margin-left: auto;">
        <tr><td>Applied to invoices</td><td class="right">{{ $m($document->amount_allocated) }}</td></tr>
        <tr><td>Held as credit on account</td><td class="right">{{ $m($document->amount_unallocated) }}</td></tr>
        <tr class="grand"><td>Total received</td><td class="right">{{ $m($document->amount) }}</td></tr>
    </table>

    @if($document->notes)
        <div class="section"><h2>Notes</h2><div>{!! nl2br(e($document->notes)) !!}</div></div>
    @endif

    <div class="section small muted">Received by: {{ $document->creator?->name ?? '-' }}. Thank you for your payment.</div>
@endsection
