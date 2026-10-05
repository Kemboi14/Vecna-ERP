<?php

namespace Modules\HR\Services;

use App\Models\Scopes\BranchScope;
use Illuminate\Support\Collection;
use Modules\Core\Payments\Daraja;
use Modules\Core\Services\Settings;
use Modules\Core\Support\Money;
use Modules\HR\Exceptions\HRException;
use Modules\HR\Models\Employee;
use Modules\HR\Models\PayrollRun;
use Modules\HR\Models\Payslip;

/**
 * Monthly statutory schedules and payment lists from a payroll run.
 *
 * Each report returns ['title', 'filename', 'headers' => list<string>, 'rows' => list<list<mixed>>, 'totals' => list<mixed>|null].
 *
 * Format assumptions (verify against the current templates before uploading):
 *  - p10: KRA iTax P10 "B_Employees_Dtls" sheet for primary employees, condensed to the columns
 *    an SME without car/housing benefits uses. Copy the columns into the iTax Excel template
 *    (it validates and generates the upload zip); amounts are whole-cent numbers without commas.
 *  - nssf: NSSF employer portal bulk contribution upload (payroll number, surname, other names,
 *    ID, KRA PIN, NSSF number, gross pay) plus the Tier I / Tier II split for reconciliation.
 *  - shif: SHA employer portal bulk contribution upload (ID number, names, SHA/SHIF number,
 *    phone, gross pay, contribution).
 *  - housing_levy: Affordable Housing Levy schedule (filed on iTax alongside PAYE): PIN, name,
 *    ID, gross pay, employee and employer levy.
 *  - net_pay_bank: generic bank bulk-transfer file (most Kenyan banks accept a CSV with these columns).
 *  - net_pay_mpesa: M-Pesa bulk (B2C) payment upload: phone in 2547XXXXXXXX format, amount, name.
 */
class StatutoryReportService
{
    public const REPORTS = [
        'p10' => 'P10 PAYE return (KRA)',
        'nssf' => 'NSSF contributions schedule',
        'shif' => 'SHIF contributions schedule (SHA)',
        'housing_levy' => 'Housing Levy schedule',
        'net_pay_bank' => 'Net pay — bank transfer list',
        'net_pay_mpesa' => 'Net pay — M-Pesa bulk payment list',
    ];

    public function __construct(protected Settings $settings)
    {
    }

    /** @return array{title: string, filename: string, headers: list<string>, rows: list<list<mixed>>, totals: list<mixed>|null} */
    public function report(PayrollRun $run, string $report): array
    {
        if ($run->status === PayrollRun::STATUS_VOID) {
            throw new HRException("Payroll {$run->number} is void; it has no statutory returns.");
        }

        return match ($report) {
            'p10' => $this->p10($run),
            'nssf' => $this->nssf($run),
            'shif' => $this->shif($run),
            'housing_levy' => $this->housingLevy($run),
            'net_pay_bank' => $this->netPay($run, 'bank'),
            'net_pay_mpesa' => $this->netPay($run, 'mpesa'),
            default => throw new HRException("Unknown report \"{$report}\"."),
        };
    }

    public function p10(PayrollRun $run): array
    {
        $rows = $this->payslips($run)->map(fn (Payslip $p) => [
            $p->kra_pin,
            $p->employee_name,
            $p->is_resident ? 'Resident' : 'Non-Resident',
            'Primary Employee',
            self::n($p->basic_salary),
            self::n($p->taxable_allowances),
            self::n((float) $p->basic_salary + (float) $p->taxable_allowances),
            self::n(0),
            self::n((float) $p->basic_salary + (float) $p->taxable_allowances),
            self::n((float) $p->nssf_employee + (float) $p->pension_contribution),
            self::n((float) $p->nssf_employee + (float) $p->pension_deduction),
            self::n($this->deductedHealth($p)),
            self::n($this->deductedAhl($p)),
            $p->has_disability_exemption ? 'Yes' : 'No',
            self::n($p->taxable_pay),
            self::n($p->paye_before_relief),
            self::n($p->is_resident ? $p->personal_relief : 0),
            self::n($p->insurance_relief),
            self::n($p->ahl_relief),
            self::n($p->paye),
        ])->all();

        return [
            'title' => 'P10 PAYE return — ' . $run->period_label,
            'filename' => "P10-{$run->period}.csv",
            'headers' => [
                'PIN of Employee', 'Name of Employee', 'Residential Status', 'Type of Employee',
                'Basic Salary', 'Other Allowances', 'Total Cash Pay', 'Total Non-Cash Pay', 'Total Gross Pay',
                'Actual Pension Contribution (NSSF + scheme)', 'Allowable Pension Deduction',
                'SHIF Deduction', 'Housing Levy Deduction', 'Person with Disability (exempt KES 150,000)',
                'Taxable Pay', 'Tax Payable', 'Monthly Personal Relief', 'Insurance Relief', 'Housing Levy Relief', 'PAYE Tax',
            ],
            'rows' => $rows,
            'totals' => $this->totalsRow($rows, 4),
        ];
    }

    public function nssf(PayrollRun $run): array
    {
        $rows = $this->payslips($run)->map(function (Payslip $p) {
            $employee = $p->employee;

            return [
                $p->employee_number,
                $employee?->last_name ?? $p->employee_name,
                $employee ? trim("{$employee->first_name} {$employee->middle_name}") : '',
                $p->national_id,
                $p->kra_pin,
                $p->nssf_number,
                self::n((float) $p->basic_salary + (float) $p->taxable_allowances),
                self::n($p->nssf_tier1_employee),
                self::n($p->nssf_tier1_employer),
                self::n($p->nssf_tier2_employee),
                self::n($p->nssf_tier2_employer),
                self::n((float) $p->nssf_employee + (float) $p->nssf_employer),
            ];
        })->all();

        return [
            'title' => 'NSSF contributions — ' . $run->period_label,
            'filename' => "NSSF-{$run->period}.csv",
            'headers' => ['Payroll Number', 'Surname', 'Other Names', 'ID Number', 'KRA PIN', 'NSSF Number', 'Gross Pay',
                'Tier I Employee', 'Tier I Employer', 'Tier II Employee', 'Tier II Employer', 'Total Contribution'],
            'rows' => $rows,
            'totals' => $this->totalsRow($rows, 6),
        ];
    }

    public function shif(PayrollRun $run): array
    {
        $rows = $this->payslips($run)->map(function (Payslip $p) {
            $employee = $p->employee;

            return [
                $p->employee_number,
                $employee?->first_name ?? $p->employee_name,
                $employee ? trim("{$employee->middle_name} {$employee->last_name}") : '',
                $p->national_id,
                $p->kra_pin,
                $p->shif_number,
                $employee?->phone,
                self::n((float) $p->basic_salary + (float) $p->taxable_allowances),
                self::n($p->shif),
            ];
        })->all();

        return [
            'title' => 'SHIF contributions — ' . $run->period_label,
            'filename' => "SHIF-{$run->period}.csv",
            'headers' => ['Payroll Number', 'First Name', 'Last Name', 'ID Number', 'KRA PIN', 'SHA/SHIF Number', 'Phone', 'Gross Pay', 'Contribution'],
            'rows' => $rows,
            'totals' => $this->totalsRow($rows, 7),
        ];
    }

    public function housingLevy(PayrollRun $run): array
    {
        $rows = $this->payslips($run)->map(fn (Payslip $p) => [
            $p->kra_pin,
            $p->employee_name,
            $p->national_id,
            self::n((float) $p->basic_salary + (float) $p->taxable_allowances),
            self::n($p->ahl_employee),
            self::n($p->ahl_employer),
            self::n((float) $p->ahl_employee + (float) $p->ahl_employer),
        ])->all();

        return [
            'title' => 'Affordable Housing Levy — ' . $run->period_label,
            'filename' => "HousingLevy-{$run->period}.csv",
            'headers' => ['PIN of Employee', 'Name of Employee', 'ID Number', 'Gross Pay', 'Employee Levy (1.5%)', 'Employer Levy (1.5%)', 'Total Levy'],
            'rows' => $rows,
            'totals' => $this->totalsRow($rows, 3),
        ];
    }

    public function netPay(PayrollRun $run, string $method): array
    {
        $payslips = $this->payslips($run)->filter(fn (Payslip $p) => $p->payment_method === $method && (float) $p->net_pay > 0);
        $reference = "Salary {$run->period}";

        if ($method === 'mpesa') {
            $rows = $payslips->map(function (Payslip $p) use ($reference) {
                try {
                    $phone = Daraja::normalizePhone((string) $p->mpesa_phone);
                } catch (\InvalidArgumentException) {
                    $phone = 'INVALID: ' . $p->mpesa_phone;
                }

                return [$phone, $p->employee_name, self::n($p->net_pay), $p->employee_number, $reference];
            })->values()->all();

            return [
                'title' => 'M-Pesa salary payments — ' . $run->period_label,
                'filename' => "NetPay-MPesa-{$run->period}.csv",
                'headers' => ['Phone Number', 'Name', 'Amount', 'Payroll Number', 'Reference'],
                'rows' => $rows,
                'totals' => $this->totalsRow($rows, 2, 3),
            ];
        }

        $rows = $payslips->map(fn (Payslip $p) => [
            $p->employee_number,
            $p->employee?->bank_account_name ?: $p->employee_name,
            $p->bank_name,
            $p->bank_code,
            $p->bank_branch,
            $p->bank_account_number,
            self::n($p->net_pay),
            $reference,
        ])->values()->all();

        return [
            'title' => 'Bank salary transfers — ' . $run->period_label,
            'filename' => "NetPay-Bank-{$run->period}.csv",
            'headers' => ['Payroll Number', 'Account Name', 'Bank', 'Bank Code', 'Branch', 'Account Number', 'Amount', 'Reference'],
            'rows' => $rows,
            'totals' => $this->totalsRow($rows, 6, 7),
        ];
    }

    /** Render a report as CSV (RFC 4180, UTF-8, totals row last when present). */
    public function toCsv(array $report, bool $withTotals = false): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $report['headers'], ',', '"', '');

        foreach ($report['rows'] as $row) {
            fputcsv($handle, array_map(fn ($v) => $v ?? '', $row), ',', '"', '');
        }

        if ($withTotals && ! empty($report['totals'])) {
            fputcsv($handle, array_map(fn ($v) => $v ?? '', $report['totals']), ',', '"', '');
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /** @return Collection<int, Payslip> */
    protected function payslips(PayrollRun $run): Collection
    {
        return $run->payslips()
            ->with(['employee' => fn ($q) => $q->withoutGlobalScope(BranchScope::class)])
            ->orderBy('employee_number')
            ->get();
    }

    protected function deductedHealth(Payslip $p): float
    {
        $rule = KenyaPayrollCalculator::rule('paye', $p->payrollRun?->period_end ?? now());

        return ($rule['deductible']['shif'] ?? false) ? (float) $p->shif : 0.0;
    }

    protected function deductedAhl(Payslip $p): float
    {
        $rule = KenyaPayrollCalculator::rule('paye', $p->payrollRun?->period_end ?? now());

        return ($rule['deductible']['ahl'] ?? false) ? (float) $p->ahl_employee : 0.0;
    }

    /** Totals row summing numeric columns from $fromIndex (up to $toIndex exclusive). */
    protected function totalsRow(array $rows, int $fromIndex, ?int $toIndex = null): ?array
    {
        if ($rows === []) {
            return null;
        }

        $width = count($rows[0]);
        $toIndex ??= $width;
        $totals = array_fill(0, $width, null);
        $totals[0] = 'TOTAL';

        for ($i = $fromIndex; $i < $toIndex; $i++) {
            $totals[$i] = self::n(array_sum(array_map(fn ($r) => is_numeric($r[$i]) ? (float) $r[$i] : 0, $rows)));
        }

        return $totals;
    }

    /** Plain 2-decimal number for CSV files (no thousands separators). */
    protected static function n(float|int|string|null $value): string
    {
        return number_format(Money::round($value), 2, '.', '');
    }
}
