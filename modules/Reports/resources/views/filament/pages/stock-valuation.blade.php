@php($m = fn ($v) => \Modules\Core\Support\Money::format($v))
@php($qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.') ?: '0')
<x-filament-panels::page>
    <x-filament::section>{{ $this->form }}</x-filament::section>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem">
        <x-filament::section><div style="font-size:.8rem;opacity:.7">Products in stock</div><div style="font-size:1.25rem;font-weight:700">{{ $totals['items'] }}</div></x-filament::section>
        <x-filament::section><div style="font-size:.8rem;opacity:.7">Value at average cost</div><div style="font-size:1.25rem;font-weight:700">{{ $m($totals['cost']) }}</div></x-filament::section>
        <x-filament::section><div style="font-size:.8rem;opacity:.7">Value at selling price</div><div style="font-size:1.25rem;font-weight:700">{{ $m($totals['retail']) }}</div></x-filament::section>
        @if ($ledger !== null && empty($this->filters['location_id']))
            <x-filament::section>
                <div style="font-size:.8rem;opacity:.7">Inventory account (ledger)</div>
                <div style="font-size:1.25rem;font-weight:700">{{ $m($ledger) }}</div>
                @if (abs($ledger - $totals['cost']) >= 1)
                    <div style="font-size:.75rem;color:#d97706">Differs from stock value by {{ $m($ledger - $totals['cost']) }}. Check unposted adjustments or opening balances.</div>
                @else
                    <div style="font-size:.75rem;color:#16a34a">Reconciled with stock</div>
                @endif
            </x-filament::section>
        @endif
    </div>

    <x-filament::section heading="Stock on hand">
        <x-reports::table :headers="['SKU', 'Product', 'Category', 'On hand', 'Avg cost', 'Value at cost', 'Retail value']" :numeric="[3, 4, 5, 6]">
            @forelse ($rows as $row)
                <tr>
                    <x-reports::td>{{ $row->sku }}</x-reports::td>
                    <x-reports::td>{{ $row->name }}</x-reports::td>
                    <x-reports::td>{{ $row->category ?? '—' }}</x-reports::td>
                    <x-reports::td num :style="$row->on_hand < 0 ? 'color:#dc2626' : ''">{{ $qty($row->on_hand) }}</x-reports::td>
                    <x-reports::td num>{{ $m($row->cost_price) }}</x-reports::td>
                    <x-reports::td num>{{ $m($row->cost_value) }}</x-reports::td>
                    <x-reports::td num>{{ $m($row->retail_value) }}</x-reports::td>
                </tr>
            @empty
                <tr><x-reports::td colspan="7">No stock on hand.</x-reports::td></tr>
            @endforelse
        </x-reports::table>
    </x-filament::section>

    <x-filament::section heading="Slow-moving stock" description="Products with stock but no sales in the selected period, highest value first.">
        <x-reports::table :headers="['Product', 'On hand', 'Value at cost']" :numeric="[1, 2]">
            @forelse ($slow as $row)
                <tr>
                    <x-reports::td>{{ $row->sku }} · {{ $row->name }}</x-reports::td>
                    <x-reports::td num>{{ $qty($row->on_hand) }}</x-reports::td>
                    <x-reports::td num>{{ $m($row->cost_value) }}</x-reports::td>
                </tr>
            @empty
                <tr><x-reports::td colspan="3">Everything in stock has sold recently.</x-reports::td></tr>
            @endforelse
        </x-reports::table>
    </x-filament::section>
</x-filament-panels::page>
