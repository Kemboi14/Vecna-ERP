<?php

namespace Modules\HR\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Modules\Core\Support\Money;

/**
 * Kenyan statutory payroll calculator (PAYE, NSSF, SHIF/NHIF, Affordable Housing Levy, NITA).
 *
 * Pure: no database access. Every rate is read from config/kenya.php using the entry
 * whose "effective_from" is the latest date on or before the pay-period date, so a
 * historical month is always recomputed with the law that applied at the time.
 * Pass the LAST day of the pay period (e.g. 2024-12-31 for December 2024 payroll):
 * that is how KRA applied the 27 Dec 2024 SHIF/AHL deductibility change.
 *
 * Rounding: every statutory line (each NSSF tier, SHIF, AHL, PAYE, reliefs) is rounded
 * half-up to the cent (Money::round) as soon as it is computed, and later figures are
 * derived from the rounded values. Net pay therefore always equals gross pay minus the
 * printed deductions exactly, and the payroll journal balances to the cent.
 *
 * Inputs (all monthly KES amounts, all optional except basic_salary):
 *   basic_salary            float
 *   allowances              list<array{name: string, amount: float, taxable?: bool}>
 *   taxable_allowances      float  (alternative to the list)
 *   non_taxable_allowances  float  (alternative to the list)
 *   deductions              list<array{name: string, amount: float, account?: string}> post-tax deductions
 *   helb                    float  HELB loan repayment
 *   pension_contribution    float  employee contribution to a registered pension/provident scheme
 *   insurance_premium       float  qualifying life/health/education premiums paid (insurance relief input)
 *   is_resident             bool   default true; non-residents pay a flat rate with no reliefs
 *   has_disability_exemption bool  default false; first KES 150,000 per month is exempt
 *   include_nita            bool   default true
 *
 * Assumptions (documented, review with a tax adviser):
 *   - NSSF, SHIF and AHL are computed on basic pay + taxable allowances ("statutory earnings");
 *     non-taxable allowances (reimbursements, per diems within limits) are excluded.
 *   - The pension deduction cap (KES 20,000 / 30,000 per month) is shared with NSSF:
 *     allowable pension = min(contribution, cap - NSSF employee).
 *   - Insurance relief = 15% of qualifying premiums (plus 15% of NHIF/SHIF while health
 *     contributions were not deductible), capped at KES 5,000 per month.
 *   - AHL relief (pre-27 Dec 2024) = 15% of the employee levy, capped at KES 9,000 per month.
 *   - Non-resident employees: 30% of taxable pay, no reliefs, no disability exemption.
 *   - Reliefs are reported at the entitled amount; PAYE is floored at zero.
 */
class KenyaPayrollCalculator
{
    /** Fallbacks used only when config/kenya.php does not define the key for the entry. */
    protected const DEFAULT_INSURANCE_RELIEF_RATE = 0.15;
    protected const DEFAULT_INSURANCE_RELIEF_CAP = 5000.00;
    protected const DEFAULT_AHL_RELIEF_CAP = 9000.00;
    protected const DEFAULT_DISABILITY_EXEMPTION = 150000.00;
    protected const DEFAULT_NON_RESIDENT_RATE = 0.30;

    /**
     * @param array<string, mixed> $inputs
     * @return array<string, mixed>
     */
    public function calculate(array $inputs, CarbonInterface $periodDate): array
    {
        $date = $periodDate->toDateString();

        // ---- Earnings -------------------------------------------------------------------
        $basic = Money::round($inputs['basic_salary'] ?? 0);
        $earningLines = [['code' => 'basic', 'name' => 'Basic salary', 'amount' => $basic, 'taxable' => true]];
        $taxableAllowances = Money::round($inputs['taxable_allowances'] ?? 0);
        $nonTaxableAllowances = Money::round($inputs['non_taxable_allowances'] ?? 0);

        if ($taxableAllowances > 0) {
            $earningLines[] = ['code' => 'allowance', 'name' => 'Taxable allowances', 'amount' => $taxableAllowances, 'taxable' => true];
        }

        if ($nonTaxableAllowances > 0) {
            $earningLines[] = ['code' => 'allowance', 'name' => 'Non-taxable allowances', 'amount' => $nonTaxableAllowances, 'taxable' => false];
        }

        foreach ($inputs['allowances'] ?? [] as $allowance) {
            $amount = Money::round($allowance['amount'] ?? 0);

            if ($amount == 0.0) {
                continue;
            }

            $taxable = (bool) ($allowance['taxable'] ?? true);
            $taxable ? $taxableAllowances += $amount : $nonTaxableAllowances += $amount;
            $earningLines[] = ['code' => 'allowance', 'name' => (string) ($allowance['name'] ?? 'Allowance'), 'amount' => $amount, 'taxable' => $taxable];
        }

        $taxableAllowances = Money::round($taxableAllowances);
        $nonTaxableAllowances = Money::round($nonTaxableAllowances);
        $statutoryEarnings = Money::round($basic + $taxableAllowances);
        $gross = Money::round($statutoryEarnings + $nonTaxableAllowances);

        // ---- NSSF -----------------------------------------------------------------------
        $nssfRule = self::rule('nssf', $periodDate);
        $nssfTier1 = $nssfTier2 = 0.0;

        if ($nssfRule && $statutoryEarnings > 0) {
            $rate = (float) $nssfRule['rate'];
            $lel = (float) $nssfRule['lower_limit'];
            $uel = (float) $nssfRule['upper_limit'];
            $nssfTier1 = Money::round(min($statutoryEarnings, $lel) * $rate);
            $nssfTier2 = Money::round(max(0, min($statutoryEarnings, $uel) - $lel) * $rate);
        }

        $nssfEmployee = Money::round($nssfTier1 + $nssfTier2);
        // Employer matches the employee contribution tier by tier.
        $nssfEmployerTier1 = $nssfTier1;
        $nssfEmployerTier2 = $nssfTier2;
        $nssfEmployer = $nssfEmployee;

        // ---- Health (NHIF bands / SHIF percentage) ---------------------------------------
        $healthRule = self::rule('health', $periodDate);
        $health = 0.0;
        $healthScheme = $healthRule['scheme'] ?? 'SHIF';

        if ($healthRule && $statutoryEarnings > 0) {
            if (($healthRule['type'] ?? 'percentage') === 'banded') {
                foreach ($healthRule['bands'] as [$upper, $amount]) {
                    if ($upper === null || $statutoryEarnings <= $upper) {
                        $health = Money::round($amount);
                        break;
                    }
                }
            } else {
                $health = Money::round($statutoryEarnings * (float) $healthRule['rate']);
                $health = max($health, Money::round($healthRule['minimum'] ?? 0));

                if (! empty($healthRule['maximum'])) {
                    $health = min($health, Money::round($healthRule['maximum']));
                }
            }
        }

        // ---- Affordable Housing Levy ------------------------------------------------------
        $ahlRule = self::rule('housing_levy', $periodDate);
        $ahlEmployee = $ahlRule ? Money::round($statutoryEarnings * (float) $ahlRule['employee_rate']) : 0.0;
        $ahlEmployer = $ahlRule ? Money::round($statutoryEarnings * (float) $ahlRule['employer_rate']) : 0.0;

        // ---- PAYE -------------------------------------------------------------------------
        $payeRule = self::rule('paye', $periodDate);

        if (! $payeRule) {
            throw new \DomainException("No PAYE rates are configured for {$date}. Add an entry to config/kenya.php.");
        }

        $deductible = $payeRule['deductible'] ?? ['nssf' => true, 'shif' => false, 'ahl' => false];
        $pensionContribution = Money::round($inputs['pension_contribution'] ?? 0);
        $nssfDeduction = ($deductible['nssf'] ?? true) ? $nssfEmployee : 0.0;
        $pensionCap = (float) ($payeRule['pension_deduction_cap'] ?? 0);
        $pensionDeduction = Money::round(min($pensionContribution, max(0, $pensionCap - $nssfDeduction)));
        $shifDeduction = ($deductible['shif'] ?? false) ? $health : 0.0;
        $ahlDeduction = ($deductible['ahl'] ?? false) ? $ahlEmployee : 0.0;

        $allowableDeductions = Money::round($nssfDeduction + $pensionDeduction + $shifDeduction + $ahlDeduction);
        $taxablePay = Money::round(max(0, $statutoryEarnings - $allowableDeductions));

        $isResident = (bool) ($inputs['is_resident'] ?? true);
        $hasDisability = $isResident && (bool) ($inputs['has_disability_exemption'] ?? false);
        $disabilityExemption = $hasDisability
            ? Money::round(min($taxablePay, (float) ($payeRule['disability_exemption'] ?? self::DEFAULT_DISABILITY_EXEMPTION)))
            : 0.0;

        $personalRelief = $insuranceRelief = $ahlRelief = 0.0;

        if ($isResident) {
            $chargeable = Money::round($taxablePay - $disabilityExemption);
            $payeBeforeRelief = self::bandTax($chargeable, $payeRule['bands']);

            $personalRelief = Money::round($payeRule['personal_relief'] ?? 0);

            $insuranceRate = (float) ($payeRule['insurance_relief_rate'] ?? self::DEFAULT_INSURANCE_RELIEF_RATE);
            $insuranceBase = Money::round($inputs['insurance_premium'] ?? 0);

            if (! ($deductible['shif'] ?? false)) {
                // NHIF/SHIF contributions qualified for insurance relief until they became deductible.
                $insuranceBase += $health;
            }

            $insuranceRelief = Money::round(min(
                $insuranceBase * $insuranceRate,
                (float) ($payeRule['insurance_relief_cap'] ?? self::DEFAULT_INSURANCE_RELIEF_CAP),
            ));

            $ahlRelief = Money::round(min(
                $ahlEmployee * (float) ($payeRule['ahl_relief_rate'] ?? 0),
                (float) ($payeRule['ahl_relief_cap'] ?? self::DEFAULT_AHL_RELIEF_CAP),
            ));

            $paye = Money::round(max(0, $payeBeforeRelief - $personalRelief - $insuranceRelief - $ahlRelief));
        } else {
            $payeBeforeRelief = Money::round($taxablePay * (float) ($payeRule['non_resident_rate'] ?? self::DEFAULT_NON_RESIDENT_RATE));
            $paye = $payeBeforeRelief;
        }

        // ---- Other deductions ---------------------------------------------------------------
        $helb = Money::round($inputs['helb'] ?? 0);
        $otherDeductions = 0.0;
        $deductionLines = [
            ['code' => 'paye', 'name' => 'PAYE', 'amount' => $paye, 'account' => 'paye_payable'],
            ['code' => 'nssf', 'name' => 'NSSF', 'amount' => $nssfEmployee, 'account' => 'nssf_payable'],
            ['code' => 'shif', 'name' => $healthScheme, 'amount' => $health, 'account' => 'shif_payable'],
            ['code' => 'ahl', 'name' => 'Housing Levy', 'amount' => $ahlEmployee, 'account' => 'ahl_payable'],
        ];

        if ($pensionContribution > 0) {
            $deductionLines[] = ['code' => 'pension', 'name' => 'Pension contribution', 'amount' => $pensionContribution, 'account' => 'other_deductions_payable'];
        }

        if ($helb > 0) {
            $deductionLines[] = ['code' => 'helb', 'name' => 'HELB loan repayment', 'amount' => $helb, 'account' => 'helb_payable'];
        }

        foreach ($inputs['deductions'] ?? [] as $deduction) {
            $amount = Money::round($deduction['amount'] ?? 0);

            if ($amount == 0.0) {
                continue;
            }

            $otherDeductions += $amount;
            $deductionLines[] = [
                'code' => 'other',
                'name' => (string) ($deduction['name'] ?? 'Deduction'),
                'amount' => $amount,
                'account' => (string) ($deduction['account'] ?? 'other_deductions_payable'),
            ];
        }

        $otherDeductions = Money::round($otherDeductions);
        $totalDeductions = Money::round($nssfEmployee + $health + $ahlEmployee + $paye + $helb + $pensionContribution + $otherDeductions);
        $netPay = Money::round($gross - $totalDeductions);

        // ---- Employer costs ----------------------------------------------------------------
        $nitaRule = self::rule('nita', $periodDate);
        $nita = ($inputs['include_nita'] ?? true) && $nitaRule ? Money::round($nitaRule['per_employee']) : 0.0;
        $employerCost = Money::round($gross + $nssfEmployer + $ahlEmployer + $nita);

        $warnings = [];

        if ($netPay < 0) {
            $warnings[] = 'Deductions exceed gross pay; net pay is negative.';
        } elseif ($gross > 0 && $totalDeductions > Money::round($gross * 2 / 3)) {
            $warnings[] = 'Total deductions exceed two-thirds of wages (Employment Act s.19(3)).';
        }

        return [
            'period_date' => $date,
            'basic_salary' => $basic,
            'taxable_allowances' => $taxableAllowances,
            'non_taxable_allowances' => $nonTaxableAllowances,
            'statutory_earnings' => $statutoryEarnings,
            'gross_pay' => $gross,
            'nssf_tier1_employee' => $nssfTier1,
            'nssf_tier2_employee' => $nssfTier2,
            'nssf_employee' => $nssfEmployee,
            'nssf_tier1_employer' => $nssfEmployerTier1,
            'nssf_tier2_employer' => $nssfEmployerTier2,
            'nssf_employer' => $nssfEmployer,
            'health_scheme' => $healthScheme,
            'shif' => $health,
            'ahl_employee' => $ahlEmployee,
            'ahl_employer' => $ahlEmployer,
            'pension_contribution' => $pensionContribution,
            'pension_deduction' => $pensionDeduction,
            'allowable_deductions' => $allowableDeductions,
            'taxable_pay' => $taxablePay,
            'disability_exemption' => $disabilityExemption,
            'paye_before_relief' => $payeBeforeRelief,
            'personal_relief' => $personalRelief,
            'insurance_relief' => $insuranceRelief,
            'ahl_relief' => $ahlRelief,
            'paye' => $paye,
            'helb' => $helb,
            'other_deductions' => $otherDeductions,
            'total_deductions' => $totalDeductions,
            'net_pay' => $netPay,
            'nita' => $nita,
            'employer_cost' => $employerCost,
            'is_resident' => $isResident,
            'warnings' => $warnings,
            'lines' => [
                'earnings' => $earningLines,
                'deductions' => array_values(array_filter($deductionLines, fn ($l) => $l['amount'] != 0.0)),
                'employer' => [
                    ['code' => 'nssf', 'name' => 'NSSF (employer)', 'amount' => $nssfEmployer],
                    ['code' => 'ahl', 'name' => 'Housing Levy (employer)', 'amount' => $ahlEmployer],
                    ['code' => 'nita', 'name' => 'NITA levy', 'amount' => $nita],
                ],
            ],
            'rules' => [
                'paye' => $payeRule['effective_from'],
                'nssf' => $nssfRule['effective_from'] ?? null,
                'health' => $healthRule['effective_from'] ?? null,
                'housing_levy' => $ahlRule['effective_from'] ?? null,
                'nita' => $nitaRule['effective_from'] ?? null,
            ],
        ];
    }

    /**
     * The config/kenya.php entry (paye, nssf, health, housing_levy, nita) in force on a date.
     *
     * @return array<string, mixed>|null
     */
    public static function rule(string $key, CarbonInterface|string $date): ?array
    {
        $date = Carbon::parse($date)->toDateString();
        $match = null;

        foreach ((array) config("kenya.{$key}", []) as $entry) {
            if (($entry['effective_from'] ?? '0000-00-00') <= $date
                && ($match === null || $entry['effective_from'] >= $match['effective_from'])) {
                $match = $entry;
            }
        }

        return $match;
    }

    /**
     * Graduated tax on an amount using monthly bands [['width' => 24000|null, 'rate' => 0.10], ...].
     *
     * @param list<array{width: int|float|null, rate: float}> $bands
     */
    public static function bandTax(float $amount, array $bands): float
    {
        $remaining = max(0.0, $amount);
        $tax = 0.0;

        foreach ($bands as $band) {
            if ($remaining <= 0) {
                break;
            }

            $portion = $band['width'] === null ? $remaining : min($remaining, (float) $band['width']);
            $tax += $portion * (float) $band['rate'];
            $remaining -= $portion;
        }

        return Money::round($tax);
    }
}
