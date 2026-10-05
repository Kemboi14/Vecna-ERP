@php($m = fn ($v, $c = null) => \Modules\Core\Support\Money::format($v, $c))
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 28px 34px 60px 34px; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; color: #1f2937; line-height: 1.4; }
        h1 { font-size: 20px; margin: 0; color: #065f46; letter-spacing: 1px; text-transform: uppercase; }
        h2 { font-size: 11px; margin: 0 0 4px 0; color: #374151; text-transform: uppercase; letter-spacing: .5px; }
        table { width: 100%; border-collapse: collapse; }
        .muted { color: #6b7280; }
        .right { text-align: right; }
        .center { text-align: center; }
        .bold { font-weight: bold; }
        .header td { vertical-align: top; }
        .logo { max-height: 60px; max-width: 180px; margin-bottom: 6px; }
        .company-name { font-size: 14px; font-weight: bold; color: #111827; }
        .doc-meta td { padding: 1px 0; }
        .doc-meta td.label { color: #6b7280; padding-right: 8px; }
        .rule { border-top: 2px solid #065f46; margin: 12px 0; }
        .box { border: 1px solid #d1d5db; border-radius: 3px; padding: 8px 10px; }
        .lines { margin-top: 12px; }
        .lines th { background: #065f46; color: #fff; font-weight: bold; padding: 5px 6px; text-align: left; font-size: 8.5px; text-transform: uppercase; }
        .lines td { padding: 5px 6px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        .lines tr:nth-child(even) td { background: #f9fafb; }
        .totals td { padding: 3px 6px; }
        .totals .grand td { border-top: 2px solid #065f46; font-size: 11px; font-weight: bold; padding-top: 5px; }
        .summary th { background: #f3f4f6; padding: 4px 6px; text-align: left; font-size: 8.5px; text-transform: uppercase; color: #374151; }
        .summary td { padding: 4px 6px; border-bottom: 1px solid #e5e7eb; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 3px; font-size: 9px; font-weight: bold; text-transform: uppercase; }
        .badge-void { background: #fee2e2; color: #991b1b; }
        .badge-paid { background: #d1fae5; color: #065f46; }
        .badge-draft { background: #e5e7eb; color: #374151; }
        .watermark { position: fixed; top: 38%; left: 12%; font-size: 90px; color: rgba(220, 38, 38, 0.12); transform: rotate(-30deg); font-weight: bold; }
        .footer { position: fixed; bottom: -40px; left: 0; right: 0; font-size: 8px; color: #6b7280; text-align: center; border-top: 1px solid #e5e7eb; padding-top: 5px; }
        .section { margin-top: 14px; }
        .small { font-size: 8.5px; }
    </style>
</head>
<body>
    @yield('watermark')

    <div class="footer">
        {{ $company['legal_name'] ?: $company['name'] }}@if($company['kra_pin']) &middot; KRA PIN {{ $company['kra_pin'] }}@endif
        @if($company['phone']) &middot; {{ $company['phone'] }}@endif
        @if($company['email']) &middot; {{ $company['email'] }}@endif
        @if($company['footer'])<br>{{ $company['footer'] }}@endif
    </div>

    <table class="header">
        <tr>
            <td style="width: 55%;">
                @if($company['logo'])
                    <img src="{{ $company['logo'] }}" class="logo" alt="">
                @endif
                <div class="company-name">{{ $company['legal_name'] ?: $company['name'] }}</div>
                @if($company['legal_name'] && $company['legal_name'] !== $company['name'])<div class="muted">Trading as {{ $company['name'] }}</div>@endif
                @if($company['address'])<div>{{ $company['address'] }}</div>@endif
                <div>{{ collect([$company['city'], $company['country']])->filter()->implode(', ') }}</div>
                @if($company['phone'])<div>Tel: {{ $company['phone'] }}</div>@endif
                @if($company['email'])<div>{{ $company['email'] }}</div>@endif
                @if($company['kra_pin'])<div class="bold">KRA PIN: {{ $company['kra_pin'] }}</div>@endif
            </td>
            <td style="width: 45%;" class="right">
                <h1>{{ $title }}</h1>
                @yield('meta')
            </td>
        </tr>
    </table>

    <div class="rule"></div>

    @yield('content')
</body>
</html>
