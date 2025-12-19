<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Root level accounts (Level 1)
        $rootAccounts = [
            // Assets
            ['code' => '1000', 'name' => 'ASSETS', 'type' => 'asset', 'subtype' => 'current_asset', 'is_system_account' => true],
            ['code' => '1500', 'name' => 'FIXED ASSETS', 'type' => 'asset', 'subtype' => 'fixed_asset', 'is_system_account' => true],
            
            // Liabilities
            ['code' => '2000', 'name' => 'LIABILITIES', 'type' => 'liability', 'subtype' => 'current_liability', 'is_system_account' => true],
            ['code' => '2500', 'name' => 'LONG-TERM LIABILITIES', 'type' => 'liability', 'subtype' => 'long_term_liability', 'is_system_account' => true],
            
            // Equity
            ['code' => '3000', 'name' => 'EQUITY', 'type' => 'equity', 'subtype' => 'share_capital', 'is_system_account' => true],
            
            // Revenue
            ['code' => '4000', 'name' => 'REVENUE', 'type' => 'revenue', 'subtype' => 'sales_revenue', 'is_system_account' => true],
            
            // Cost of Goods Sold
            ['code' => '5000', 'name' => 'COST OF GOODS SOLD', 'type' => 'expense', 'subtype' => 'cost_of_goods_sold', 'is_system_account' => true],
            
            // Operating Expenses
            ['code' => '6000', 'name' => 'OPERATING EXPENSES', 'type' => 'expense', 'subtype' => 'operating_expense', 'is_system_account' => true],
        ];

        foreach ($rootAccounts as $account) {
            DB::table('accounts')->insert(array_merge($account, [
                'opening_balance' => 0,
                'current_balance' => 0,
                'vat_applicable' => false,
                'vat_rate' => 0.0000,
                'is_contra' => false,
                'is_cash_account' => false,
                'is_system_account' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        }

        // Get root account IDs for hierarchy
        $assetsId = DB::table('accounts')->where('code', '1000')->first()?->id;
        $fixedAssetsId = DB::table('accounts')->where('code', '1500')->first()?->id;
        $liabilitiesId = DB::table('accounts')->where('code', '2000')->first()?->id;
        $longTermLiabilitiesId = DB::table('accounts')->where('code', '2500')->first()?->id;
        $equityId = DB::table('accounts')->where('code', '3000')->first()?->id;
        $revenueId = DB::table('accounts')->where('code', '4000')->first()?->id;
        $cogsId = DB::table('accounts')->where('code', '5000')->first()?->id;
        $expensesId = DB::table('accounts')->where('code', '6000')->first()?->id;

        // Current Assets (Level 2)
        $currentAssets = [
            ['code' => '101', 'name' => 'Cash and Cash Equivalents', 'parent_id' => $assetsId, 'is_cash_account' => true],
            ['code' => '102', 'name' => 'Accounts Receivable', 'parent_id' => $assetsId],
            ['code' => '103', 'name' => 'Inventory', 'parent_id' => $assetsId],
            ['code' => '104', 'name' => 'Prepaid Expenses', 'parent_id' => $assetsId],
        ];

        foreach ($currentAssets as $account) {
            DB::table('accounts')->insert(array_merge($account, [
                'type' => 'asset',
                'subtype' => 'current_asset',
                'opening_balance' => 0,
                'current_balance' => 0,
                'vat_applicable' => false,
                'vat_rate' => 0.0000,
                'is_contra' => false,
                'is_system_account' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        }

        // Get cash account ID for sub-accounts
        $cashId = DB::table('accounts')->where('code', '101')->first()?->id;

        // Cash Accounts (Level 3)
        $cashAccounts = [
            ['code' => '001', 'name' => 'Petty Cash', 'parent_id' => $cashId],
            ['code' => '002', 'name' => 'Bank Account - KES', 'parent_id' => $cashId],
            ['code' => '003', 'name' => 'M-Pesa Float', 'parent_id' => $cashId],
        ];

        foreach ($cashAccounts as $account) {
            DB::table('accounts')->insert(array_merge($account, [
                'type' => 'asset',
                'subtype' => 'cash',
                'parent_id' => $cashId,
                'opening_balance' => 0,
                'current_balance' => 0,
                'vat_applicable' => false,
                'vat_rate' => 0.0000,
                'is_contra' => false,
                'is_cash_account' => true,
                'is_system_account' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        }

        // Current Liabilities (Level 2)
        $currentLiabilities = [
            ['code' => '201', 'name' => 'Accounts Payable', 'parent_id' => $liabilitiesId],
            ['code' => '202', 'name' => 'VAT Payable', 'parent_id' => $liabilitiesId, 'vat_applicable' => true],
            ['code' => '203', 'name' => 'PAYE Payable', 'parent_id' => $liabilitiesId],
            ['code' => '204', 'name' => 'NSSF Payable', 'parent_id' => $liabilitiesId],
            ['code' => '205', 'name' => 'NHIF Payable', 'parent_id' => $liabilitiesId],
        ];

        foreach ($currentLiabilities as $account) {
            DB::table('accounts')->insert(array_merge($account, [
                'type' => 'liability',
                'subtype' => 'current_liability',
                'opening_balance' => 0,
                'current_balance' => 0,
                'vat_applicable' => $account['vat_applicable'] ?? false,
                'vat_rate' => $account['vat_applicable'] ?? false ? 0.1600 : 0.0000,
                'is_contra' => false,
                'is_cash_account' => false,
                'is_system_account' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        }

        // Equity Accounts (Level 2)
        $equityAccounts = [
            ['code' => '301', 'name' => 'Share Capital', 'parent_id' => $equityId],
            ['code' => '302', 'name' => 'Retained Earnings', 'parent_id' => $equityId],
            ['code' => '303', 'name' => 'Current Year Earnings', 'parent_id' => $equityId],
        ];

        foreach ($equityAccounts as $account) {
            DB::table('accounts')->insert(array_merge($account, [
                'type' => 'equity',
                'subtype' => 'share_capital',
                'opening_balance' => 0,
                'current_balance' => 0,
                'vat_applicable' => false,
                'vat_rate' => 0.0000,
                'is_contra' => false,
                'is_cash_account' => false,
                'is_system_account' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        }

        // Revenue Accounts (Level 2)
        $revenueAccounts = [
            ['code' => '401', 'name' => 'Sales Revenue - VATable', 'parent_id' => $revenueId, 'vat_applicable' => true],
            ['code' => '402', 'name' => 'Sales Revenue - Exempt', 'parent_id' => $revenueId, 'vat_applicable' => false],
            ['code' => '403', 'name' => 'Service Revenue', 'parent_id' => $revenueId, 'vat_applicable' => true],
            ['code' => '404', 'name' => 'Other Revenue', 'parent_id' => $revenueId, 'vat_applicable' => false],
        ];

        foreach ($revenueAccounts as $account) {
            DB::table('accounts')->insert(array_merge($account, [
                'type' => 'revenue',
                'subtype' => 'sales_revenue',
                'opening_balance' => 0,
                'current_balance' => 0,
                'vat_applicable' => $account['vat_applicable'],
                'vat_rate' => $account['vat_applicable'] ? 0.1600 : 0.0000,
                'is_contra' => false,
                'is_cash_account' => false,
                'is_system_account' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        }

        // Expense Accounts (Level 2)
        $expenseAccounts = [
            ['code' => '601', 'name' => 'Salaries and Wages', 'parent_id' => $expensesId],
            ['code' => '602', 'name' => 'Rent Expense', 'parent_id' => $expensesId],
            ['code' => '603', 'name' => 'Utilities Expense', 'parent_id' => $expensesId],
            ['code' => '604', 'name' => 'Office Supplies', 'parent_id' => $expensesId],
            ['code' => '605', 'name' => 'Marketing Expenses', 'parent_id' => $expensesId],
            ['code' => '606', 'name' => 'Transportation Expenses', 'parent_id' => $expensesId],
            ['code' => '607', 'name' => 'Professional Fees', 'parent_id' => $expensesId],
            ['code' => '608', 'name' => 'Bank Charges', 'parent_id' => $expensesId],
            ['code' => '609', 'name' => 'M-Pesa Transaction Fees', 'parent_id' => $expensesId],
        ];

        foreach ($expenseAccounts as $account) {
            DB::table('accounts')->insert(array_merge($account, [
                'type' => 'expense',
                'subtype' => 'operating_expense',
                'opening_balance' => 0,
                'current_balance' => 0,
                'vat_applicable' => false,
                'vat_rate' => 0.0000,
                'is_contra' => false,
                'is_cash_account' => false,
                'is_system_account' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        }
    }

    public function down(): void
    {
        DB::table('accounts')->truncate();
    }
};
