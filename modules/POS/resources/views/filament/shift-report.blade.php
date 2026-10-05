@php
    use Modules\Core\Support\Money;
    $r = $this->getReport();
    $categories = config('kenya.vat.categories', []);
@endphp
<x-filament-panels::page>
    <style>
        .pos-report { display: grid; gap: 1rem; grid-template-columns: 1fr; }
        @media (min-width: 900px) { .pos-report { grid-template-columns: 1fr 1fr; } }
        .pos-report table { width: 100%; font-size: .875rem; border-collapse: collapse; }
        .pos-report td, .pos-report th { padding: .3rem .25rem; border-bottom: 1px solid rgba(127,127,127,.15); text-align: left; }
        .pos-report .num { text-align: right; font-variant-numeric: tabular-nums; }
    </style>

    <div class="pos-report">
        <x-filament::section heading="Shift">
            <table>
                <tr><td>Register</td><td class="num">{{ $r['register'] }} ({{ $r['location'] }})</td></tr>
                <tr><td>Cashier</td><td class="num">{{ $r['cashier'] }}</td></tr>
                <tr><td>Opened</td><td class="num">{{ $r['opened_at'] ? \Illuminate\Support\Carbon::parse($r['opened_at'])->format('d M Y H:i') : '—' }}</td></tr>
                <tr><td>Closed</td><td class="num">{{ $r['closed_at'] ? \Illuminate\Support\Carbon::parse($r['closed_at'])->format('d M Y H:i') : 'Still open' }}</td></tr>
                <tr><td>Sales</td><td class="num">{{ $r['sales_count'] }}</td></tr>
                <tr><td>Gross sales (incl. VAT)</td><td class="num">{{ Money::format($r['gross_sales']) }}</td></tr>
                <tr><td>Net sales</td><td class="num">{{ Money::format($r['net_sales']) }}</td></tr>
                <tr><td>VAT</td><td class="num">{{ Money::format($r['vat_total']) }}</td></tr>
                <tr><td>Discounts given</td><td class="num">{{ Money::format($r['discount_total']) }}</td></tr>
                <tr><td>Refunds paid</td><td class="num">−{{ Money::format($r['refunds']['total']) }}</td></tr>
                <tr><td><strong>Takings after refunds</strong></td><td class="num"><strong>{{ Money::format($r['takings_after_refunds']) }}</strong></td></tr>
            </table>
        </x-filament::section>

        <x-filament::section heading="Cash-up">
            <table>
                <tr><td>Opening float</td><td class="num">{{ Money::format($r['cash']['opening_float']) }}</td></tr>
                <tr><td>+ Cash sales (net of change)</td><td class="num">{{ Money::format($r['cash']['cash_sales']) }}</td></tr>
                <tr><td>− Cash refunds</td><td class="num">{{ Money::format($r['cash']['cash_refunds']) }}</td></tr>
                <tr><td><strong>Expected in drawer</strong></td><td class="num"><strong>{{ Money::format($r['cash']['expected']) }}</strong></td></tr>
                <tr><td>Counted</td><td class="num">{{ $r['cash']['counted'] === null ? '—' : Money::format($r['cash']['counted']) }}</td></tr>
                <tr><td>Variance (over + / short −)</td><td class="num">{{ $r['cash']['variance'] === null ? '—' : Money::format($r['cash']['variance']) }}</td></tr>
            </table>
        </x-filament::section>

        <x-filament::section heading="Takings by payment method">
            <table>
                <tr><th>Method</th><th class="num">Count</th><th class="num">Amount</th></tr>
                @forelse ($r['payments'] as $p)
                    <tr><td>{{ $p['label'] }}</td><td class="num">{{ $p['count'] }}</td><td class="num">{{ Money::format($p['amount']) }}</td></tr>
                @empty
                    <tr><td colspan="3">No payments.</td></tr>
                @endforelse
                @foreach ($r['refunds']['by_method'] as $method => $amount)
                    <tr><td>Refunds — {{ \Modules\POS\Models\SalePayment::METHODS[$method] ?? $method }}</td><td></td><td class="num">−{{ Money::format($amount) }}</td></tr>
                @endforeach
            </table>
        </x-filament::section>

        <x-filament::section heading="VAT by category">
            <table>
                <tr><th>Category</th><th class="num">Taxable</th><th class="num">VAT</th><th class="num">Gross</th></tr>
                @forelse ($r['vat_by_category'] as $category => $v)
                    <tr><td>{{ $categories[$category]['label'] ?? $category }}</td><td class="num">{{ Money::format($v['net']) }}</td><td class="num">{{ Money::format($v['vat']) }}</td><td class="num">{{ Money::format($v['gross']) }}</td></tr>
                @empty
                    <tr><td colspan="4">No sales.</td></tr>
                @endforelse
            </table>
        </x-filament::section>

        <x-filament::section heading="Voids ({{ $r['voids']['count'] }})">
            <table>
                @forelse ($r['voids']['sales'] as $v)
                    <tr><td>{{ $v['number'] }}</td><td>{{ $v['reason'] }}</td><td class="num">{{ Money::format($v['total']) }}</td></tr>
                @empty
                    <tr><td>No voided sales.</td></tr>
                @endforelse
            </table>
        </x-filament::section>

        <x-filament::section heading="Top items">
            <table>
                <tr><th>Item</th><th class="num">Qty</th><th class="num">Sales</th></tr>
                @forelse ($r['top_items'] as $item)
                    <tr><td>{{ $item['description'] }}</td><td class="num">{{ rtrim(rtrim(number_format($item['quantity'], 3), '0'), '.') }}</td><td class="num">{{ Money::format($item['total']) }}</td></tr>
                @empty
                    <tr><td colspan="3">No items sold.</td></tr>
                @endforelse
            </table>
        </x-filament::section>
    </div>
</x-filament-panels::page>
