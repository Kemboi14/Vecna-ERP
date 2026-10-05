@php($m = fn ($v) => \Modules\Core\Support\Money::format($v))
<table class="section">
    <tr>
        <td style="width: 55%; vertical-align: top;">
            <h2>VAT analysis</h2>
            <table class="summary">
                <thead>
                    <tr><th>Rate</th><th class="right">Taxable (net)</th><th class="right">VAT</th><th class="right">Gross</th></tr>
                </thead>
                <tbody>
                    @foreach($vatAnalysis as $row)
                        <tr>
                            <td>{{ $row['label'] }}</td>
                            <td class="right">{{ $m($row['net']) }}</td>
                            <td class="right">{{ $m($row['vat']) }}</td>
                            <td class="right">{{ $m($row['gross']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </td>
        <td style="width: 45%; vertical-align: top; padding-left: 12px;">
            <table class="totals">
                @if((float) ($document->discount_total ?? 0) > 0)
                    <tr><td class="muted">Discount given</td><td class="right muted">{{ $m($document->discount_total) }}</td></tr>
                @endif
                <tr><td>Subtotal (excl. VAT)</td><td class="right">{{ $m($document->subtotal) }}</td></tr>
                <tr><td>VAT</td><td class="right">{{ $m($document->vat_total) }}</td></tr>
                <tr class="grand"><td>{{ $totalLabel ?? 'Total' }}</td><td class="right">{{ $m($document->total) }}</td></tr>
                @isset($extraTotals){!! $extraTotals !!}@endisset
            </table>
        </td>
    </tr>
</table>
