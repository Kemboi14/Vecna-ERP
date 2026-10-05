@php($m = fn ($v) => \Modules\Core\Support\Money::format($v, null))
@php($q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'))
<table class="lines">
    <thead>
        <tr>
            <th style="width: 4%;">#</th>
            <th style="width: 36%;">Description</th>
            <th class="right" style="width: 8%;">Qty</th>
            <th class="right" style="width: 12%;">Unit price</th>
            <th class="right" style="width: 7%;">Disc.</th>
            <th class="center" style="width: 7%;">VAT</th>
            <th class="right" style="width: 12%;">Net</th>
            <th class="right" style="width: 14%;">Amount</th>
        </tr>
    </thead>
    <tbody>
        @foreach($items as $item)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td>
                    {{ $item->description }}
                    @if($item->product?->sku)<div class="muted small">{{ $item->product->sku }}</div>@endif
                </td>
                <td class="right">{{ $q($item->quantity) }}</td>
                <td class="right">{{ $m($item->unit_price) }}</td>
                <td class="right">{{ (float) $item->discount_percent > 0 ? rtrim(rtrim(number_format((float) $item->discount_percent, 2), '0'), '.') . '%' : '-' }}</td>
                <td class="center">{{ \Modules\Sales\Support\LineCalculator::categoryCode($item->tax_category) }}</td>
                <td class="right">{{ $m($item->net_amount) }}</td>
                <td class="right">{{ $m($item->line_total) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
<div class="muted small" style="margin-top: 3px;">
    VAT codes: A = standard rated 16%, Z = zero rated 0%, E = exempt.
    Unit prices are {{ $document->prices_include_vat ? 'inclusive' : 'exclusive' }} of VAT.
</div>
