@php
    $fmt = function ($value, $column) {
        if (! ($column['money'] ?? false)) {
            return $value;
        }
        if ($value === null || $value === '') {
            return '';
        }
        $v = round((float) $value, 2);
        return $v < 0 ? '(' . number_format(-$v, 2) . ')' : number_format($v, 2);
    };
@endphp
<style>
    .vr-report { width: 100%; border-collapse: collapse; font-size: 0.875rem; }
    .vr-report th { text-align: left; font-weight: 600; padding: 6px 8px; border-bottom: 2px solid rgba(120,120,120,.45); white-space: nowrap; }
    .vr-report td { padding: 5px 8px; border-bottom: 1px solid rgba(120,120,120,.15); vertical-align: top; }
    .vr-report .r { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .vr-report tr.heading td { font-weight: 700; padding-top: 14px; border-bottom: 1px solid rgba(120,120,120,.35); }
    .vr-report tr.subtotal td { font-weight: 600; border-top: 1px solid rgba(120,120,120,.45); }
    .vr-report tr.total td { font-weight: 700; border-top: 2px solid rgba(120,120,120,.6); border-bottom: 3px double rgba(120,120,120,.6); }
    .vr-report tr.note td { font-style: italic; opacity: .75; }
    .vr-report a { color: rgb(5 150 105); text-decoration: underline; }
    .vr-summary { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 12px; }
    .vr-summary div { border: 1px solid rgba(120,120,120,.3); border-radius: 8px; padding: 8px 12px; min-width: 160px; }
    .vr-summary span { display: block; font-size: .75rem; opacity: .7; }
    .vr-summary strong { font-size: 1rem; }
    .vr-status { padding: 8px 12px; border-radius: 8px; margin-bottom: 12px; font-weight: 600; }
    .vr-ok { background: rgba(16,185,129,.12); color: rgb(4 120 87); }
    .vr-bad { background: rgba(239,68,68,.12); color: rgb(185 28 28); }
    .vr-warn { background: rgba(245,158,11,.14); color: rgb(146 64 14); padding: 6px 12px; border-radius: 8px; margin-bottom: 6px; }
</style>

@if (! empty($report['status']))
    <div class="vr-status {{ $report['status']['ok'] ? 'vr-ok' : 'vr-bad' }}">{{ $report['status']['message'] }}</div>
@endif

@foreach ($report['warnings'] ?? [] as $warning)
    <div class="vr-warn">{{ $warning }}</div>
@endforeach

@if (! empty($report['summary']))
    <div class="vr-summary">
        @foreach ($report['summary'] as $item)
            <div>
                <span>{{ $item['label'] }}</span>
                <strong>{{ ($item['money'] ?? false) ? \Modules\Core\Support\Money::format($item['value']) : $item['value'] }}</strong>
            </div>
        @endforeach
    </div>
@endif

<table class="vr-report">
    <thead>
        <tr>
            @foreach ($report['columns'] as $column)
                <th class="{{ ($column['align'] ?? null) === 'right' ? 'r' : '' }}">{{ $column['label'] }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse ($report['rows'] as $row)
            <tr class="{{ $row['type'] ?? 'row' }}">
                @foreach ($report['columns'] as $i => $column)
                    @php($cell = $fmt($row['cells'][$i] ?? null, $column))
                    <td class="{{ ($column['align'] ?? null) === 'right' ? 'r' : '' }}">
                        @if (! empty($row['url']) && $i === ($row['link_column'] ?? 1) && empty($pdf))
                            <a href="{{ $row['url'] }}">{{ $cell }}</a>
                        @else
                            {{ $cell }}
                        @endif
                    </td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($report['columns']) }}" style="text-align:center; padding: 16px; opacity: .7">No postings for the selected period.</td></tr>
        @endforelse
    </tbody>
</table>
