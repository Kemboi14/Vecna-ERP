<table class="header">
    <tr>
        <td style="width: 60%;">
            @if ($company['logo'])
                <img src="{{ $company['logo'] }}" style="max-height: 55px; max-width: 180px; margin-bottom: 6px;" alt="">
                <br>
            @endif
            <div class="company-name">{{ $company['name'] }}</div>
            @if ($company['legal_name'] && $company['legal_name'] !== $company['name'])
                <div class="muted">{{ $company['legal_name'] }}</div>
            @endif
            @if ($company['address'])<div>{{ $company['address'] }}</div>@endif
            <div>{{ collect([$company['city'], $company['country']])->filter()->implode(', ') }}</div>
            <div>{{ collect([$company['phone'], $company['email'], $company['website']])->filter()->implode(' | ') }}</div>
            @if ($company['kra_pin'])<div><span class="bold">KRA PIN:</span> {{ $company['kra_pin'] }}</div>@endif
        </td>
        <td class="doc-title" style="width: 40%;">
            <h1>{{ $title }}</h1>
            <div class="number">{{ $number }}</div>
            @isset($badge)
                <div style="margin-top: 6px;"><span class="badge">{{ $badge }}</span></div>
            @endisset
        </td>
    </tr>
</table>
<div class="rule"></div>
