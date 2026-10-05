<?php

namespace Modules\Finance\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Standard chart of accounts for a Kenyan small/medium business (IFRS for SMEs layout).
 * Codes: 1xxx assets, 2xxx liabilities, 3xxx equity, 4xxx revenue, 5xxx cost of sales, 6xxx expenses, 7xxx income tax.
 */
final class ChartOfAccounts
{
    /**
     * [code, name, type, subtype, normal, system_key|null, postable, cash, parent code|null]
     */
    public const ACCOUNTS = [
        ['1000', 'Assets', 'asset', 'header', 'debit', null, false, false, null],
        ['1100', 'Cash and Cash Equivalents', 'asset', 'header', 'debit', null, false, false, '1000'],
        ['1110', 'Cash on Hand', 'asset', 'cash', 'debit', 'cash_on_hand', true, true, '1100'],
        ['1120', 'Petty Cash', 'asset', 'cash', 'debit', 'petty_cash', true, true, '1100'],
        ['1130', 'M-Pesa', 'asset', 'cash', 'debit', 'mpesa', true, true, '1100'],
        ['1140', 'Bank - Main Account', 'asset', 'cash', 'debit', 'bank', true, true, '1100'],
        ['1150', 'Card Settlements Clearing', 'asset', 'cash', 'debit', 'card_clearing', true, true, '1100'],
        ['1200', 'Accounts Receivable', 'asset', 'current_asset', 'debit', 'accounts_receivable', true, false, '1000'],
        ['1205', 'Allowance for Expected Credit Losses', 'asset', 'current_asset', 'credit', 'allowance_doubtful_debts', true, false, '1000'],
        ['1210', 'Staff Advances and Loans', 'asset', 'current_asset', 'debit', 'staff_advances', true, false, '1000'],
        ['1300', 'Inventory', 'asset', 'inventory', 'debit', 'inventory', true, false, '1000'],
        ['1400', 'VAT Input (Recoverable)', 'asset', 'current_asset', 'debit', 'vat_input', true, false, '1000'],
        ['1410', 'Withholding Tax Receivable', 'asset', 'current_asset', 'debit', 'wht_receivable', true, false, '1000'],
        ['1420', 'Withholding VAT Receivable', 'asset', 'current_asset', 'debit', 'wht_vat_receivable', true, false, '1000'],
        ['1430', 'Corporate Tax Paid in Advance', 'asset', 'current_asset', 'debit', 'tax_recoverable', true, false, '1000'],
        ['1450', 'Prepayments and Deposits', 'asset', 'current_asset', 'debit', 'prepayments', true, false, '1000'],
        ['1460', 'Accrued Income', 'asset', 'current_asset', 'debit', 'accrued_income', true, false, '1000'],
        ['1500', 'Property, Plant and Equipment', 'asset', 'header', 'debit', null, false, false, '1000'],
        ['1510', 'Furniture and Fittings', 'asset', 'fixed_asset', 'debit', null, true, false, '1500'],
        ['1520', 'Motor Vehicles', 'asset', 'fixed_asset', 'debit', null, true, false, '1500'],
        ['1530', 'Computers and Equipment', 'asset', 'fixed_asset', 'debit', null, true, false, '1500'],
        ['1540', 'Land and Buildings', 'asset', 'fixed_asset', 'debit', null, true, false, '1500'],
        ['1550', 'Plant and Machinery', 'asset', 'fixed_asset', 'debit', null, true, false, '1500'],
        ['1560', 'Computer Software (Intangible)', 'asset', 'fixed_asset', 'debit', null, true, false, '1500'],
        ['1590', 'Accumulated Depreciation', 'asset', 'fixed_asset', 'credit', 'accumulated_depreciation', true, false, '1500'],

        ['2000', 'Liabilities', 'liability', 'header', 'credit', null, false, false, null],
        ['2100', 'Accounts Payable', 'liability', 'current_liability', 'credit', 'accounts_payable', true, false, '2000'],
        ['2110', 'Goods Received Not Invoiced', 'liability', 'current_liability', 'credit', 'grni', true, false, '2000'],
        ['2120', 'Accrued Expenses', 'liability', 'current_liability', 'credit', 'accrued_expenses', true, false, '2000'],
        ['2130', 'Customer Deposits and Unapplied Receipts', 'liability', 'current_liability', 'credit', 'customer_deposits', true, false, '2000'],
        ['2140', 'Deferred Income', 'liability', 'current_liability', 'credit', 'deferred_income', true, false, '2000'],
        ['2200', 'VAT Output (Payable)', 'liability', 'tax_liability', 'credit', 'vat_output', true, false, '2000'],
        ['2210', 'PAYE Payable', 'liability', 'tax_liability', 'credit', 'paye_payable', true, false, '2000'],
        ['2220', 'NSSF Payable', 'liability', 'statutory_liability', 'credit', 'nssf_payable', true, false, '2000'],
        ['2230', 'SHIF Payable', 'liability', 'statutory_liability', 'credit', 'shif_payable', true, false, '2000'],
        ['2240', 'Housing Levy Payable', 'liability', 'statutory_liability', 'credit', 'ahl_payable', true, false, '2000'],
        ['2250', 'HELB Deductions Payable', 'liability', 'statutory_liability', 'credit', 'helb_payable', true, false, '2000'],
        ['2260', 'NITA Levy Payable', 'liability', 'statutory_liability', 'credit', 'nita_payable', true, false, '2000'],
        ['2270', 'Other Payroll Deductions Payable', 'liability', 'current_liability', 'credit', 'other_deductions_payable', true, false, '2000'],
        ['2280', 'Net Salaries Payable', 'liability', 'current_liability', 'credit', 'net_salaries_payable', true, false, '2000'],
        ['2300', 'Withholding Tax Payable', 'liability', 'tax_liability', 'credit', 'wht_payable', true, false, '2000'],
        ['2310', 'Withholding VAT Payable', 'liability', 'tax_liability', 'credit', 'wht_vat_payable', true, false, '2000'],
        ['2320', 'Corporate Income Tax Payable', 'liability', 'tax_liability', 'credit', 'income_tax_payable', true, false, '2000'],
        ['2400', 'Short-term Borrowings and Overdraft', 'liability', 'current_liability', 'credit', 'short_term_loans', true, false, '2000'],
        ['2500', 'Long-term Loans', 'liability', 'long_term_liability', 'credit', 'long_term_loans', true, false, '2000'],

        ['3000', 'Equity', 'equity', 'header', 'credit', null, false, false, null],
        ['3100', "Owner's Capital", 'equity', 'equity', 'credit', 'owner_capital', true, false, '3000'],
        ['3200', 'Retained Earnings', 'equity', 'equity', 'credit', 'retained_earnings', true, false, '3000'],
        ['3300', 'Opening Balance Equity', 'equity', 'equity', 'credit', 'opening_balance_equity', true, false, '3000'],
        ['3400', "Owner's Drawings", 'equity', 'equity', 'debit', 'drawings', true, false, '3000'],
        ['3450', 'Dividends Declared', 'equity', 'equity', 'debit', 'dividends', true, false, '3000'],
        ['3500', 'Revaluation Reserve', 'equity', 'equity', 'credit', 'revaluation_reserve', true, false, '3000'],

        ['4000', 'Revenue', 'revenue', 'header', 'credit', null, false, false, null],
        ['4100', 'Sales Revenue', 'revenue', 'operating_revenue', 'credit', 'sales_revenue', true, false, '4000'],
        ['4110', 'Sales Returns and Discounts', 'revenue', 'operating_revenue', 'debit', 'sales_returns', true, false, '4000'],
        ['4200', 'Service Revenue', 'revenue', 'operating_revenue', 'credit', 'service_revenue', true, false, '4000'],
        ['4900', 'Other Income', 'revenue', 'other_revenue', 'credit', 'other_income', true, false, '4000'],
        ['4910', 'Interest Income', 'revenue', 'other_revenue', 'credit', 'interest_income', true, false, '4000'],
        ['4920', 'Gain on Disposal of Assets', 'revenue', 'other_revenue', 'credit', 'asset_disposal_gain', true, false, '4000'],
        ['4930', 'Foreign Exchange Gains', 'revenue', 'other_revenue', 'credit', 'fx_gain', true, false, '4000'],
        ['4940', 'Bad Debts Recovered', 'revenue', 'other_revenue', 'credit', 'bad_debts_recovered', true, false, '4000'],

        ['5000', 'Cost of Sales', 'expense', 'header', 'debit', null, false, false, null],
        ['5100', 'Cost of Goods Sold', 'expense', 'cost_of_sales', 'debit', 'cogs', true, false, '5000'],
        ['5200', 'Inventory Adjustments and Shrinkage', 'expense', 'cost_of_sales', 'debit', 'inventory_adjustments', true, false, '5000'],
        ['5300', 'Purchase Price Variance', 'expense', 'cost_of_sales', 'debit', 'purchase_price_variance', true, false, '5000'],

        ['6000', 'Operating Expenses', 'expense', 'header', 'debit', null, false, false, null],
        ['6100', 'Salaries and Wages', 'expense', 'operating_expense', 'debit', 'salaries_expense', true, false, '6000'],
        ['6110', 'Employer NSSF Contributions', 'expense', 'operating_expense', 'debit', 'employer_nssf_expense', true, false, '6000'],
        ['6120', 'Employer Housing Levy', 'expense', 'operating_expense', 'debit', 'employer_ahl_expense', true, false, '6000'],
        ['6130', 'NITA Levy', 'expense', 'operating_expense', 'debit', 'nita_expense', true, false, '6000'],
        ['6200', 'Rent and Rates', 'expense', 'operating_expense', 'debit', 'rent_expense', true, false, '6000'],
        ['6210', 'Electricity and Water', 'expense', 'operating_expense', 'debit', 'utilities_expense', true, false, '6000'],
        ['6220', 'Internet and Telephone', 'expense', 'operating_expense', 'debit', 'communication_expense', true, false, '6000'],
        ['6230', 'Fuel and Transport', 'expense', 'operating_expense', 'debit', 'transport_expense', true, false, '6000'],
        ['6240', 'Repairs and Maintenance', 'expense', 'operating_expense', 'debit', 'repairs_expense', true, false, '6000'],
        ['6250', 'Office Supplies and Stationery', 'expense', 'operating_expense', 'debit', 'office_expense', true, false, '6000'],
        ['6260', 'Marketing and Advertising', 'expense', 'operating_expense', 'debit', 'marketing_expense', true, false, '6000'],
        ['6270', 'Professional and Consultancy Fees', 'expense', 'operating_expense', 'debit', 'professional_fees', true, false, '6000'],
        ['6280', 'Licences and Permits', 'expense', 'operating_expense', 'debit', 'licences_expense', true, false, '6000'],
        ['6290', 'Insurance', 'expense', 'operating_expense', 'debit', 'insurance_expense', true, false, '6000'],
        ['6300', 'Bank Charges', 'expense', 'operating_expense', 'debit', 'bank_charges', true, false, '6000'],
        ['6310', 'M-Pesa Transaction Charges', 'expense', 'operating_expense', 'debit', 'mpesa_charges', true, false, '6000'],
        ['6320', 'Depreciation', 'expense', 'operating_expense', 'debit', 'depreciation_expense', true, false, '6000'],
        ['6325', 'Amortisation of Intangibles', 'expense', 'operating_expense', 'debit', 'amortisation_expense', true, false, '6000'],
        ['6330', 'Impairment and Bad Debts (Expected Credit Losses)', 'expense', 'operating_expense', 'debit', 'bad_debts_expense', true, false, '6000'],
        ['6390', 'General Expenses', 'expense', 'operating_expense', 'debit', 'general_expense', true, false, '6000'],
        ['6900', 'Rounding Differences', 'expense', 'other_expense', 'debit', 'rounding', true, false, '6000'],
        ['6910', 'Interest and Finance Costs', 'expense', 'finance_cost', 'debit', 'interest_expense', true, false, '6000'],
        ['6920', 'Loss on Disposal of Assets', 'expense', 'other_expense', 'debit', 'asset_disposal_loss', true, false, '6000'],
        ['6930', 'Foreign Exchange Losses', 'expense', 'other_expense', 'debit', 'fx_loss', true, false, '6000'],
        ['7000', 'Income Tax', 'expense', 'header', 'debit', null, false, false, null],
        ['7100', 'Income Tax Expense', 'expense', 'income_tax', 'debit', 'income_tax_expense', true, false, '7000'],
    ];

    /** [name, expense account system key, default tax category] */
    public const EXPENSE_CATEGORIES = [
        ['Rent and Rates', 'rent_expense', 'standard'],
        ['Electricity and Water', 'utilities_expense', 'standard'],
        ['Internet and Telephone', 'communication_expense', 'standard'],
        ['Fuel and Transport', 'transport_expense', 'standard'],
        ['Repairs and Maintenance', 'repairs_expense', 'standard'],
        ['Office Supplies and Stationery', 'office_expense', 'standard'],
        ['Marketing and Advertising', 'marketing_expense', 'standard'],
        ['Professional Fees', 'professional_fees', 'standard'],
        ['Licences and Permits', 'licences_expense', 'exempt'],
        ['Insurance', 'insurance_expense', 'exempt'],
        ['Bank Charges', 'bank_charges', 'exempt'],
        ['M-Pesa Charges', 'mpesa_charges', 'exempt'],
        ['General Expenses', 'general_expense', 'exempt'],
    ];

    /**
     * Insert any missing accounts and expense categories. Never modifies existing rows,
     * so accountants' renames and additions are preserved.
     */
    public static function install(): void
    {
        if (! Schema::hasTable('accounts')) {
            return;
        }

        $now = now();

        foreach (self::ACCOUNTS as [$code, $name, $type, $subtype, $normal, $key, $postable, $cash, $parentCode]) {
            if (DB::table('accounts')->where('code', $code)->exists() || ($key && DB::table('accounts')->where('system_key', $key)->exists())) {
                continue;
            }

            DB::table('accounts')->insert([
                'code' => $code,
                'name' => $name,
                'type' => $type,
                'subtype' => $subtype,
                'normal_balance' => $normal,
                'parent_id' => $parentCode ? DB::table('accounts')->where('code', $parentCode)->value('id') : null,
                'system_key' => $key,
                'is_postable' => $postable,
                'is_cash_account' => $cash,
                'is_system' => $key !== null || ! $postable,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (! Schema::hasTable('expense_categories')) {
            return;
        }

        foreach (self::EXPENSE_CATEGORIES as [$name, $accountKey, $tax]) {
            $slug = Str::slug($name);

            if (DB::table('expense_categories')->where('slug', $slug)->exists()) {
                continue;
            }

            DB::table('expense_categories')->insert([
                'name' => $name,
                'slug' => $slug,
                'account_id' => DB::table('accounts')->where('system_key', $accountKey)->value('id'),
                'default_tax_category' => $tax,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
