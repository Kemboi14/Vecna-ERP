@extends('sales::pdf.layout')
@php($m = fn ($v) => \Modules\Core\Support\Money::format($v, null))

@section('meta')
    <table class="doc-meta" style="width: auto; margin-left: auto; margin-top: 6px;">
        <tr><td class="label">Account</td><td class="bold">{{ $customer->code }}</td></tr>
        <tr><td class="label">Period</td><td>{{ $statement['from']->format('d M Y') }} - {{ $statement['to']->format('d M Y') }}</td></tr>
        <tr><td class="label">Printed</td><td>{{ now()->format('d M Y') }}</td></tr>
    </table>
@endsection

@section('content')
    <table>
        <tr>
            <td style="width: 55%; vertical-align: top;">
                <div class="box">
                    <h2>Statement for</h2>
                    <div class="bold" style="font-size: 11px;">{{ $customer->name }}</div>
                    @if($customer->address)<div>{{ collect([$customer->address, $customer->city])->filter()->implode(', ') }}</div>@endif
                    @if($customer->phone)<div>Tel: {{ $customer->phone }}</div>@endif
                    <div>Customer PIN: <span class="bold">{{ $customer->kra_pin ?: 'Not provided' }}</span></div>
                </div>
            </td>
            <td style="width: 45%; vertical-align: top; padding-left: 12px;">
                <div class="box">
                    <h2>Balance due</h2>
                    <div style="font-size: 16px;" class="bold">KES {{ $m($statement['closing_balance']) }}</div>
                    <div class="muted">as at {{ $statement['to']->format('d M Y') }}</div>
                </div>
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr>
                <th style="width: 11%;">Date</th>
                <th style="width: 12%;">Type</th>
                <th style="width: 16%;">Reference</th>
                <th>Details</th>
                <th class="right" style="width: 12%;">Debit</th>
                <th class="right" style="width: 12%;">Credit</th>
                <th class="right" style="width: 13%;">Balance</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $statement['from']->format('d M Y') }}</td>
                <td colspan="5" class="bold">Opening balance</td>
                <td class="right bold">{{ $m($statement['opening_balance']) }}</td>
            </tr>
            @foreach($statement['lines'] as $line)
                <tr>
                    <td>{{ $line['date']->format('d M Y') }}</td>
                    <td>{{ $line['type'] }}</td>
                    <td>{{ $line['number'] }}</td>
                    <td>{{ $line['description'] }}</td>
                    <td class="right">{{ $line['debit'] > 0 ? $m($line['debit']) : '' }}</td>
                    <td class="right">{{ $line['credit'] > 0 ? $m($line['credit']) : '' }}</td>
                    <td class="right">{{ $m($line['balance']) }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="4" class="bold">Closing balance</td>
                <td class="right bold">{{ $m($statement['total_debits']) }}</td>
                <td class="right bold">{{ $m($statement['total_credits']) }}</td>
                <td class="right bold">{{ $m($statement['closing_balance']) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="section">
        <h2>Ageing of amounts due (as at {{ $statement['to']->format('d M Y') }})</h2>
        <table class="summary">
            <thead>
                <tr>
                    @foreach(\Modules\Sales\Services\StatementService::BUCKETS as $label)<th class="right">{{ $label }}</th>@endforeach
                    <th class="right">Unapplied credits</th>
                    <th class="right">Total due</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    @foreach(array_keys(\Modules\Sales\Services\StatementService::BUCKETS) as $key)<td class="right">{{ $m($statement['aging'][$key]) }}</td>@endforeach
                    <td class="right">{{ $statement['aging']['unapplied_credits'] > 0 ? '(' . $m($statement['aging']['unapplied_credits']) . ')' : '-' }}</td>
                    <td class="right bold">{{ $m($statement['aging']['total']) }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    @include('sales::pdf.partials.payment')

    <div class="section small muted">Please report any discrepancy within 14 days of the statement date. Amounts in Kenya Shillings.</div>
@endsection
