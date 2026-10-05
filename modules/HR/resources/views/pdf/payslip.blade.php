@php
    $m = fn ($v) => number_format((float) $v, 2);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Payslips {{ $run->number }}</title>
<style>
    @page { margin: 22px 28px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; }
    .page { page-break-after: always; }
    .page:last-child { page-break-after: auto; }
    .header { border-bottom: 2px solid #0f766e; padding-bottom: 8px; margin-bottom: 10px; }
    .company { font-size: 15px; font-weight: bold; color: #0f766e; }
    .muted { color: #6b7280; }
    .title { font-size: 13px; font-weight: bold; text-align: right; }
    table { width: 100%; border-collapse: collapse; }
    .info td { padding: 2px 4px; vertical-align: top; }
    .info .label { color: #6b7280; width: 18%; }
    .section { margin-top: 10px; }
    .grid th { background: #f0fdfa; color: #134e4a; text-align: left; padding: 4px; border-bottom: 1px solid #99f6e4; font-size: 9.5px; text-transform: uppercase; }
    .grid td { padding: 3px 4px; border-bottom: 1px solid #f3f4f6; }
    .grid .amt { text-align: right; white-space: nowrap; }
    .grid tr.total td { font-weight: bold; border-top: 1px solid #9ca3af; border-bottom: none; }
    .net { margin-top: 12px; background: #0f766e; color: #fff; padding: 8px 10px; font-size: 13px; font-weight: bold; }
    .net span { float: right; }
    .footer { margin-top: 14px; font-size: 8.5px; color: #6b7280; }
    .col { width: 49%; vertical-align: top; }
</style>
</head>
<body>
@foreach ($payslips as $p)
    @php
        $lines = $p->breakdown['lines'] ?? [];
        $scheme = $p->breakdown['health_scheme'] ?? 'SHIF';
    @endphp
    <div class="page">
        <table class="header">
            <tr>
                <td>
                    <div class="company">{{ $company['name'] }}</div>
                    <div class="muted">
                        @if ($company['address']){{ $company['address'] }}, @endif{{ $company['city'] }}
                        @if ($company['phone']) &middot; {{ $company['phone'] }} @endif
                        @if ($company['email']) &middot; {{ $company['email'] }} @endif
                    </div>
                    @if ($company['kra_pin'])<div class="muted">Employer PIN: {{ $company['kra_pin'] }}</div>@endif
                </td>
                <td class="title">
                    PAYSLIP<br>
                    <span class="muted" style="font-size:10px;font-weight:normal">{{ $run->period_label }} &middot; {{ $run->number }}</span><br>
                    <span class="muted" style="font-size:10px;font-weight:normal">Pay date {{ $run->pay_date->format('d M Y') }}</span>
                </td>
            </tr>
        </table>

        <table class="info">
            <tr>
                <td class="label">Employee</td><td><strong>{{ $p->employee_name }}</strong></td>
                <td class="label">Payroll no.</td><td>{{ $p->employee_number }}</td>
            </tr>
            <tr>
                <td class="label">Job title</td><td>{{ $p->job_title ?? '—' }}</td>
                <td class="label">Department</td><td>{{ $p->department ?? '—' }}</td>
            </tr>
            <tr>
                <td class="label">KRA PIN</td><td>{{ $p->kra_pin ?? '—' }}</td>
                <td class="label">ID number</td><td>{{ $p->national_id ?? '—' }}</td>
            </tr>
            <tr>
                <td class="label">NSSF no.</td><td>{{ $p->nssf_number ?? '—' }}</td>
                <td class="label">SHA/SHIF no.</td><td>{{ $p->shif_number ?? '—' }}</td>
            </tr>
            <tr>
                <td class="label">Paid by</td>
                <td>
                    @switch($p->payment_method)
                        @case('bank') {{ $p->bank_name }} {{ $p->bank_account_number ? '· A/C ' . $p->bank_account_number : '' }} @break
                        @case('mpesa') M-Pesa {{ $p->mpesa_phone }} @break
                        @default Cash
                    @endswitch
                </td>
                <td class="label">Days paid</td>
                <td>{{ (float) $p->days_worked_ratio < 1 ? number_format((float) $p->days_worked_ratio * 100, 1) . '% of month (pro-rated)' : 'Full month' }}</td>
            </tr>
        </table>

        <table class="section">
            <tr>
                <td class="col">
                    <table class="grid">
                        <tr><th>Earnings</th><th class="amt">KES</th></tr>
                        @foreach ($lines['earnings'] ?? [] as $line)
                            <tr><td>{{ $line['name'] }}@if (! ($line['taxable'] ?? true)) <span class="muted">(non-taxable)</span>@endif</td><td class="amt">{{ $m($line['amount']) }}</td></tr>
                        @endforeach
                        <tr class="total"><td>Gross pay</td><td class="amt">{{ $m($p->gross_pay) }}</td></tr>
                    </table>
                </td>
                <td style="width:2%"></td>
                <td class="col">
                    <table class="grid">
                        <tr><th>Deductions</th><th class="amt">KES</th></tr>
                        @foreach ($lines['deductions'] ?? [] as $line)
                            <tr><td>{{ $line['name'] }}</td><td class="amt">{{ $m($line['amount']) }}</td></tr>
                        @endforeach
                        <tr class="total"><td>Total deductions</td><td class="amt">{{ $m($p->total_deductions) }}</td></tr>
                    </table>
                </td>
            </tr>
        </table>

        <div class="net">NET PAY <span>KES {{ $m($p->net_pay) }}</span></div>

        <table class="section">
            <tr>
                <td class="col">
                    <table class="grid">
                        <tr><th>Tax computation</th><th class="amt">KES</th></tr>
                        <tr><td>Gross taxable earnings</td><td class="amt">{{ $m((float) $p->basic_salary + (float) $p->taxable_allowances) }}</td></tr>
                        <tr><td>Less NSSF (Tier I {{ $m($p->nssf_tier1_employee) }} + Tier II {{ $m($p->nssf_tier2_employee) }})</td><td class="amt">{{ $m($p->nssf_employee) }}</td></tr>
                        @if ((float) $p->pension_deduction > 0)
                            <tr><td>Less allowable pension</td><td class="amt">{{ $m($p->pension_deduction) }}</td></tr>
                        @endif
                        @php $allowable = (float) ($p->breakdown['allowable_deductions'] ?? 0) - (float) $p->nssf_employee - (float) $p->pension_deduction; @endphp
                        @if ($allowable > 0.004)
                            <tr><td>Less {{ $scheme }} and Housing Levy</td><td class="amt">{{ $m($allowable) }}</td></tr>
                        @endif
                        <tr class="total"><td>Taxable pay</td><td class="amt">{{ $m($p->taxable_pay) }}</td></tr>
                        @if ((float) ($p->breakdown['disability_exemption'] ?? 0) > 0)
                            <tr><td>Disability exemption</td><td class="amt">{{ $m($p->breakdown['disability_exemption']) }}</td></tr>
                        @endif
                        <tr><td>Tax charged{{ $p->is_resident ? '' : ' (non-resident flat rate)' }}</td><td class="amt">{{ $m($p->paye_before_relief) }}</td></tr>
                        @if ($p->is_resident)
                            <tr><td>Less personal relief</td><td class="amt">{{ $m($p->personal_relief) }}</td></tr>
                            @if ((float) $p->insurance_relief > 0)<tr><td>Less insurance relief</td><td class="amt">{{ $m($p->insurance_relief) }}</td></tr>@endif
                            @if ((float) $p->ahl_relief > 0)<tr><td>Less housing levy relief</td><td class="amt">{{ $m($p->ahl_relief) }}</td></tr>@endif
                        @endif
                        <tr class="total"><td>PAYE</td><td class="amt">{{ $m($p->paye) }}</td></tr>
                    </table>
                </td>
                <td style="width:2%"></td>
                <td class="col">
                    <table class="grid">
                        <tr><th>Employer contributions</th><th class="amt">KES</th></tr>
                        <tr><td>NSSF (employer)</td><td class="amt">{{ $m($p->nssf_employer) }}</td></tr>
                        <tr><td>Housing Levy (employer)</td><td class="amt">{{ $m($p->ahl_employer) }}</td></tr>
                        <tr><td>NITA levy</td><td class="amt">{{ $m($p->nita) }}</td></tr>
                        <tr class="total"><td>Total cost to employer</td><td class="amt">{{ $m($p->employer_cost) }}</td></tr>
                    </table>
                </td>
            </tr>
        </table>

        <div class="footer">
            Statutory deductions computed under the rates in force for {{ $run->period_label }}
            (PAYE from {{ $p->breakdown['rules']['paye'] ?? '—' }}, NSSF from {{ $p->breakdown['rules']['nssf'] ?? '—' }}, {{ $scheme }} from {{ $p->breakdown['rules']['health'] ?? '—' }}).
            This is a computer-generated payslip and does not require a signature. Please report any discrepancy to HR within 7 days.
        </div>
    </div>
@endforeach
</body>
</html>
