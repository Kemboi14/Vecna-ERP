@php($m = fn ($v) => \Modules\Core\Support\Money::format($v))
<x-filament-panels::page>
    <x-filament::section>{{ $this->form }}</x-filament::section>

    <x-filament::section heading="Products by net sales" description="After returns and credit notes. Cost is the average cost at the time of sale.">
        <x-reports::table :headers="['SKU', 'Product', 'Category', 'Qty sold', 'Net sales', 'Cost', 'Gross profit', 'Margin']" :numeric="[3, 4, 5, 6, 7]">
            @forelse ($rows as $row)
                <tr>
                    <x-reports::td>{{ $row->sku }}</x-reports::td>
                    <x-reports::td>{{ $row->name }}</x-reports::td>
                    <x-reports::td>{{ $row->category ?? '—' }}</x-reports::td>
                    <x-reports::td num>{{ rtrim(rtrim(number_format($row->quantity, 3), '0'), '.') }}</x-reports::td>
                    <x-reports::td num>{{ $m($row->net) }}</x-reports::td>
                    <x-reports::td num>{{ $m($row->cost) }}</x-reports::td>
                    <x-reports::td num :style="$row->profit < 0 ? 'color:#dc2626' : ''">{{ $m($row->profit) }}</x-reports::td>
                    <x-reports::td num>{{ $row->margin }}%</x-reports::td>
                </tr>
            @empty
                <tr><x-reports::td colspan="8">No product sales in this period.</x-reports::td></tr>
            @endforelse
            @if ($rows->isNotEmpty())
                <x-slot name="foot">
                    <tr>
                        <x-reports::td colspan="4">Total</x-reports::td>
                        <x-reports::td num>{{ $m($rows->sum('net')) }}</x-reports::td>
                        <x-reports::td num>{{ $m($rows->sum('cost')) }}</x-reports::td>
                        <x-reports::td num>{{ $m($rows->sum('profit')) }}</x-reports::td>
                        <x-reports::td num>{{ $rows->sum('net') > 0 ? round($rows->sum('profit') / $rows->sum('net') * 100, 1) : 0 }}%</x-reports::td>
                    </tr>
                </x-slot>
            @endif
        </x-reports::table>
    </x-filament::section>
</x-filament-panels::page>
