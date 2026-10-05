<?php

namespace Tests\Feature\HR;

use App\Models\User;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Services\Ledger;
use Modules\HR\Exceptions\HRException;
use Modules\HR\Models\Employee;
use Modules\HR\Models\PayrollRun;
use Modules\HR\Services\EmployeeService;
use Modules\HR\Services\PayrollService;
use Modules\HR\Services\PayslipService;
use Modules\HR\Services\StatutoryReportService;
use Tests\TestCase;

class PayrollTest extends TestCase
{
    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM', 'HR'];

    protected function staff(): array
    {
        $service = app(EmployeeService::class);

        $a = $service->create([
            'first_name' => 'Achieng', 'last_name' => 'Otieno', 'hire_date' => '2025-01-06',
            'basic_salary' => 50000, 'kra_pin' => 'A000000001Z', 'national_id' => '12345678',
            'payment_method' => 'bank', 'bank_name' => 'KCB', 'bank_account_number' => '1100223344',
        ]);

        $b = $service->create([
            'first_name' => 'Kiprono', 'last_name' => 'Kirui', 'hire_date' => '2025-03-01',
            'basic_salary' => 20000, 'payment_method' => 'mpesa', 'mpesa_phone' => '0712345678',
            'helb_monthly_deduction' => 1000,
        ]);
        $b->allowances()->create(['name' => 'Commuter allowance', 'amount' => 3000, 'is_taxable' => true]);
        $b->deductions()->create(['name' => 'Salary advance', 'amount' => 2000, 'ledger_account' => 'staff_advances']);
        $b->deductions()->create(['name' => 'Stima SACCO', 'amount' => 500]);

        // Terminated before the period: excluded.
        $c = $service->create(['first_name' => 'Gone', 'last_name' => 'Away', 'hire_date' => '2024-01-01', 'basic_salary' => 30000]);
        $service->terminate($c, '2026-01-31', 'resignation');

        return [$a, $b, $c];
    }

    protected function assertAllEntriesBalance(): void
    {
        foreach (JournalEntry::query()->with('lines')->get() as $entry) {
            $this->assertEqualsWithDelta((float) $entry->lines->sum('debit'), (float) $entry->lines->sum('credit'), 0.001, "{$entry->number} unbalanced");
        }
    }

    public function test_run_approve_pay_and_void(): void
    {
        $this->enterTenant();
        [$a, $b] = $this->staff();
        $payroll = app(PayrollService::class);
        $ledger = app(Ledger::class);

        $run = $payroll->createRun('2026-03', '2026-03-27');
        $this->assertSame(2, $run->employee_count);
        $this->assertStringStartsWith('PR-2026-', $run->number);

        $slipA = $run->payslips()->where('employee_id', $a->id)->firstOrFail();
        $this->assertSame('5845.85', $slipA->paye);
        $this->assertSame('39029.15', $slipA->net_pay);

        $slipB = $run->payslips()->where('employee_id', $b->id)->firstOrFail();
        $this->assertSame('23000.00', $slipB->gross_pay);
        $this->assertSame('2500.00', $slipB->other_deductions);

        // Duplicate period rejected.
        try {
            $payroll->createRun('2026-03');
            $this->fail('Duplicate run accepted');
        } catch (HRException) {
        }

        $run = $payroll->approve($run);
        $this->assertSame(PayrollRun::STATUS_APPROVED, $run->status);
        $this->assertNotNull($run->journal_entry_id);
        $this->assertAllEntriesBalance();

        $run->refresh();
        $this->assertEqualsWithDelta((float) $run->total_gross, $ledger->account('salaries_expense')->balance(), 0.001);
        $this->assertEqualsWithDelta((float) $run->total_paye, $ledger->account('paye_payable')->balance(), 0.001);
        $this->assertEqualsWithDelta((float) $run->total_nssf_employee + (float) $run->total_nssf_employer, $ledger->account('nssf_payable')->balance(), 0.001);
        $this->assertEqualsWithDelta((float) $run->total_shif, $ledger->account('shif_payable')->balance(), 0.001);
        $this->assertEqualsWithDelta((float) $run->total_ahl_employee + (float) $run->total_ahl_employer, $ledger->account('ahl_payable')->balance(), 0.001);
        $this->assertEqualsWithDelta(100.0, $ledger->account('nita_payable')->balance(), 0.001);
        $this->assertEqualsWithDelta(1000.0, $ledger->account('helb_payable')->balance(), 0.001);
        $this->assertEqualsWithDelta(500.0, $ledger->account('other_deductions_payable')->balance(), 0.001);
        $this->assertEqualsWithDelta(-2000.0, $ledger->account('staff_advances')->balance(), 0.001); // advance recovered
        $this->assertEqualsWithDelta((float) $run->total_net, $ledger->account('net_salaries_payable')->balance(), 0.001);
        $this->assertEqualsWithDelta((float) $run->total_employer_cost,
            $ledger->account('salaries_expense')->balance() + $ledger->account('employer_nssf_expense')->balance()
            + $ledger->account('employer_ahl_expense')->balance() + $ledger->account('nita_expense')->balance(), 0.001);

        // Approved runs cannot be recalculated.
        try {
            $payroll->recalculate($run);
            $this->fail('Recalculated approved run');
        } catch (HRException) {
        }

        $run = $payroll->markPaid($run, 'bank', '2026-03-31', 'EFT batch 7');
        $this->assertSame(PayrollRun::STATUS_PAID, $run->status);
        $this->assertEqualsWithDelta(0.0, $ledger->account('net_salaries_payable')->balance(), 0.001);
        $this->assertEqualsWithDelta(-(float) $run->total_net, $ledger->account('bank')->balance(), 0.001);
        $this->assertAllEntriesBalance();

        // Statutory reports and payslip PDF.
        $reports = app(StatutoryReportService::class);
        $p10 = $reports->report($run, 'p10');
        $this->assertCount(2, $p10['rows']);
        $this->assertSame('A000000001Z', $p10['rows'][0][0]);
        $this->assertSame('5845.85', $p10['rows'][0][19]);
        $mpesa = $reports->report($run, 'net_pay_mpesa');
        $this->assertSame('254712345678', $mpesa['rows'][0][0]);
        $this->assertStringContainsString('"Payroll Number",Surname', $reports->toCsv($reports->report($run, 'nssf')));
        $this->assertStringStartsWith('%PDF', app(PayslipService::class)->pdf($slipA)->output());

        $run = $payroll->void($run, 'Wrong period');
        $this->assertSame(PayrollRun::STATUS_VOID, $run->status);
        foreach (['salaries_expense', 'paye_payable', 'nssf_payable', 'net_salaries_payable', 'bank', 'staff_advances'] as $key) {
            $this->assertEqualsWithDelta(0.0, $ledger->account($key)->balance(), 0.001, $key);
        }
        $this->assertAllEntriesBalance();

        // A new run for the period is allowed after voiding.
        $this->assertSame(PayrollRun::STATUS_DRAFT, $payroll->createRun('2026-03')->status);
    }

    public function test_mid_month_joiner_is_pro_rated(): void
    {
        $this->enterTenant();
        app(EmployeeService::class)->create(['first_name' => 'New', 'last_name' => 'Joiner', 'hire_date' => '2026-04-16', 'basic_salary' => 30000]);

        $slip = app(PayrollService::class)->createRun('2026-04')->payslips()->firstOrFail();
        $this->assertSame('0.5000', $slip->days_worked_ratio); // 15 of 30 days
        $this->assertSame('15000.00', $slip->basic_salary);
    }

    public function test_payroll_requires_permission_and_paid_needs_cash_account(): void
    {
        $this->enterTenant();
        $this->staff();
        $run = app(PayrollService::class)->createRun('2026-03');

        try {
            app(PayrollService::class)->markPaid(PayrollRun::find($run->id)->forceFill(['status' => 'approved']), 'salaries_expense');
            $this->fail('Paid from an expense account');
        } catch (HRException $e) {
            $this->assertStringContainsString('bank, M-Pesa or cash', $e->getMessage());
        }

        $viewer = User::create(['name' => 'Viewer', 'email' => 'viewer@example.test', 'password' => 'secret-password']);
        $viewer->assignRole('Viewer');
        $this->actingAs($viewer);

        $this->expectException(HRException::class);
        $this->expectExceptionMessage('permission');
        app(PayrollService::class)->approve($run);
    }

    public function test_plan_employee_limit_is_enforced(): void
    {
        $this->enterTenant('business'); // max_employees = 0

        $this->expectException(HRException::class);
        app(EmployeeService::class)->create(['first_name' => 'No', 'last_name' => 'Room', 'hire_date' => '2026-01-01']);
    }
}
