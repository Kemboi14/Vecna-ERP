<?php

namespace Tests\Feature\HR;

use Illuminate\Support\Carbon;
use Modules\HR\Services\KenyaPayrollCalculator;
use Tests\TestCase;

/**
 * Worked examples, computed by hand from config/kenya.php (no database needed).
 */
class KenyaPayrollCalculatorTest extends TestCase
{
    protected function calc(array $inputs, string $date): array
    {
        return (new KenyaPayrollCalculator())->calculate($inputs, Carbon::parse($date));
    }

    public function test_basic_50000_in_march_2026(): void
    {
        $r = $this->calc(['basic_salary' => 50000], '2026-03-31');

        // NSSF: LEL 9,000 / UEL 108,000 at 6%.
        $this->assertSame(540.0, $r['nssf_tier1_employee']);
        $this->assertSame(2460.0, $r['nssf_tier2_employee']);
        $this->assertSame(3000.0, $r['nssf_employee']);
        $this->assertSame(3000.0, $r['nssf_employer']);
        $this->assertSame(1375.0, $r['shif']);
        $this->assertSame(750.0, $r['ahl_employee']);
        $this->assertSame(750.0, $r['ahl_employer']);
        // SHIF and AHL deductible since 27 Dec 2024.
        $this->assertSame(44875.0, $r['taxable_pay']);
        // 24,000 x 10% + 8,333 x 25% + 12,542 x 30% = 2,400 + 2,083.25 + 3,762.60
        $this->assertSame(8245.85, $r['paye_before_relief']);
        $this->assertSame(2400.0, $r['personal_relief']);
        $this->assertSame(0.0, $r['insurance_relief']);
        $this->assertSame(0.0, $r['ahl_relief']);
        $this->assertSame(5845.85, $r['paye']);
        $this->assertSame(10970.85, $r['total_deductions']);
        $this->assertSame(39029.15, $r['net_pay']);
        $this->assertSame(50.0, $r['nita']);
        $this->assertSame(53800.0, $r['employer_cost']);
        $this->assertSame('SHIF', $r['health_scheme']);
    }

    public function test_low_earner_pays_no_paye(): void
    {
        $r = $this->calc(['basic_salary' => 20000], '2026-03-31');

        $this->assertSame(1200.0, $r['nssf_employee']); // 540 + 6% x 11,000
        $this->assertSame(550.0, $r['shif']);
        $this->assertSame(300.0, $r['ahl_employee']);
        $this->assertSame(17950.0, $r['taxable_pay']);
        $this->assertSame(1795.0, $r['paye_before_relief']);
        $this->assertSame(0.0, $r['paye']); // relief exceeds tax; never negative
        $this->assertSame(17950.0, $r['net_pay']);
    }

    public function test_shif_minimum_applies(): void
    {
        $r = $this->calc(['basic_salary' => 8000], '2026-03-31');

        $this->assertSame(300.0, $r['shif']); // 2.75% = 220, minimum 300
        $this->assertSame(480.0, $r['nssf_employee']); // below LEL: tier I only
        $this->assertSame(0.0, $r['nssf_tier2_employee']);
    }

    public function test_june_2024_applies_old_rules(): void
    {
        $r = $this->calc(['basic_salary' => 50000], '2024-06-30');

        // NSSF Feb 2024: LEL 7,000 / UEL 36,000.
        $this->assertSame(420.0, $r['nssf_tier1_employee']);
        $this->assertSame(1740.0, $r['nssf_tier2_employee']);
        $this->assertSame(2160.0, $r['nssf_employee']);
        // NHIF band 50,000 - 59,999.
        $this->assertSame('NHIF', $r['health_scheme']);
        $this->assertSame(1200.0, $r['shif']);
        $this->assertSame(750.0, $r['ahl_employee']);
        // Only NSSF deductible.
        $this->assertSame(47840.0, $r['taxable_pay']);
        // 2,400 + 2,083.25 + 15,507 x 30% (4,652.10)
        $this->assertSame(9135.35, $r['paye_before_relief']);
        $this->assertSame(180.0, $r['insurance_relief']); // 15% of NHIF
        $this->assertSame(112.5, $r['ahl_relief']); // 15% of AHL
        $this->assertSame(6442.85, $r['paye']);
        $this->assertSame(39447.15, $r['net_pay']);
    }

    public function test_period_rule_selection_switches_on_effective_dates(): void
    {
        // November 2024: SHIF in force but not yet deductible.
        $nov = $this->calc(['basic_salary' => 50000], '2024-11-30');
        $this->assertSame('SHIF', $nov['health_scheme']);
        $this->assertSame(1375.0, $nov['shif']);
        $this->assertSame(47840.0, $nov['taxable_pay']);

        // December 2024 (period end after 27 Dec): SHIF and AHL deductible, no AHL relief.
        $dec = $this->calc(['basic_salary' => 50000], '2024-12-31');
        $this->assertSame(Round(50000 - 2160 - 1375 - 750, 2), $dec['taxable_pay']);
        $this->assertSame(0.0, $dec['ahl_relief']);
    }

    public function test_pension_and_insurance_relief_and_allowances(): void
    {
        $r = $this->calc([
            'basic_salary' => 45000,
            'allowances' => [
                ['name' => 'House allowance', 'amount' => 5000, 'taxable' => true],
                ['name' => 'Mileage reimbursement', 'amount' => 2000, 'taxable' => false],
            ],
            'pension_contribution' => 5000,
            'insurance_premium' => 2000,
            'helb' => 1500,
            'deductions' => [['name' => 'SACCO', 'amount' => 1000]],
        ], '2026-03-31');

        $this->assertSame(50000.0, $r['statutory_earnings']);
        $this->assertSame(52000.0, $r['gross_pay']);
        $this->assertSame(5000.0, $r['pension_deduction']);
        $this->assertSame(39875.0, $r['taxable_pay']); // 44,875 - 5,000
        // 2,400 + 2,083.25 + 7,542 x 30% = 6,745.85 ; - 2,400 - 300 (15% of 2,000)
        $this->assertSame(300.0, $r['insurance_relief']);
        $this->assertSame(4045.85, $r['paye']);
        $expectedDeductions = round(3000 + 1375 + 750 + 4045.85 + 1500 + 5000 + 1000, 2);
        $this->assertSame($expectedDeductions, $r['total_deductions']);
        $this->assertSame(round(52000 - $expectedDeductions, 2), $r['net_pay']);
    }

    public function test_pension_deduction_is_capped_together_with_nssf(): void
    {
        $r = $this->calc(['basic_salary' => 200000, 'pension_contribution' => 40000], '2026-03-31');

        $this->assertSame(6480.0, $r['nssf_employee']); // capped at UEL 108,000
        $this->assertSame(23520.0, $r['pension_deduction']); // 30,000 - 6,480
    }

    public function test_disability_exemption_and_non_resident(): void
    {
        $d = $this->calc(['basic_salary' => 200000, 'has_disability_exemption' => true], '2026-03-31');
        $this->assertSame(185020.0, $d['taxable_pay']); // 200,000 - 6,480 - 5,500 - 3,000
        $this->assertSame(150000.0, $d['disability_exemption']);
        // Tax on 35,020: 2,400 + 2,083.25 + 2,687 x 30% = 5,289.35 ; less 2,400
        $this->assertSame(2889.35, $d['paye']);

        $n = $this->calc(['basic_salary' => 100000, 'is_resident' => false], '2026-03-31');
        $this->assertSame(6000.0, $n['nssf_employee']);
        $this->assertSame(89750.0, $n['taxable_pay']);
        $this->assertSame(26925.0, $n['paye']); // 30% flat
        $this->assertSame(0.0, $n['personal_relief']);
        $this->assertSame(62825.0, $n['net_pay']);
    }
}
