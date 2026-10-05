<?php

namespace Modules\HR\Services;

use App\Models\Scopes\BranchScope;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\DocumentNumber;
use Modules\Core\Services\Settings;
use Modules\Core\Support\Money;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Models\Account;
use Modules\Finance\Services\AuditService;
use Modules\Finance\Services\Ledger;
use Modules\Finance\Services\PostingService;
use Modules\HR\Exceptions\HRException;
use Modules\HR\Models\Employee;
use Modules\HR\Models\EmployeeAllowance;
use Modules\HR\Models\EmployeeDeduction;
use Modules\HR\Models\PayrollRun;
use Modules\HR\Models\Payslip;

/**
 * Monthly payroll workflow: create (draft, payslips calculated) -> approve (salary journal)
 * -> mark paid (net pay journal) ; void reverses whatever was posted.
 *
 * Salary journal (dated at period end, or the pay date when that is earlier):
 *   Dr Salaries and Wages (gross)          Cr PAYE Payable
 *   Dr Employer NSSF                       Cr NSSF Payable (employee + employer)
 *   Dr Employer Housing Levy               Cr SHIF Payable
 *   Dr NITA Levy                           Cr Housing Levy Payable (employee + employer)
 *                                          Cr NITA Payable, HELB Payable
 *                                          Cr Other Deductions Payable (pension, SACCO...)
 *                                          Cr Staff Advances (advance/loan recoveries)
 *                                          Cr Net Salaries Payable
 */
class PayrollService
{
    public function __construct(
        protected KenyaPayrollCalculator $calculator,
        protected PostingService $posting,
        protected Ledger $ledger,
        protected AuditService $audit,
        protected Settings $settings,
    ) {
    }

    public function createRun(string $period, CarbonInterface|string|null $payDate = null, ?string $notes = null): PayrollRun
    {
        $this->authorizeProcessing();

        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            throw new HRException('The payroll period must be a month in the form YYYY-MM.');
        }

        $start = CarbonImmutable::parse("{$period}-01")->startOfDay();
        $end = $start->endOfMonth()->startOfDay();

        if ($payDate) {
            $payDate = CarbonImmutable::parse($payDate)->startOfDay();
        } else {
            $day = min(max(1, (int) $this->settings->get('payroll.pay_day', 28)), $end->day);
            $payDate = $start->setDay($day);
        }

        if ($payDate->lt($start)) {
            throw new HRException('The pay date cannot be before the start of the payroll period.');
        }

        return DB::transaction(function () use ($period, $start, $end, $payDate, $notes) {
            $existing = PayrollRun::query()->where('period', $period)->where('status', '!=', PayrollRun::STATUS_VOID)->lockForUpdate()->first();

            if ($existing) {
                throw new HRException("Payroll {$existing->number} already exists for {$start->format('F Y')}. Recalculate or void it instead.");
            }

            $run = new PayrollRun(['period' => $period, 'pay_date' => $payDate->toDateString(), 'notes' => $notes]);
            $run->forceFill([
                'number' => DocumentNumber::next('PR', $end),
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'status' => PayrollRun::STATUS_DRAFT,
                'created_by' => auth()->id(),
            ])->save();

            $this->generatePayslips($run);
            $this->audit->record($run, 'created', "Payroll for {$start->format('F Y')} created with {$run->employee_count} employees");

            return $run->refresh();
        });
    }

    /** Rebuild every payslip of a draft run from current employee data. */
    public function recalculate(PayrollRun $run): PayrollRun
    {
        $this->authorizeProcessing();
        $this->assertStatus($run, PayrollRun::STATUS_DRAFT, 'recalculated');

        return DB::transaction(function () use ($run) {
            $this->generatePayslips($run);
            $this->audit->record($run, 'recalculated', "Payroll recalculated ({$run->employee_count} employees)");

            return $run->refresh();
        });
    }

    /**
     * Calculator inputs for an employee in a period (basic and allowances pro-rated by
     * calendar days employed when they join or leave mid-month).
     *
     * @return array{inputs: array<string, mixed>, ratio: float}
     */
    public function inputsFor(Employee $employee, CarbonInterface $start, CarbonInterface $end): array
    {
        $from = $employee->hire_date && $employee->hire_date->gt($start) ? CarbonImmutable::parse($employee->hire_date) : CarbonImmutable::parse($start);
        $to = $employee->termination_date && $employee->termination_date->lt($end) ? CarbonImmutable::parse($employee->termination_date) : CarbonImmutable::parse($end);
        $daysInPeriod = $start->diffInDays($end) + 1;
        $ratio = $to->lt($from) ? 0.0 : round(($from->diffInDays($to) + 1) / $daysInPeriod, 4);

        $allowances = $employee->allowances()->effectiveBetween($start, $end)->orderBy('id')->get()
            ->map(fn (EmployeeAllowance $a) => [
                'name' => $a->name,
                'amount' => Money::round((float) $a->amount * $ratio),
                'taxable' => $a->is_taxable,
            ])->all();

        $deductions = $employee->deductions()->effectiveBetween($start, $end)->orderBy('id')->get()
            ->map(fn (EmployeeDeduction $d) => [
                'name' => $d->name,
                'amount' => (float) $d->amount,
                'account' => $d->ledger_account ?: 'other_deductions_payable',
            ])->all();

        return [
            'ratio' => $ratio,
            'inputs' => [
                'basic_salary' => Money::round((float) $employee->basic_salary * $ratio),
                'allowances' => $allowances,
                'deductions' => $deductions,
                'helb' => (float) $employee->helb_monthly_deduction,
                'pension_contribution' => (float) $employee->pension_contribution,
                'insurance_premium' => (float) $employee->insurance_premium,
                'is_resident' => $employee->is_resident,
                'has_disability_exemption' => $employee->has_disability_exemption,
            ],
        ];
    }

    public function approve(PayrollRun $run): PayrollRun
    {
        $this->authorizeProcessing();
        $this->assertStatus($run, PayrollRun::STATUS_DRAFT, 'approved');

        $payslips = $run->payslips()->get();

        if ($payslips->isEmpty()) {
            throw new HRException('This payroll has no payslips. Add active employees and recalculate.');
        }

        if ($negative = $payslips->first(fn (Payslip $p) => (float) $p->net_pay < 0)) {
            throw new HRException("Net pay for {$negative->employee_name} is negative. Reduce their deductions and recalculate.");
        }

        return DB::transaction(function () use ($run) {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            $this->assertStatus($run, PayrollRun::STATUS_DRAFT, 'approved');

            $entry = $this->posting->post(
                date: $this->accrualDate($run),
                description: "Payroll {$run->number} for {$run->period_label}",
                lines: $this->journalLines($run),
                source: $run,
                reference: $run->number,
            );

            $run->forceFill([
                'status' => PayrollRun::STATUS_APPROVED,
                'journal_entry_id' => $entry->id,
                'approved_by' => auth()->id(),
                'approved_at' => now(),
            ])->save();

            $this->audit->record($run, 'approved', "Payroll approved and posted ({$entry->number}); net pay " . Money::format($run->total_net));

            return $run;
        });
    }

    /**
     * Record payment of net salaries from a money account.
     *
     * @param Account|int|string $account Account, account id, payment method (bank, mpesa, cash) or system key
     */
    public function markPaid(PayrollRun $run, Account|int|string $account = 'bank', CarbonInterface|string|null $date = null, ?string $reference = null): PayrollRun
    {
        $this->authorizeProcessing();
        $this->assertStatus($run, PayrollRun::STATUS_APPROVED, 'marked as paid');

        $account = $this->resolvePaymentAccount($account);
        $date = $date ? CarbonImmutable::parse($date)->startOfDay() : CarbonImmutable::today();

        if ($date->lt($this->accrualDate($run))) {
            throw new HRException('The payment date cannot be before the payroll posting date (' . $this->accrualDate($run)->format('d M Y') . ').');
        }

        return DB::transaction(function () use ($run, $account, $date, $reference) {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            $this->assertStatus($run, PayrollRun::STATUS_APPROVED, 'marked as paid');

            $entry = $this->posting->post(
                date: $date,
                description: "Net salaries paid for {$run->period_label} ({$run->number})",
                lines: [
                    ['account' => 'net_salaries_payable', 'debit' => (float) $run->total_net, 'description' => 'Net salaries'],
                    ['account' => $account, 'credit' => (float) $run->total_net, 'description' => $reference ?: 'Salary payment'],
                ],
                source: $run,
                reference: $reference ?: $run->number,
            );

            $run->forceFill([
                'status' => PayrollRun::STATUS_PAID,
                'payment_journal_entry_id' => $entry->id,
                'payment_account_id' => $account->id,
                'payment_reference' => $reference,
                'paid_by' => auth()->id(),
                'paid_at' => $date->setTimeFrom(now()),
            ])->save();

            $this->audit->record($run, 'paid', "Net salaries paid from {$account->code} {$account->name} ({$entry->number})");

            return $run;
        });
    }

    /** Void a run; every journal it posted is reversed. */
    public function void(PayrollRun $run, string $reason): PayrollRun
    {
        $this->authorizeProcessing();

        if (trim($reason) === '') {
            throw new HRException('Give a reason for voiding the payroll.');
        }

        if ($run->status === PayrollRun::STATUS_VOID) {
            throw new HRException("Payroll {$run->number} is already void.");
        }

        return DB::transaction(function () use ($run, $reason) {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);

            if ($run->status !== PayrollRun::STATUS_DRAFT) {
                $this->posting->reverseForSource($run, "Payroll {$run->number} voided: {$reason}");
            }

            $run->forceFill([
                'status' => PayrollRun::STATUS_VOID,
                'voided_by' => auth()->id(),
                'voided_at' => now(),
                'void_reason' => mb_substr($reason, 0, 255),
            ])->save();

            $this->audit->record($run, 'voided', "Payroll voided: {$reason}");

            return $run;
        });
    }

    /** @return list<array<string, mixed>> Journal lines for a run's approval entry. */
    public function journalLines(PayrollRun $run): array
    {
        $payslips = $run->payslips()->get();
        $sum = fn (string $column) => Money::round($payslips->sum(fn (Payslip $p) => (float) $p->{$column}));

        // Pension and other deductions credited to the account chosen on each deduction.
        $byAccount = [];

        foreach ($payslips as $payslip) {
            foreach ($payslip->breakdown['lines']['deductions'] ?? [] as $line) {
                if (in_array($line['code'] ?? null, ['pension', 'other'], true)) {
                    $key = $line['account'] ?? 'other_deductions_payable';
                    $byAccount[$key] = Money::round(($byAccount[$key] ?? 0) + (float) $line['amount']);
                }
            }
        }

        $lines = [
            ['account' => 'salaries_expense', 'debit' => $sum('gross_pay'), 'description' => 'Gross salaries and wages'],
            ['account' => 'employer_nssf_expense', 'debit' => $sum('nssf_employer'), 'description' => 'Employer NSSF'],
            ['account' => 'employer_ahl_expense', 'debit' => $sum('ahl_employer'), 'description' => 'Employer Housing Levy'],
            ['account' => 'nita_expense', 'debit' => $sum('nita'), 'description' => 'NITA levy'],
            ['account' => 'paye_payable', 'credit' => $sum('paye'), 'description' => 'PAYE'],
            ['account' => 'nssf_payable', 'credit' => Money::round($sum('nssf_employee') + $sum('nssf_employer')), 'description' => 'NSSF employee + employer'],
            ['account' => 'shif_payable', 'credit' => $sum('shif'), 'description' => 'SHIF'],
            ['account' => 'ahl_payable', 'credit' => Money::round($sum('ahl_employee') + $sum('ahl_employer')), 'description' => 'Housing Levy employee + employer'],
            ['account' => 'nita_payable', 'credit' => $sum('nita'), 'description' => 'NITA levy'],
            ['account' => 'helb_payable', 'credit' => $sum('helb'), 'description' => 'HELB loan repayments'],
        ];

        foreach ($byAccount as $key => $amount) {
            $lines[] = ['account' => $key, 'credit' => $amount, 'description' => $key === 'staff_advances' ? 'Staff advance recoveries' : 'Pension and other deductions'];
        }

        $lines[] = ['account' => 'net_salaries_payable', 'credit' => $sum('net_pay'), 'description' => 'Net salaries payable'];

        return $lines;
    }

    protected function generatePayslips(PayrollRun $run): void
    {
        $run->payslips()->delete();

        $start = CarbonImmutable::parse($run->period_start);
        $end = CarbonImmutable::parse($run->period_end);

        $employees = Employee::query()
            ->withoutGlobalScope(BranchScope::class)
            ->payableBetween($start, $end)
            ->with(['department', 'jobTitle'])
            ->orderBy('employee_number')
            ->get();

        foreach ($employees as $employee) {
            ['inputs' => $inputs, 'ratio' => $ratio] = $this->inputsFor($employee, $start, $end);
            $result = $this->calculator->calculate($inputs, $end);

            $payslip = new Payslip();
            $payslip->forceFill(array_merge(
                [
                    'payroll_run_id' => $run->id,
                    'employee_id' => $employee->id,
                    'employee_number' => $employee->employee_number,
                    'employee_name' => $employee->full_name,
                    'national_id' => $employee->national_id,
                    'kra_pin' => $employee->kra_pin,
                    'nssf_number' => $employee->nssf_number,
                    'shif_number' => $employee->shif_number,
                    'department' => $employee->department?->name,
                    'job_title' => $employee->jobTitle?->name,
                    'payment_method' => $employee->payment_method,
                    'bank_name' => $employee->bank_name,
                    'bank_branch' => $employee->bank_branch,
                    'bank_code' => $employee->bank_code,
                    'bank_account_number' => $employee->bank_account_number,
                    'mpesa_phone' => $employee->mpesa_phone,
                    'is_resident' => $employee->is_resident,
                    'has_disability_exemption' => $employee->has_disability_exemption,
                    'days_worked_ratio' => $ratio,
                    'breakdown' => [
                        'lines' => $result['lines'],
                        'rules' => $result['rules'],
                        'warnings' => $result['warnings'],
                        'health_scheme' => $result['health_scheme'],
                        'statutory_earnings' => $result['statutory_earnings'],
                        'allowable_deductions' => $result['allowable_deductions'],
                        'disability_exemption' => $result['disability_exemption'],
                    ],
                ],
                array_intersect_key($result, array_flip(Payslip::MONEY_COLUMNS)),
            ))->save();
        }

        $this->refreshTotals($run);
    }

    protected function refreshTotals(PayrollRun $run): void
    {
        $payslips = $run->payslips()->get();
        $totals = ['employee_count' => $payslips->count()];

        foreach (PayrollRun::TOTAL_COLUMNS as $total => $column) {
            $totals[$total] = Money::round($payslips->sum(fn (Payslip $p) => (float) $p->{$column}));
        }

        $run->forceFill($totals)->save();
    }

    protected function accrualDate(PayrollRun $run): CarbonImmutable
    {
        $end = CarbonImmutable::parse($run->period_end);
        $pay = CarbonImmutable::parse($run->pay_date);

        return $pay->lt($end) ? $pay : $end;
    }

    protected function resolvePaymentAccount(Account|int|string $account): Account
    {
        try {
            $resolved = match (true) {
                $account instanceof Account => $account,
                is_int($account) || ctype_digit((string) $account) => Account::query()->find((int) $account),
                array_key_exists($account, (array) config('vecna.payment_methods', [])) => $this->ledger->paymentAccount($account),
                default => $this->ledger->account($account),
            };
        } catch (AccountingException $e) {
            throw new HRException($e->getMessage(), 0, $e);
        }

        if (! $resolved || ! $resolved->is_cash_account || ! $resolved->is_active) {
            throw new HRException('Choose an active bank, M-Pesa or cash account to pay salaries from.');
        }

        return $resolved;
    }

    protected function assertStatus(PayrollRun $run, string $status, string $action): void
    {
        if ($run->status !== $status) {
            throw new HRException("Payroll {$run->number} is {$run->status} and cannot be {$action}.");
        }
    }

    protected function authorizeProcessing(): void
    {
        $user = auth()->user();

        if ($user && ! $user->can('payroll.process')) {
            throw new HRException('You do not have permission to process payroll (payroll.process).');
        }
    }
}
