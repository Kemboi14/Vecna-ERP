@extends('sales::pdf.layout')
@php($m = fn ($v) => \Modules\Core\Support\Money::format($v))

@section('watermark')
    @if($document->isVoid())<div class="watermark">VOID</div>@elseif($document->isDraft())<div class="watermark">DRAFT</div>@endif
@endsection

@section('meta')
    <table class="doc-meta" style="width: auto; margin-left: auto; margin-top: 6px;">
        <tr><td class="label">Invoice no.</td><td class="bold">{{ $document->number ?: 'Not yet issued' }}</td></tr>
        <tr><td class="label">Invoice date</td><td>{{ $document->issue_date?->format('d M Y') }}</td></tr>
        <tr><td class="label">Due date</td><td>{{ $document->due_date?->format('d M Y') ?? 'On issue' }}</td></tr>
        @if($document->reference)<tr><td class="label">Your ref.</td><td>{{ $document->reference }}</td></tr>@endif
        @if($document->order)<tr><td class="label">Sales order</td><td>{{ $document->order->number }}</td></tr>@endif
        <tr><td class="label">Status</td><td>{{ $document->statusLabel() }}</td></tr>
    </table>
@endsection

@section('content')
    <table>
        <tr>
            <td style="width: 55%; vertical-align: top;">@include('sales::pdf.partials.bill-to')</td>
            <td style="width: 45%; vertical-align: top; padding-left: 12px;">
                <div class="box">
                    <h2>Amount due</h2>
                    <div style="font-size: 16px;" class="bold">{{ $m($document->isPosted() ? $document->balance_due : $document->total) }}</div>
                    <div class="muted">Due {{ $document->due_date?->format('d M Y') ?? 'on issue' }}</div>
                    @if($document->isVoid())<div class="badge badge-void" style="margin-top: 4px;">Void: {{ $document->void_reason }}</div>@endif
                    @if($document->status === 'paid')<div class="badge badge-paid" style="margin-top: 4px;">Paid in full</div>@endif
                </div>
            </td>
        </tr>
    </table>

    @include('sales::pdf.partials.lines', ['items' => $document->items])

    @php($extra = '')
    @if($document->isPosted() && ((float) $document->amount_paid > 0 || (float) $document->amount_credited > 0))
        @php($extra = '<tr><td>Less: payments</td><td class="right">' . e($m($document->amount_paid)) . '</td></tr>'
            . ((float) $document->amount_credited > 0 ? '<tr><td>Less: credit notes</td><td class="right">' . e($m($document->amount_credited)) . '</td></tr>' : '')
            . '<tr class="grand"><td>Balance due</td><td class="right">' . e($m($document->balance_due)) . '</td></tr>')
    @endif
    @include('sales::pdf.partials.totals', ['totalLabel' => 'Total (KES)', 'extraTotals' => $extra])

    @include('sales::pdf.partials.etims')

    @if(! $document->isVoid())
        @include('sales::pdf.partials.payment')
    @endif

    @if($document->terms || $document->notes)
        <div class="section">
            @if($document->notes)<h2>Notes</h2><div>{!! nl2br(e($document->notes)) !!}</div>@endif
            @if($document->terms)<h2 style="margin-top: 6px;">Terms</h2><div class="small">{!! nl2br(e($document->terms)) !!}</div>@endif
        </div>
    @endif

    <table class="section small muted">
        <tr>
            <td>Prepared by: {{ $document->creator?->name ?? '-' }}</td>
            <td class="right">@if($document->issued_at)Issued {{ $document->issued_at->format('d M Y H:i') }} by {{ $document->issuer?->name ?? '-' }}@endif</td>
        </tr>
    </table>
@endsection
