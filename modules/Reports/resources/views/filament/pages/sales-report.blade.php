@php($m = fn ($v) => \Modules\Core\Support\Money::format($v))
@php($t = $summary['totals'])
<x-filament-panels::page>
    <x-filament::section>{{ $this->form }}</x-filament::section>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:1rem">
        @foreach ([
            'Gross sales (incl. VAT)' => $m($t['gross']),
            'Net sales' => $m($t['net']),
            'VAT' => $m($t['vat']),
            'Cost of sales' => $m($t['cost']),
            'Gross profit' => $m($t['profit']) . ' (' . $t['margin'] . '%)',
            'Sales / average' => $t['documents'] . ' / ' . $m($t['average_sale']),
        ] as $label => $value)
            <x-filament::section>
                <div style="font-size:.8rem;opacity:.7">{{ $label }}</div>
                <div style="font-size:1.25rem;font-weight:700;margin-top:.25rem">{{ $value }}</div>
            </x-filament::section>
        @endforeach
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:1.5rem">
        <x-filament::section heading="By channel">
            <x-reports::table :headers="['Channel', 'Documents', 'Net', 'VAT', 'Gross profit']" :numeric="[1, 2, 3, 4]">
                @forelse ($summary['by_channel'] as $row)
                    <tr>
                        <x-reports::td>{{ $row->channel === 'pos' ? 'Point of sale' : 'Invoices' }}</x-reports::td>
                        <x-reports::td num>{{ $row->documents }}</x-reports::td>
                        <x-reports::td num>{{ $m($row->net) }}</x-reports::td>
                        <x-reports::td num>{{ $m($row->vat) }}</x-reports::td>
                        <x-reports::td num>{{ $m($row->profit) }} ({{ $row->margin }}%)</x-reports::td>
                    </tr>
                @empty
                    <tr><x-reports::td colspan="5">No sales in this period.</x-reports::td></tr>
                @endforelse
            </x-reports::table>
        </x-filament::section>

        <x-filament::section heading="POS takings by payment method">
            <x-reports::table :headers="['Method', 'Payments', 'Amount']" :numeric="[1, 2]">
                @forelse ($summary['by_payment'] as $row)
                    <tr>
                        <x-reports::td>{{ config('vecna.payment_methods.' . $row->method . '.label', ucfirst($row->method)) }}</x-reports::td>
                        <x-reports::td num>{{ $row->count }}</x-reports::td>
                        <x-reports::td num>{{ $m($row->amount) }}</x-reports::td>
                    </tr>
                @empty
                    <tr><x-reports::td colspan="3">No POS payments in this period.</x-reports::td></tr>
                @endforelse
            </x-reports::table>
        </x-filament::section>
    </div>

    <x-filament::section heading="Daily sales">
        <x-reports::table :headers="['Date', 'Sales', 'Net', 'VAT', 'Gross', 'Cost', 'Gross profit', 'Margin']" :numeric="[1, 2, 3, 4, 5, 6, 7]">
            @forelse ($summary['by_day'] as $row)
                <tr>
                    <x-reports::td>{{ \Illuminate\Support\Carbon::parse($row->day)->format('D d M Y') }}</x-reports::td>
                    <x-reports::td num>{{ $row->documents }}</x-reports::td>
                    <x-reports::td num>{{ $m($row->net) }}</x-reports::td>
                    <x-reports::td num>{{ $m($row->vat) }}</x-reports::td>
                    <x-reports::td num>{{ $m($row->gross) }}</x-reports::td>
                    <x-reports::td num>{{ $m($row->cost) }}</x-reports::td>
                    <x-reports::td num>{{ $m($row->profit) }}</x-reports::td>
                    <x-reports::td num>{{ $row->margin }}%</x-reports::td>
                </tr>
            @empty
                <tr><x-reports::td colspan="8">No sales in this period.</x-reports::td></tr>
            @endforelse
        </x-reports::table>
    </x-filament::section>

    <x-filament::section heading="Top customers">
        <x-reports::table :headers="['Customer', 'Documents', 'Net sales', 'Gross profit']" :numeric="[1, 2, 3]">
            @forelse ($customers as $row)
                <tr>
                    <x-reports::td>{{ $row->name }} <span style="opacity:.6">{{ $row->code }}</span></x-reports::td>
                    <x-reports::td num>{{ $row->documents }}</x-reports::td>
                    <x-reports::td num>{{ $m($row->net) }}</x-reports::td>
                    <x-reports::td num>{{ $m($row->profit) }}</x-reports::td>
                </tr>
            @empty
                <tr><x-reports::td colspan="4">No named-customer sales in this period (walk-in sales are excluded).</x-reports::td></tr>
            @endforelse
        </x-reports::table>
    </x-filament::section>
</x-filament-panels::page>
