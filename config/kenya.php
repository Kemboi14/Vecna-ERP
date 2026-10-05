<?php

/*
|--------------------------------------------------------------------------
| Kenya statutory parameters
|--------------------------------------------------------------------------
|
| Every rate here has an "effective_from" date so that payroll and tax for any
| historical month is computed with the rules that applied at the time.
| Add a new entry (do not edit an old one) when the law changes.
|
| IMPORTANT: statutory rates change through Finance Acts and gazette notices.
| Review this file at least every July (new Finance Act) and February (NSSF
| phase-in) and confirm with KRA / NSSF / SHA publications before payroll runs.
|
*/

return [

    'currency' => 'KES',

    /*
    | PAYE (Income Tax Act, as amended by the Finance Act 2023).
    | Monthly bands; 'width' is the size of the band, null = no upper limit.
    */
    'paye' => [
        [
            'effective_from' => '2023-07-01',
            'personal_relief' => 2400.00,
            'bands' => [
                ['width' => 24000, 'rate' => 0.10],
                ['width' => 8333, 'rate' => 0.25],
                ['width' => 467667, 'rate' => 0.30],
                ['width' => 300000, 'rate' => 0.325],
                ['width' => null, 'rate' => 0.35],
            ],
            // Before 27 Dec 2024 SHIF/AHL were NOT deductible (AHL attracted a 15% relief instead).
            'deductible' => ['nssf' => true, 'shif' => false, 'ahl' => false],
            'ahl_relief_rate' => 0.15,
            'pension_deduction_cap' => 20000.00,
            'insurance_relief_rate' => 0.15,
            'insurance_relief_cap' => 5000.00,
            'ahl_relief_cap' => 9000.00,
            'disability_exemption' => 150000.00,
            'non_resident_rate' => 0.30,
        ],
        [
            // Tax Laws (Amendment) Act 2024: SHIF and AHL contributions are allowable deductions.
            'effective_from' => '2024-12-27',
            'personal_relief' => 2400.00,
            'bands' => [
                ['width' => 24000, 'rate' => 0.10],
                ['width' => 8333, 'rate' => 0.25],
                ['width' => 467667, 'rate' => 0.30],
                ['width' => 300000, 'rate' => 0.325],
                ['width' => null, 'rate' => 0.35],
            ],
            'deductible' => ['nssf' => true, 'shif' => true, 'ahl' => true],
            'ahl_relief_rate' => 0.0,
            'pension_deduction_cap' => 30000.00,
            'insurance_relief_rate' => 0.15,
            'insurance_relief_cap' => 5000.00,
            'ahl_relief_cap' => 9000.00,
            'disability_exemption' => 150000.00,
            'non_resident_rate' => 0.30,
        ],
    ],

    /*
    | Health contribution. NHIF (banded) until 30 Sep 2024, then SHIF under the
    | Social Health Insurance Act 2023: 2.75% of gross pay, minimum KES 300.
    */
    'health' => [
        [
            'effective_from' => '2015-04-01',
            'scheme' => 'NHIF',
            'type' => 'banded',
            'bands' => [
                [5999, 150], [7999, 300], [11999, 400], [14999, 500], [19999, 600],
                [24999, 750], [29999, 850], [34999, 900], [39999, 950], [44999, 1000],
                [49999, 1100], [59999, 1200], [69999, 1300], [79999, 1400], [89999, 1500],
                [99999, 1600], [null, 1700],
            ],
        ],
        [
            'effective_from' => '2024-10-01',
            'scheme' => 'SHIF',
            'type' => 'percentage',
            'rate' => 0.0275,
            'minimum' => 300.00,
            'maximum' => null,
        ],
    ],

    /*
    | Affordable Housing Levy (Affordable Housing Act 2024): 1.5% employee + 1.5% employer of gross pay.
    */
    'housing_levy' => [
        ['effective_from' => '2024-03-19', 'employee_rate' => 0.015, 'employer_rate' => 0.015],
    ],

    /*
    | NSSF Act 2013 phased contributions (6% employee + 6% employer).
    | Tier I = 6% of pay up to the Lower Earnings Limit; Tier II = 6% of pay
    | between the LEL and the Upper Earnings Limit.
    | Verify each February against the official NSSF notice.
    */
    'nssf' => [
        ['effective_from' => '2023-02-01', 'rate' => 0.06, 'lower_limit' => 6000, 'upper_limit' => 18000],
        ['effective_from' => '2024-02-01', 'rate' => 0.06, 'lower_limit' => 7000, 'upper_limit' => 36000],
        ['effective_from' => '2025-02-01', 'rate' => 0.06, 'lower_limit' => 8000, 'upper_limit' => 72000],
        ['effective_from' => '2026-02-01', 'rate' => 0.06, 'lower_limit' => 9000, 'upper_limit' => 108000],
    ],

    /*
    | National Industrial Training Authority levy: KES 50 per employee per month, employer cost.
    */
    'nita' => [
        ['effective_from' => '2011-01-01', 'per_employee' => 50.00],
    ],

    /*
    | VAT Act 2013.
    */
    'vat' => [
        'standard_rate' => 0.16,
        'categories' => [
            'standard' => ['label' => 'Standard rated (16%)', 'rate' => 0.16],
            'zero_rated' => ['label' => 'Zero rated (0%)', 'rate' => 0.0],
            'exempt' => ['label' => 'Exempt', 'rate' => 0.0],
        ],
        // VAT returns are filed monthly on iTax by the 20th day of the following month.
        'filing_day' => 20,
        'registration_threshold' => 5000000, // Annual taxable turnover requiring VAT registration.
    ],

    /*
    | Employment Act 2007 statutory leave entitlements.
    */
    'leave' => [
        'annual' => ['name' => 'Annual Leave', 'days' => 21, 'basis' => 'working', 'paid' => true],
        'sick' => ['name' => 'Sick Leave (full pay)', 'days' => 7, 'basis' => 'working', 'paid' => true],
        'sick_half' => ['name' => 'Sick Leave (half pay)', 'days' => 7, 'basis' => 'working', 'paid' => true],
        'maternity' => ['name' => 'Maternity Leave', 'days' => 90, 'basis' => 'calendar', 'paid' => true],
        'paternity' => ['name' => 'Paternity Leave', 'days' => 14, 'basis' => 'calendar', 'paid' => true],
        'pre_adoptive' => ['name' => 'Pre-adoptive Leave', 'days' => 30, 'basis' => 'calendar', 'paid' => true],
        'compassionate' => ['name' => 'Compassionate Leave', 'days' => 5, 'basis' => 'working', 'paid' => true],
        'unpaid' => ['name' => 'Unpaid Leave', 'days' => 30, 'basis' => 'working', 'paid' => false],
    ],

    /*
    | Public Holidays Act. Fixed-date holidays falling on a Sunday are observed on Monday.
    | Easter dates are computed. Eid al-Fitr / Eid al-Adha are gazetted each year: add them below.
    */
    'public_holidays' => [
        'fixed' => [
            '01-01' => "New Year's Day",
            '05-01' => 'Labour Day',
            '06-01' => 'Madaraka Day',
            '10-10' => 'Mazingira Day',
            '10-20' => 'Mashujaa Day',
            '12-12' => 'Jamhuri Day',
            '12-25' => 'Christmas Day',
            '12-26' => 'Boxing Day',
        ],
        'gazetted' => [
            '2025-03-31' => 'Idd-ul-Fitr',
            '2026-03-20' => 'Idd-ul-Fitr',
        ],
    ],


    /*
    | Corporate income tax (Income Tax Act, Cap. 470). Resident companies 30%.
    | Instalment tax: 25% of the estimated liability on the 20th day of the 4th, 6th, 9th
    | and 12th months of the year of income; balance due by the end of the 6th month after
    | year end. VERIFY rates every July (Finance Act).
    */
    'corporate_tax' => [
        ['effective_from' => '2020-01-01', 'resident_rate' => 0.30, 'instalment_months' => [4, 6, 9, 12], 'instalment_share' => 0.25, 'instalment_day' => 20, 'balance_due_months_after_year_end' => 6],
    ],

    /*
    | Withholding taxes commonly met by SMEs. VAT withholding: appointed agents withhold
    | 2% of the taxable value of standard-rated supplies (VAT Act s.42A).
    | Income tax withholding on resident payments (selected): professional/management
    | fees, consultancy and contractual fees 5%; rent for commercial premises 10%.
    | VERIFY against the current KRA rate card before use.
    */
    'withholding' => [
        'vat_rate' => 0.02,
        'income_tax' => [
            'professional_fees' => ['label' => 'Professional / management / consultancy fees', 'rate' => 0.05],
            'contractual_fees' => ['label' => 'Contractual fees', 'rate' => 0.03],
            'commercial_rent' => ['label' => 'Rent (commercial premises)', 'rate' => 0.10],
            'training_fees' => ['label' => 'Training fees', 'rate' => 0.05],
        ],
    ],

    /*
    | Capital allowances (wear and tear / investment deductions), Income Tax Act Second
    | Schedule as amended by the Finance Act 2023. Used for the tax computation only; book
    | depreciation follows each asset category's IFRS useful life.
    | VERIFY every class and rate with a tax adviser before filing.
    */
    'capital_allowances' => [
        ['effective_from' => '2023-07-01', 'classes' => [
            'buildings' => ['label' => 'Buildings (industrial, commercial, residential rental)', 'rate' => 0.10, 'method' => 'straight_line'],
            'plant_machinery' => ['label' => 'Machinery used in manufacture', 'rate' => 0.50, 'method' => 'reducing_balance', 'first_year_rate' => 0.50],
            'motor_vehicles' => ['label' => 'Motor vehicles and heavy earth movers', 'rate' => 0.25, 'method' => 'reducing_balance'],
            'computers' => ['label' => 'Computers, peripherals and software', 'rate' => 0.25, 'method' => 'straight_line'],
            'furniture' => ['label' => 'Furniture, fittings and other equipment', 'rate' => 0.10, 'method' => 'straight_line'],
            'telecom' => ['label' => 'Telecommunication equipment', 'rate' => 0.10, 'method' => 'straight_line'],
            'intangibles' => ['label' => 'Purchased software and other intangibles', 'rate' => 0.25, 'method' => 'straight_line'],
            'none' => ['label' => 'Not eligible (e.g. land)', 'rate' => 0.0, 'method' => 'none'],
        ]],
    ],

];
