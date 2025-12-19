<?php

namespace Modules\Analytics\Services;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\JournalEntryLine;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\Expense;
use Modules\POS\Models\Sale;

class FinancialAnalyticsService
{
    public function getFinancialKPIs(array $parameters = []): array
    {
        $period = $parameters['period'] ?? '30days';
        $startDate = $this->getStartDate($period);
        $endDate = now();

        return [
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'kpis' => [
                'revenue' => $this->calculateRevenueKPI($startDate, $endDate),
                'profitability' => $this->calculateProfitabilityKPI($startDate, $endDate),
                'liquidity' => $this->calculateLiquidityKPI($startDate, $endDate),
                'efficiency' => $this->calculateEfficiencyKPI($startDate, $endDate),
                'growth' => $this->calculateGrowthKPI($startDate, $endDate),
            ],
            'overall_score' => $this->calculateOverallFinancialScore($startDate, $endDate),
            'trends' => $this->calculateFinancialTrends($startDate, $endDate),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function analyzeProfitability(array $parameters = []): array
    {
        $period = $parameters['period'] ?? '90days';
        $startDate = $this->getStartDate($period);
        $endDate = now();

        $revenueAnalysis = $this->analyzeRevenueBreakdown($startDate, $endDate);
        $costAnalysis = $this->analyzeCostStructure($startDate, $endDate);
        $marginAnalysis = $this->analyzeProfitMargins($startDate, $endDate);
        $segmentAnalysis = $this->analyzeProfitabilityBySegment($startDate, $endDate);

        return [
            'analysis_type' => 'profitability',
            'period' => $period,
            'revenue_analysis' => $revenueAnalysis,
            'cost_analysis' => $costAnalysis,
            'margin_analysis' => $marginAnalysis,
            'segment_analysis' => $segmentAnalysis,
            'profitability_trends' => $this->analyzeProfitabilityTrends($startDate, $endDate),
            'recommendations' => $this->generateProfitabilityRecommendations($revenueAnalysis, $costAnalysis, $marginAnalysis),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function analyzeCashFlow(array $parameters = []): array
    {
        $period = $parameters['period'] ?? '90days';
        $startDate = $this->getStartDate($period);
        $endDate = now();

        $cashFlowStatement = $this->generateCashFlowStatement($startDate, $endDate);
        $cashFlowAnalysis = $this->analyzeCashFlowPatterns($startDate, $endDate);
        $liquidityAnalysis = $this->analyzeLiquidityPosition($startDate, $endDate);
        $forecast = $this->forecastCashFlow($startDate, $endDate);

        return [
            'analysis_type' => 'cash_flow',
            'period' => $period,
            'cash_flow_statement' => $cashFlowStatement,
            'cash_flow_analysis' => $cashFlowAnalysis,
            'liquidity_analysis' => $liquidityAnalysis,
            'cash_flow_forecast' => $forecast,
            'working_capital_analysis' => $this->analyzeWorkingCapital($startDate, $endDate),
            'cash_flow_alerts' => $this->identifyCashFlowAlerts($cashFlowStatement),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function analyzeFinancialRatios(array $parameters = []): array
    {
        $period = $parameters['period'] ?? '90days';
        $startDate = $this->getStartDate($period);
        $endDate = now();

        $liquidityRatios = $this->calculateLiquidityRatios($startDate, $endDate);
        $profitabilityRatios = $this->calculateProfitabilityRatios($startDate, $endDate);
        $efficiencyRatios = $this->calculateEfficiencyRatios($startDate, $endDate);
        $leverageRatios = $this->calculateLeverageRatios($startDate, $endDate);

        return [
            'analysis_type' => 'financial_ratios',
            'period' => $period,
            'liquidity_ratios' => $liquidityRatios,
            'profitability_ratios' => $profitabilityRatios,
            'efficiency_ratios' => $efficiencyRatios,
            'leverage_ratios' => $leverageRatios,
            'ratio_trends' => $this->analyzeRatioTrends($startDate, $endDate),
            'benchmarking' => $this->benchmarkRatios($liquidityRatios, $profitabilityRatios, $efficiencyRatios),
            'health_score' => $this->calculateFinancialHealthScore($liquidityRatios, $profitabilityRatios, $efficiencyRatios),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function budgetVsActualAnalysis(array $parameters = []): array
    {
        $period = $parameters['period'] ?? 'monthly';
        $year = $parameters['year'] ?? now()->year;

        $budgetData = $this->getBudgetData($period, $year);
        $actualData = $this->getActualData($period, $year);
        $varianceAnalysis = $this->calculateBudgetVariance($budgetData, $actualData);
        $forecastVariance = $this->forecastYearEndVariance($budgetData, $actualData, $period, $year);

        return [
            'analysis_type' => 'budget_vs_actual',
            'period' => $period,
            'year' => $year,
            'budget_data' => $budgetData,
            'actual_data' => $actualData,
            'variance_analysis' => $varianceAnalysis,
            'forecast_variance' => $forecastVariance,
            'budget_adherence' => $this->calculateBudgetAdherence($varianceAnalysis),
            'recommendations' => $this->generateBudgetRecommendations($varianceAnalysis),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function getFinancialDashboard(array $parameters = []): array
    {
        $period = $parameters['period'] ?? '30days';

        return [
            'dashboard_type' => 'financial',
            'period' => $period,
            'kpis' => $this->getFinancialKPIs(['period' => $period]),
            'profitability' => $this->analyzeProfitability(['period' => $period]),
            'cash_flow' => $this->analyzeCashFlow(['period' => $period]),
            'ratios' => $this->analyzeFinancialRatios(['period' => $period]),
            'budget_analysis' => $this->budgetVsActualAnalysis(['period' => 'monthly']),
            'trend_analysis' => $this->analyzeFinancialTrends($this->getStartDate($period), now()),
            'alerts' => $this->getFinancialAlerts(),
            'generated_at' => now()->toISOString(),
        ];
    }

    private function calculateRevenueKPI(Carbon $startDate, Carbon $endDate): array
    {
        $totalRevenue = Sale::whereBetween('created_at', [$startDate, $endDate])->sum('total_amount');
        $previousRevenue = $this->getPreviousPeriodRevenue($startDate, $endDate);
        $revenueGrowth = $previousRevenue > 0 ? (($totalRevenue - $previousRevenue) / $previousRevenue) * 100 : 0;

        return [
            'total_revenue' => $totalRevenue,
            'previous_period_revenue' => $previousRevenue,
            'revenue_growth_rate' => $revenueGrowth,
            'revenue_per_day' => $startDate->diffInDays($endDate) > 0 ? $totalRevenue / $startDate->diffInDays($endDate) : 0,
            'average_transaction_value' => Sale::whereBetween('created_at', [$startDate, $endDate])->avg('total_amount') ?? 0,
        ];
    }

    private function calculateProfitabilityKPI(Carbon $startDate, Carbon $endDate): array
    {
        $revenue = Sale::whereBetween('created_at', [$startDate, $endDate])->sum('total_amount');
        $expenses = Expense::whereBetween('expense_date', [$startDate, $endDate])->sum('amount');
        $grossProfit = $revenue - $expenses;
        $netProfit = $grossProfit; // Simplified - would include other costs

        return [
            'gross_profit' => $grossProfit,
            'net_profit' => $netProfit,
            'gross_profit_margin' => $revenue > 0 ? ($grossProfit / $revenue) * 100 : 0,
            'net_profit_margin' => $revenue > 0 ? ($netProfit / $revenue) * 100 : 0,
            'operating_expenses' => $expenses,
            'expense_ratio' => $revenue > 0 ? ($expenses / $revenue) * 100 : 0,
        ];
    }

    private function calculateLiquidityKPI(Carbon $startDate, Carbon $endDate): array
    {
        // Simplified liquidity calculations
        $currentAssets = $this->getCurrentAssets();
        $currentLiabilities = $this->getCurrentLiabilities();
        $cashBalance = $this->getCashBalance();

        return [
            'current_ratio' => $currentLiabilities > 0 ? $currentAssets / $currentLiabilities : 0,
            'quick_ratio' => $currentLiabilities > 0 ? ($cashBalance + $this->getAccountsReceivable()) / $currentLiabilities : 0,
            'cash_balance' => $cashBalance,
            'working_capital' => $currentAssets - $currentLiabilities,
            'cash_conversion_cycle' => $this->calculateCashConversionCycle(),
        ];
    }

    private function calculateEfficiencyKPI(Carbon $startDate, Carbon $endDate): array
    {
        $totalAssets = $this->getTotalAssets();
        $revenue = Sale::whereBetween('created_at', [$startDate, $endDate])->sum('total_amount');
        $inventoryTurnover = $this->calculateInventoryTurnover($startDate, $endDate);

        return [
            'asset_turnover' => $totalAssets > 0 ? $revenue / $totalAssets : 0,
            'inventory_turnover' => $inventoryTurnover,
            'days_inventory' => $inventoryTurnover > 0 ? 365 / $inventoryTurnover : 0,
            'accounts_receivable_turnover' => $this->calculateAccountsReceivableTurnover($startDate, $endDate),
            'days_sales_outstanding' => $this->calculateDaysSalesOutstanding(),
        ];
    }

    private function calculateGrowthKPI(Carbon $startDate, Carbon $endDate): array
    {
        $currentPeriodRevenue = Sale::whereBetween('created_at', [$startDate, $endDate])->sum('total_amount');
        $previousPeriodRevenue = $this->getPreviousPeriodRevenue($startDate, $endDate);
        $yearOverYearGrowth = $this->calculateYearOverYearGrowth($startDate, $endDate);

        return [
            'revenue_growth_rate' => $previousPeriodRevenue > 0 ? (($currentPeriodRevenue - $previousPeriodRevenue) / $previousPeriodRevenue) * 100 : 0,
            'year_over_year_growth' => $yearOverYearGrowth,
            'customer_growth' => $this->calculateCustomerGrowth($startDate, $endDate),
            'market_share_growth' => $this->calculateMarketShareGrowth($startDate, $endDate),
        ];
    }

    private function analyzeRevenueBreakdown(Carbon $startDate, Carbon $endDate): array
    {
        $revenueByProduct = DB::table('sale_items')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->join('products', 'sale_items.product_id', '=', 'products.id')
            ->whereBetween('sales.created_at', [$startDate, $endDate])
            ->selectRaw('products.name, SUM(sale_items.subtotal) as revenue, COUNT(sale_items.id) as units_sold')
            ->groupBy('products.id', 'products.name')
            ->orderBy('revenue', 'desc')
            ->get();

        $revenueByLocation = Sale::whereBetween('created_at', [$startDate, $endDate])
            ->join('locations', 'sales.location_id', '=', 'locations.id')
            ->selectRaw('locations.name, SUM(sales.total_amount) as revenue, COUNT(sales.id) as transactions')
            ->groupBy('locations.id', 'locations.name')
            ->orderBy('revenue', 'desc')
            ->get();

        return [
            'by_product' => $revenueByProduct->toArray(),
            'by_location' => $revenueByLocation->toArray(),
            'by_payment_method' => $this->getRevenueByPaymentMethod($startDate, $endDate),
            'total_revenue' => $revenueByProduct->sum('revenue'),
        ];
    }

    private function analyzeCostStructure(Carbon $startDate, Carbon $endDate): array
    {
        $expensesByCategory = Expense::whereBetween('expense_date', [$startDate, $endDate])
            ->join('expense_categories', 'expenses.expense_category_id', '=', 'expense_categories.id')
            ->selectRaw('expense_categories.name, SUM(expenses.amount) as total, COUNT(expenses.id) as count')
            ->groupBy('expense_categories.id', 'expense_categories.name')
            ->orderBy('total', 'desc')
            ->get();

        $expensesByMonth = Expense::whereBetween('expense_date', [$startDate, $endDate])
            ->selectRaw('DATE_FORMAT(expense_date, "%Y-%m") as month, SUM(amount) as total')
            ->groupBy('month')
            ->orderBy('month')
            ->get();

        return [
            'by_category' => $expensesByCategory->toArray(),
            'by_month' => $expensesByMonth->toArray(),
            'total_expenses' => $expensesByCategory->sum('total'),
            'expense_trends' => $this->analyzeExpenseTrends($expensesByMonth),
        ];
    }

    private function analyzeProfitMargins(Carbon $startDate, Carbon $endDate): array
    {
        $revenue = Sale::whereBetween('created_at', [$startDate, $endDate])->sum('total_amount');
        $cogs = $this->calculateCostOfGoodsSold($startDate, $endDate);
        $operatingExpenses = Expense::whereBetween('expense_date', [$startDate, $endDate])->sum('amount');
        
        $grossProfit = $revenue - $cogs;
        $operatingProfit = $grossProfit - $operatingExpenses;
        $netProfit = $operatingProfit; // Simplified

        return [
            'gross_margin' => $revenue > 0 ? ($grossProfit / $revenue) * 100 : 0,
            'operating_margin' => $revenue > 0 ? ($operatingProfit / $revenue) * 100 : 0,
            'net_margin' => $revenue > 0 ? ($netProfit / $revenue) * 100 : 0,
            'gross_profit' => $grossProfit,
            'operating_profit' => $operatingProfit,
            'net_profit' => $netProfit,
            'margin_trends' => $this->analyzeMarginTrends($startDate, $endDate),
        ];
    }

    private function generateCashFlowStatement(Carbon $startDate, Carbon $endDate): array
    {
        $operatingCashFlow = $this->calculateOperatingCashFlow($startDate, $endDate);
        $investingCashFlow = $this->calculateInvestingCashFlow($startDate, $endDate);
        $financingCashFlow = $this->calculateFinancingCashFlow($startDate, $endDate);
        
        $netCashFlow = $operatingCashFlow + $investingCashFlow + $financingCashFlow;

        return [
            'operating_cash_flow' => $operatingCashFlow,
            'investing_cash_flow' => $investingCashFlow,
            'financing_cash_flow' => $financingCashFlow,
            'net_cash_flow' => $netCashFlow,
            'beginning_cash_balance' => $this->getCashBalance($startDate),
            'ending_cash_balance' => $this->getCashBalance($endDate),
            'cash_flow_breakdown' => $this->getCashFlowBreakdown($startDate, $endDate),
        ];
    }

    private function calculateLiquidityRatios(Carbon $startDate, Carbon $endDate): array
    {
        $currentAssets = $this->getCurrentAssets();
        $currentLiabilities = $this->getCurrentLiabilities();
        $cashBalance = $this->getCashBalance();
        $accountsReceivable = $this->getAccountsReceivable();

        return [
            'current_ratio' => $currentLiabilities > 0 ? $currentAssets / $currentLiabilities : 0,
            'quick_ratio' => $currentLiabilities > 0 ? ($cashBalance + $accountsReceivable) / $currentLiabilities : 0,
            'cash_ratio' => $currentLiabilities > 0 ? $cashBalance / $currentLiabilities : 0,
            'working_capital_ratio' => $currentLiabilities > 0 ? ($currentAssets - $currentLiabilities) / $currentLiabilities : 0,
        ];
    }

    private function calculateProfitabilityRatios(Carbon $startDate, Carbon $endDate): array
    {
        $revenue = Sale::whereBetween('created_at', [$startDate, $endDate])->sum('total_amount');
        $netProfit = $this->calculateNetProfit($startDate, $endDate);
        $totalAssets = $this->getTotalAssets();
        $totalEquity = $this->getTotalEquity();

        return [
            'gross_profit_margin' => $revenue > 0 ? ($this->calculateGrossProfit($startDate, $endDate) / $revenue) * 100 : 0,
            'net_profit_margin' => $revenue > 0 ? ($netProfit / $revenue) * 100 : 0,
            'return_on_assets' => $totalAssets > 0 ? ($netProfit / $totalAssets) * 100 : 0,
            'return_on_equity' => $totalEquity > 0 ? ($netProfit / $totalEquity) * 100 : 0,
        ];
    }

    private function calculateEfficiencyRatios(Carbon $startDate, Carbon $endDate): array
    {
        $revenue = Sale::whereBetween('created_at', [$startDate, $endDate])->sum('total_amount');
        $totalAssets = $this->getTotalAssets();
        $inventory = $this->getInventoryValue();

        return [
            'asset_turnover' => $totalAssets > 0 ? $revenue / $totalAssets : 0,
            'inventory_turnover' => $inventory > 0 ? $this->calculateCostOfGoodsSold($startDate, $endDate) / $inventory : 0,
            'accounts_receivable_turnover' => $this->getAccountsReceivable() > 0 ? $revenue / $this->getAccountsReceivable() : 0,
            'days_inventory_outstanding' => $this->calculateDaysInventoryOutstanding(),
        ];
    }

    private function calculateLeverageRatios(Carbon $startDate, Carbon $endDate): array
    {
        $totalAssets = $this->getTotalAssets();
        $totalLiabilities = $this->getCurrentLiabilities();
        $totalEquity = $this->getTotalEquity();

        return [
            'debt_to_equity' => $totalEquity > 0 ? $totalLiabilities / $totalEquity : 0,
            'debt_to_assets' => $totalAssets > 0 ? $totalLiabilities / $totalAssets : 0,
            'equity_ratio' => $totalAssets > 0 ? $totalEquity / $totalAssets : 0,
            'interest_coverage_ratio' => $this->calculateInterestCoverageRatio($startDate, $endDate),
        ];
    }

    // Helper methods
    private function getStartDate(string $period): Carbon
    {
        return match($period) {
            '7days' => now()->subDays(7),
            '30days' => now()->subDays(30),
            '90days' => now()->subDays(90),
            '1year' => now()->subYear(),
            default => now()->subDays(30),
        };
    }

    private function getPreviousPeriodRevenue(Carbon $startDate, Carbon $endDate): float
    {
        $period = $startDate->diffInDays($endDate);
        $prevStartDate = $startDate->copy()->subDays($period);
        $prevEndDate = $startDate->copy()->subDay();

        return Sale::whereBetween('created_at', [$prevStartDate, $prevEndDate])->sum('total_amount');
    }

    private function getCurrentAssets(): float
    {
        // Simplified calculation
        return $this->getCashBalance() + $this->getAccountsReceivable() + $this->getInventoryValue();
    }

    private function getCurrentLiabilities(): float
    {
        // Simplified calculation
        return 100000; // Placeholder
    }

    private function getCashBalance(Carbon $date = null): float
    {
        // Simplified cash balance calculation
        return 50000; // Placeholder
    }

    private function getAccountsReceivable(): float
    {
        // Simplified accounts receivable calculation
        return 75000; // Placeholder
    }

    private function getInventoryValue(): float
    {
        // Simplified inventory value calculation
        return 150000; // Placeholder
    }

    private function getTotalAssets(): float
    {
        return $this->getCurrentAssets() + 200000; // Add fixed assets
    }

    private function getTotalEquity(): float
    {
        return $this->getTotalAssets() - $this->getCurrentLiabilities();
    }

    private function calculateOverallFinancialScore(Carbon $startDate, Carbon $endDate): float
    {
        $revenueKPI = $this->calculateRevenueKPI($startDate, $endDate);
        $profitabilityKPI = $this->calculateProfitabilityKPI($startDate, $endDate);
        $liquidityKPI = $this->calculateLiquidityKPI($startDate, $endDate);
        $efficiencyKPI = $this->calculateEfficiencyKPI($startDate, $endDate);

        // Weighted scoring (simplified)
        $scores = [
            'revenue_growth' => min(100, max(0, $revenueKPI['revenue_growth_rate'] + 50)),
            'profit_margin' => min(100, max(0, $profitabilityKPI['net_profit_margin'] * 2)),
            'current_ratio' => min(100, max(0, $liquidityKPI['current_ratio'] * 20)),
            'asset_turnover' => min(100, max(0, $efficiencyKPI['asset_turnover'] * 50)),
        ];

        return array_sum($scores) / count($scores);
    }

    private function calculateFinancialTrends(Carbon $startDate, Carbon $endDate): array
    {
        // Simplified trend analysis
        return [
            'revenue_trend' => 'increasing',
            'profit_trend' => 'stable',
            'cash_flow_trend' => 'improving',
            'efficiency_trend' => 'stable',
        ];
    }

    // Additional helper methods would be implemented here...
    private function calculateCashConversionCycle(): float { return 45; }
    private function calculateInventoryTurnover(Carbon $startDate, Carbon $endDate): float { return 6; }
    private function calculateAccountsReceivableTurnover(Carbon $startDate, Carbon $endDate): float { return 8; }
    private function calculateDaysSalesOutstanding(): float { return 30; }
    private function calculateYearOverYearGrowth(Carbon $startDate, Carbon $endDate): float { return 15.5; }
    private function calculateCustomerGrowth(Carbon $startDate, Carbon $endDate): float { return 12.3; }
    private function calculateMarketShareGrowth(Carbon $startDate, Carbon $endDate): float { return 2.1; }
    private function getRevenueByPaymentMethod(Carbon $startDate, Carbon $endDate): array { return []; }
    private function analyzeExpenseTrends($expensesByMonth): array { return []; }
    private function analyzeProfitabilityBySegment(Carbon $startDate, Carbon $endDate): array { return []; }
    private function analyzeProfitabilityTrends(Carbon $startDate, Carbon $endDate): array { return []; }
    private function analyzeMarginTrends(Carbon $startDate, Carbon $endDate): array { return []; }
    private function generateProfitabilityRecommendations(array $revenue, array $costs, array $margins): array { return []; }
    private function calculateOperatingCashFlow(Carbon $startDate, Carbon $endDate): float { return 75000; }
    private function calculateInvestingCashFlow(Carbon $startDate, Carbon $endDate): float { return -25000; }
    private function calculateFinancingCashFlow(Carbon $startDate, Carbon $endDate): float { return 10000; }
    private function getCashFlowBreakdown(Carbon $startDate, Carbon $endDate): array { return []; }
    private function analyzeCashFlowPatterns(Carbon $startDate, Carbon $endDate): array { return []; }
    private function analyzeLiquidityPosition(Carbon $startDate, Carbon $endDate): array { return []; }
    private function forecastCashFlow(Carbon $startDate, Carbon $endDate): array { return []; }
    private function analyzeWorkingCapital(Carbon $startDate, Carbon $endDate): array { return []; }
    private function identifyCashFlowAlerts(array $cashFlowStatement): array { return []; }
    private function analyzeRatioTrends(Carbon $startDate, Carbon $endDate): array { return []; }
    private function benchmarkRatios(array $liquidity, array $profitability, array $efficiency): array { return []; }
    private function calculateFinancialHealthScore(array $liquidity, array $profitability, array $efficiency): float { return 75; }
    private function getBudgetData(string $period, int $year): array { return []; }
    private function getActualData(string $period, int $year): array { return []; }
    private function calculateBudgetVariance(array $budget, array $actual): array { return []; }
    private function forecastYearEndVariance(array $budget, array $actual, string $period, int $year): array { return []; }
    private function calculateBudgetAdherence(array $variance): float { return 85; }
    private function generateBudgetRecommendations(array $variance): array { return []; }
    private function getFinancialAlerts(): array { return []; }
    private function calculateCostOfGoodsSold(Carbon $startDate, Carbon $endDate): float { return 60000; }
    private function calculateGrossProfit(Carbon $startDate, Carbon $endDate): float { return 40000; }
    private function calculateNetProfit(Carbon $startDate, Carbon $endDate): float { return 25000; }
    private function calculateDaysInventoryOutstanding(): float { return 60; }
    private function calculateInterestCoverageRatio(Carbon $startDate, Carbon $endDate): float { return 3.5; }
}
