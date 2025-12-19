<?php

namespace Modules\Finance\Services;

use Modules\Finance\Models\Transaction;
use Modules\Finance\Models\Account;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\JournalEntryLine;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\Expense;
use Modules\POS\Models\Sale;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class FinancialReportingService
{
    private VatCalculationService $vatService;

    public function __construct(VatCalculationService $vatService)
    {
        $this->vatService = $vatService;
    }

    /**
     * Get comprehensive financial dashboard data.
     */
    public function getFinancialDashboard(Carbon $startDate, Carbon $endDate, ?int $branchId = null): array
    {
        return [
            'summary_metrics' => $this->getSummaryMetrics($startDate, $endDate, $branchId),
            'revenue_breakdown' => $this->getRevenueBreakdown($startDate, $endDate, $branchId),
            'expense_breakdown' => $this->getExpenseBreakdown($startDate, $endDate, $branchId),
            'cash_flow' => $this->getCashFlowSummary($startDate, $endDate, $branchId),
            'vat_summary' => $this->getVatSummary($startDate, $endDate),
            'profit_loss' => $this->getProfitLossStatement($startDate, $endDate, $branchId),
            'balance_sheet' => $this->getBalanceSheet($endDate, $branchId),
            'key_ratios' => $this->getFinancialRatios($startDate, $endDate, $branchId),
        ];
    }

    /**
     * Get summary metrics for a specific date range and optional branch.
     */
    public function getSummary(Carbon $startDate, Carbon $endDate, ?int $branchId = null): array
    {
        return $this->getSummaryMetrics($startDate, $endDate, $branchId);
    }

    private function getSummaryMetrics(Carbon $startDate, Carbon $endDate, ?int $branchId = null): array
    {
        $journalQuery = JournalEntry::posted()
            ->byPeriod($startDate->toDateString(), $endDate->toDateString());

        if ($branchId) {
            $journalQuery->whereHas('lines.account', function($query) use ($branchId) {
                $query->where('branch_id', $branchId);
            });
        }

        $totals = $journalQuery->first([
            DB::raw('SUM(total_debit) as total_debits'),
            DB::raw('SUM(total_credit) as total_credits'),
        ]);

        // Get revenue and expenses from journal entries
        $revenueTotal = JournalEntryLine::whereHas('journalEntry', function($query) use ($startDate, $endDate) {
                $query->posted()->byPeriod($startDate->toDateString(), $endDate->toDateString());
            })
            ->whereHas('account', function($query) {
                $query->where('type', 'revenue');
            })
            ->credit()
            ->sum('amount');

        $expenseTotal = JournalEntryLine::whereHas('journalEntry', function($query) use ($startDate, $endDate) {
                $query->posted()->byPeriod($startDate->toDateString(), $endDate->toDateString());
            })
            ->whereHas('account', function($query) {
                $query->where('type', 'expense');
            })
            ->debit()
            ->sum('amount');

        // Get cash balance
        $cashBalance = Account::cashAccounts()
            ->get()
            ->sum('current_balance');

        // Get sales count
        $salesCount = Sale::whereBetween('created_at', [$startDate, $endDate])
            ->when($branchId, function($query, $branchId) {
                return $query->where('branch_id', $branchId);
            })
            ->count();

        return [
            'total_revenue' => $revenueTotal,
            'total_expenses' => $expenseTotal,
            'net_profit' => $revenueTotal - $expenseTotal,
            'cash_balance' => $cashBalance,
            'total_transactions' => $journalQuery->count(),
            'sales_count' => $salesCount,
            'average_transaction_value' => $salesCount > 0 ? $revenueTotal / $salesCount : 0,
        ];
    }

    private function getRevenueBreakdown(Carbon $startDate, Carbon $endDate, ?int $branchId = null): array
    {
        $revenueQuery = JournalEntryLine::whereHas('journalEntry', function($query) use ($startDate, $endDate) {
                $query->posted()->byPeriod($startDate->toDateString(), $endDate->toDateString());
            })
            ->whereHas('account', function($query) {
                $query->where('type', 'revenue');
            })
            ->credit()
            ->with('account');

        if ($branchId) {
            $revenueQuery->whereHas('account', function($query) use ($branchId) {
                $query->where('branch_id', $branchId);
            });
        }

        $revenueByAccount = $revenueQuery
            ->select('account_id', DB::raw('SUM(amount) as total'))
            ->groupBy('account_id')
            ->get()
            ->map(function($item) {
                return [
                    'account_name' => $item->account->name,
                    'amount' => $item->total,
                    'percentage' => 0, // Will be calculated
                ];
            });

        $totalRevenue = $revenueByAccount->sum('amount');
        
        return $revenueByAccount->map(function($item) use ($totalRevenue) {
            $item['percentage'] = $totalRevenue > 0 ? ($item['amount'] / $totalRevenue) * 100 : 0;
            return $item;
        })->toArray();
    }

    private function getExpenseBreakdown(Carbon $startDate, Carbon $endDate, ?int $branchId = null): array
    {
        $expenseQuery = JournalEntryLine::whereHas('journalEntry', function($query) use ($startDate, $endDate) {
                $query->posted()->byPeriod($startDate->toDateString(), $endDate->toDateString());
            })
            ->whereHas('account', function($query) {
                $query->where('type', 'expense');
            })
            ->debit()
            ->with('account');

        if ($branchId) {
            $expenseQuery->whereHas('account', function($query) use ($branchId) {
                $query->where('branch_id', $branchId);
            });
        }

        $expensesByAccount = $expenseQuery
            ->select('account_id', DB::raw('SUM(amount) as total'))
            ->groupBy('account_id')
            ->get()
            ->map(function($item) {
                return [
                    'account_name' => $item->account->name,
                    'amount' => $item->total,
                    'percentage' => 0, // Will be calculated
                ];
            });

        $totalExpenses = $expensesByAccount->sum('amount');
        
        return $expensesByAccount->map(function($item) use ($totalExpenses) {
            $item['percentage'] = $totalExpenses > 0 ? ($item['amount'] / $totalExpenses) * 100 : 0;
            return $item;
        })->toArray();
    }

    private function getCashFlowSummary(Carbon $startDate, Carbon $endDate, ?int $branchId = null): array
    {
        $cashAccounts = Account::cashAccounts()->pluck('id');

        $cashInflows = JournalEntryLine::whereHas('journalEntry', function($query) use ($startDate, $endDate) {
                $query->posted()->byPeriod($startDate->toDateString(), $endDate->toDateString());
            })
            ->whereIn('account_id', $cashAccounts)
            ->debit()
            ->sum('amount');

        $cashOutflows = JournalEntryLine::whereHas('journalEntry', function($query) use ($startDate, $endDate) {
                $query->posted()->byPeriod($startDate->toDateString(), $endDate->toDateString());
            })
            ->whereIn('account_id', $cashAccounts)
            ->credit()
            ->sum('amount');

        return [
            'cash_inflows' => $cashInflows,
            'cash_outflows' => $cashOutflows,
            'net_cash_flow' => $cashInflows - $cashOutflows,
            'opening_balance' => $this->getOpeningCashBalance($startDate, $branchId),
            'closing_balance' => $this->getClosingCashBalance($endDate, $branchId),
        ];
    }

    private function getVatSummary(Carbon $startDate, Carbon $endDate): array
    {
        $period = $this->vatService->getCurrentTaxPeriod();
        $liability = $this->vatService->getVatLiabilityForPeriod($period);

        return [
            'current_period' => $period,
            'output_vat' => $liability['output_vat'],
            'input_vat' => $liability['input_vat'],
            'net_vat_payable' => $liability['net_vat_payable'],
            'vat_trend' => $this->vatService->getVatLiabilityTrend(),
        ];
    }

    private function getProfitLossStatement(Carbon $startDate, Carbon $endDate, ?int $branchId = null): array
    {
        $revenue = $this->getRevenueByCategory($startDate, $endDate, $branchId);
        $expenses = $this->getExpensesByCategory($startDate, $endDate, $branchId);
        
        $totalRevenue = array_sum(array_column($revenue, 'amount'));
        $totalExpenses = array_sum(array_column($expenses, 'amount'));
        $grossProfit = $totalRevenue - ($expenses['cost_of_goods_sold'] ?? 0);
        $operatingProfit = $grossProfit - ($totalExpenses - ($expenses['cost_of_goods_sold'] ?? 0));
        $netProfit = $operatingProfit;

        return [
            'revenue' => $revenue,
            'expenses' => $expenses,
            'total_revenue' => $totalRevenue,
            'total_expenses' => $totalExpenses,
            'gross_profit' => $grossProfit,
            'operating_profit' => $operatingProfit,
            'net_profit' => $netProfit,
            'profit_margin' => $totalRevenue > 0 ? ($netProfit / $totalRevenue) * 100 : 0,
        ];
    }

    private function getBalanceSheet(Carbon $date, ?int $branchId = null): array
    {
        $assets = $this->getAccountBalancesByType('asset', $date, $branchId);
        $liabilities = $this->getAccountBalancesByType('liability', $date, $branchId);
        $equity = $this->getAccountBalancesByType('equity', $date, $branchId);

        $totalAssets = array_sum(array_column($assets, 'balance'));
        $totalLiabilities = array_sum(array_column($liabilities, 'balance'));
        $totalEquity = array_sum(array_column($equity, 'balance'));

        return [
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'total_assets' => $totalAssets,
            'total_liabilities' => $totalLiabilities,
            'total_equity' => $totalEquity,
            'balance_check' => abs($totalAssets - ($totalLiabilities + $totalEquity)) < 0.01,
        ];
    }

    private function getFinancialRatios(Carbon $startDate, Carbon $endDate, ?int $branchId = null): array
    {
        $profitLoss = $this->getProfitLossStatement($startDate, $endDate, $branchId);
        $balanceSheet = $this->getBalanceSheet($endDate, $branchId);

        return [
            'current_ratio' => $this->calculateCurrentRatio($balanceSheet),
            'quick_ratio' => $this->calculateQuickRatio($balanceSheet),
            'debt_to_equity' => $this->calculateDebtToEquity($balanceSheet),
            'gross_profit_margin' => $this->calculateGrossProfitMargin($profitLoss),
            'net_profit_margin' => $this->calculateNetProfitMargin($profitLoss),
            'return_on_assets' => $this->calculateReturnOnAssets($profitLoss, $balanceSheet),
            'return_on_equity' => $this->calculateReturnOnEquity($profitLoss, $balanceSheet),
        ];
    }

    private function getRevenueByBranch(Carbon $startDate, Carbon $endDate): \Illuminate\Support\Collection
    {
        return Transaction::query()
            ->where('type', 'credit')
            ->whereBetween('transaction_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->join('locations', 'transactions.branch_id', '=', 'locations.id')
            ->select('locations.name', DB::raw('SUM(amount) as total'))
            ->groupBy('locations.name')
            ->get();
    }

    // Helper methods for calculations
    private function getRevenueByCategory(Carbon $startDate, Carbon $endDate, ?int $branchId = null): array
    {
        return JournalEntryLine::whereHas('journalEntry', function($query) use ($startDate, $endDate) {
                $query->posted()->byPeriod($startDate->toDateString(), $endDate->toDateString());
            })
            ->whereHas('account', function($query) {
                $query->where('type', 'revenue');
            })
            ->credit()
            ->with('account')
            ->get()
            ->groupBy('account.subtype')
            ->map(function($lines, $subtype) {
                return [
                    'category' => $subtype,
                    'amount' => $lines->sum('amount'),
                ];
            })
            ->toArray();
    }

    private function getExpensesByCategory(Carbon $startDate, Carbon $endDate, ?int $branchId = null): array
    {
        return JournalEntryLine::whereHas('journalEntry', function($query) use ($startDate, $endDate) {
                $query->posted()->byPeriod($startDate->toDateString(), $endDate->toDateString());
            })
            ->whereHas('account', function($query) {
                $query->where('type', 'expense');
            })
            ->debit()
            ->with('account')
            ->get()
            ->groupBy('account.subtype')
            ->map(function($lines, $subtype) {
                return [
                    'category' => $subtype,
                    'amount' => $lines->sum('amount'),
                ];
            })
            ->toArray();
    }

    private function getAccountBalancesByType(string $type, Carbon $date, ?int $branchId = null): array
    {
        return Account::where('type', $type)
            ->with('children')
            ->get()
            ->map(function($account) use ($date, $branchId) {
                return [
                    'account_name' => $account->name,
                    'balance' => $account->balance,
                ];
            })
            ->toArray();
    }

    private function getOpeningCashBalance(Carbon $startDate, ?int $branchId = null): float
    {
        return Account::cashAccounts()
            ->get()
            ->sum('opening_balance');
    }

    private function getClosingCashBalance(Carbon $endDate, ?int $branchId = null): float
    {
        return Account::cashAccounts()
            ->get()
            ->sum('current_balance');
    }

    // Financial ratio calculations
    private function calculateCurrentRatio(array $balanceSheet): float
    {
        $currentAssets = $this->getCurrentAssets($balanceSheet);
        $currentLiabilities = $this->getCurrentLiabilities($balanceSheet);
        
        return $currentLiabilities > 0 ? $currentAssets / $currentLiabilities : 0;
    }

    private function calculateQuickRatio(array $balanceSheet): float
    {
        // Quick ratio = (Current Assets - Inventory) / Current Liabilities
        $currentAssets = $this->getCurrentAssets($balanceSheet);
        $inventory = $this->getInventoryValue($balanceSheet);
        $currentLiabilities = $this->getCurrentLiabilities($balanceSheet);
        
        return $currentLiabilities > 0 ? ($currentAssets - $inventory) / $currentLiabilities : 0;
    }

    private function calculateDebtToEquity(array $balanceSheet): float
    {
        $totalLiabilities = $balanceSheet['total_liabilities'];
        $totalEquity = $balanceSheet['total_equity'];
        
        return $totalEquity > 0 ? $totalLiabilities / $totalEquity : 0;
    }

    private function calculateGrossProfitMargin(array $profitLoss): float
    {
        $totalRevenue = $profitLoss['total_revenue'];
        $grossProfit = $profitLoss['gross_profit'];
        
        return $totalRevenue > 0 ? ($grossProfit / $totalRevenue) * 100 : 0;
    }

    private function calculateNetProfitMargin(array $profitLoss): float
    {
        $totalRevenue = $profitLoss['total_revenue'];
        $netProfit = $profitLoss['net_profit'];
        
        return $totalRevenue > 0 ? ($netProfit / $totalRevenue) * 100 : 0;
    }

    private function calculateReturnOnAssets(array $profitLoss, array $balanceSheet): float
    {
        $netProfit = $profitLoss['net_profit'];
        $totalAssets = $balanceSheet['total_assets'];
        
        return $totalAssets > 0 ? ($netProfit / $totalAssets) * 100 : 0;
    }

    private function calculateReturnOnEquity(array $profitLoss, array $balanceSheet): float
    {
        $netProfit = $profitLoss['net_profit'];
        $totalEquity = $balanceSheet['total_equity'];
        
        return $totalEquity > 0 ? ($netProfit / $totalEquity) * 100 : 0;
    }

    private function getCurrentAssets(array $balanceSheet): float
    {
        // Extract current assets from balance sheet
        return $balanceSheet['total_assets']; // Simplified - should filter for current assets only
    }

    private function getCurrentLiabilities(array $balanceSheet): float
    {
        // Extract current liabilities from balance sheet
        return $balanceSheet['total_liabilities']; // Simplified - should filter for current liabilities only
    }

    private function getInventoryValue(array $balanceSheet): float
    {
        // Extract inventory value from balance sheet
        return 0; // Simplified - should get actual inventory value
    }
}
