<?php

namespace Modules\Analytics\Services;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Modules\POS\Models\Sale;
use Modules\POS\Models\Customer;
use Modules\POS\Models\SaleItem;
use Modules\Inventory\Models\Product;

class SalesAnalyticsService
{
    public function getSalesPerformance(array $parameters = []): array
    {
        $period = $parameters['period'] ?? '30days';
        $startDate = $this->getStartDate($period);
        $endDate = now();

        return [
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'performance_metrics' => [
                'revenue' => $this->calculateRevenueMetrics($startDate, $endDate),
                'volume' => $this->calculateVolumeMetrics($startDate, $endDate),
                'efficiency' => $this->calculateEfficiencyMetrics($startDate, $endDate),
                'growth' => $this->calculateGrowthMetrics($startDate, $endDate),
            ],
            'performance_trends' => $this->analyzePerformanceTrends($startDate, $endDate),
            'targets_vs_actual' => $this->compareWithTargets($startDate, $endDate),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function analyzeProductPerformance(array $parameters = []): array
    {
        $period = $parameters['period'] ?? '30days';
        $startDate = $this->getStartDate($period);
        $endDate = now();

        $productMetrics = $this->calculateProductMetrics($startDate, $endDate);
        $productTrends = $this->analyzeProductTrends($startDate, $endDate);
        $productRankings = $this->rankProducts($productMetrics);
        $crossSellAnalysis = $this->analyzeCrossSellPatterns($startDate, $endDate);

        return [
            'analysis_type' => 'product_performance',
            'period' => $period,
            'product_metrics' => $productMetrics,
            'product_trends' => $productTrends,
            'product_rankings' => $productRankings,
            'cross_sell_analysis' => $crossSellAnalysis,
            'product_segments' => $this->segmentProducts($productMetrics),
            'recommendations' => $this->generateProductRecommendations($productMetrics, $productTrends),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function analyzeRegionalSales(array $parameters = []): array
    {
        $period = $parameters['period'] ?? '30days';
        $startDate = $this->getStartDate($period);
        $endDate = now();

        $regionalMetrics = $this->calculateRegionalMetrics($startDate, $endDate);
        $regionalTrends = $this->analyzeRegionalTrends($startDate, $endDate);
        $marketShare = $this->calculateRegionalMarketShare($startDate, $endDate);
        $territoryAnalysis = $this->analyzeTerritoryPerformance($startDate, $endDate);

        return [
            'analysis_type' => 'regional_sales',
            'period' => $period,
            'regional_metrics' => $regionalMetrics,
            'regional_trends' => $regionalTrends,
            'market_share' => $marketShare,
            'territory_analysis' => $territoryAnalysis,
            'regional_rankings' => $this->rankRegions($regionalMetrics),
            'expansion_opportunities' => $this->identifyExpansionOpportunities($regionalMetrics, $marketShare),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function analyzeSalesTeamPerformance(array $parameters = []): array
    {
        $period = $parameters['period'] ?? '30days';
        $startDate = $this->getStartDate($period);
        $endDate = now();

        $teamMetrics = $this->calculateTeamMetrics($startDate, $endDate);
        $individualMetrics = $this->calculateIndividualMetrics($startDate, $endDate);
        $teamTrends = $this->analyzeTeamTrends($startDate, $endDate);
        $commissionAnalysis = $this->analyzeCommissionPerformance($startDate, $endDate);

        return [
            'analysis_type' => 'sales_team_performance',
            'period' => $period,
            'team_metrics' => $teamMetrics,
            'individual_metrics' => $individualMetrics,
            'team_trends' => $teamTrends,
            'commission_analysis' => $commissionAnalysis,
            'performance_rankings' => $this->rankSalesTeam($individualMetrics),
            'training_needs' => $this->identifyTrainingNeeds($individualMetrics),
            'incentive_recommendations' => $this->generateIncentiveRecommendations($teamMetrics, $individualMetrics),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function analyzeConversionRates(array $parameters = []): array
    {
        $period = $parameters['period'] ?? '30days';
        $startDate = $this->getStartDate($period);
        $endDate = now();

        $conversionMetrics = $this->calculateConversionMetrics($startDate, $endDate);
        $funnelAnalysis = $this->analyzeSalesFunnel($startDate, $endDate);
        $conversionTrends = $this->analyzeConversionTrends($startDate, $endDate);
        $abandonmentAnalysis = $this->analyzeCartAbandonment($startDate, $endDate);

        return [
            'analysis_type' => 'conversion_rates',
            'period' => $period,
            'conversion_metrics' => $conversionMetrics,
            'funnel_analysis' => $funnelAnalysis,
            'conversion_trends' => $conversionTrends,
            'abandonment_analysis' => $abandonmentAnalysis,
            'conversion_optimization' => $this->identifyOptimizationOpportunities($conversionMetrics, $funnelAnalysis),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function forecastSales(array $parameters = []): array
    {
        $period = $parameters['period'] ?? '30days';
        $forecastHorizon = $parameters['forecast_horizon'] ?? '90days';
        $productId = $parameters['product_id'] ?? null;
        $locationId = $parameters['location_id'] ?? null;

        $historicalData = $this->getHistoricalSalesData($period, $productId, $locationId);
        $salesForecast = $this->applySalesForecastingModel($historicalData, $forecastHorizon);
        $forecastAccuracy = $this->calculateForecastAccuracy($historicalData, $salesForecast);
        $scenarioAnalysis = $this->performScenarioAnalysis($salesForecast);

        return [
            'forecast_type' => 'sales',
            'historical_period' => $period,
            'forecast_horizon' => $forecastHorizon,
            'product_id' => $productId,
            'location_id' => $locationId,
            'historical_data' => $historicalData,
            'sales_forecast' => $salesForecast,
            'forecast_accuracy' => $forecastAccuracy,
            'scenario_analysis' => $scenarioAnalysis,
            'confidence_intervals' => $this->calculateForecastConfidenceIntervals($salesForecast),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function getSalesDashboard(array $parameters = []): array
    {
        $period = $parameters['period'] ?? '30days';

        return [
            'dashboard_type' => 'sales',
            'period' => $period,
            'performance' => $this->getSalesPerformance(['period' => $period]),
            'product_analysis' => $this->analyzeProductPerformance(['period' => $period]),
            'regional_analysis' => $this->analyzeRegionalSales(['period' => $period]),
            'team_performance' => $this->analyzeSalesTeamPerformance(['period' => $period]),
            'conversion_analysis' => $this->analyzeConversionRates(['period' => $period]),
            'sales_forecast' => $this->forecastSales(['period' => $period]),
            'top_performers' => $this->getTopPerformers($period),
            'alerts' => $this->getSalesAlerts(),
            'generated_at' => now()->toISOString(),
        ];
    }

    private function calculateRevenueMetrics(Carbon $startDate, Carbon $endDate): array
    {
        $totalRevenue = Sale::whereBetween('created_at', [$startDate, $endDate])->sum('total_amount');
        $previousRevenue = $this->getPreviousPeriodRevenue($startDate, $endDate);
        $revenueGrowth = $previousRevenue > 0 ? (($totalRevenue - $previousRevenue) / $previousRevenue) * 100 : 0;

        return [
            'total_revenue' => $totalRevenue,
            'previous_period_revenue' => $previousRevenue,
            'revenue_growth_rate' => $revenueGrowth,
            'average_daily_revenue' => $startDate->diffInDays($endDate) > 0 ? $totalRevenue / $startDate->diffInDays($endDate) : 0,
            'revenue_per_transaction' => Sale::whereBetween('created_at', [$startDate, $endDate])->avg('total_amount') ?? 0,
            'revenue_per_customer' => $this->calculateRevenuePerCustomer($startDate, $endDate),
        ];
    }

    private function calculateVolumeMetrics(Carbon $startDate, Carbon $endDate): array
    {
        $totalTransactions = Sale::whereBetween('created_at', [$startDate, $endDate])->count();
        $totalItemsSold = SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->whereBetween('sales.created_at', [$startDate, $endDate])
            ->sum('sale_items.quantity');

        return [
            'total_transactions' => $totalTransactions,
            'total_items_sold' => $totalItemsSold,
            'average_items_per_transaction' => $totalTransactions > 0 ? $totalItemsSold / $totalTransactions : 0,
            'unique_customers' => Sale::whereBetween('created_at', [$startDate, $endDate])->distinct('customer_id')->count('customer_id'),
            'repeat_customer_rate' => $this->calculateRepeatCustomerRate($startDate, $endDate),
        ];
    }

    private function calculateEfficiencyMetrics(Carbon $startDate, Carbon $endDate): array
    {
        $sales = Sale::whereBetween('created_at', [$startDate, $endDate])->get();
        $totalRevenue = $sales->sum('total_amount');
        $totalTransactions = $sales->count();

        return [
            'sales_per_hour' => $this->calculateSalesPerHour($startDate, $endDate),
            'conversion_rate' => $this->calculateOverallConversionRate($startDate, $endDate),
            'average_transaction_time' => $this->calculateAverageTransactionTime($startDate, $endDate),
            'sales_cycle_length' => $this->calculateAverageSalesCycle($startDate, $endDate),
            'lead_to_close_rate' => $this->calculateLeadToCloseRate($startDate, $endDate),
        ];
    }

    private function calculateGrowthMetrics(Carbon $startDate, Carbon $endDate): array
    {
        $currentPeriodRevenue = Sale::whereBetween('created_at', [$startDate, $endDate])->sum('total_amount');
        $previousPeriodRevenue = $this->getPreviousPeriodRevenue($startDate, $endDate);
        $yearOverYearGrowth = $this->calculateYearOverYearGrowth($startDate, $endDate);

        return [
            'revenue_growth_rate' => $previousPeriodRevenue > 0 ? (($currentPeriodRevenue - $previousPeriodRevenue) / $previousPeriodRevenue) * 100 : 0,
            'transaction_growth_rate' => $this->calculateTransactionGrowthRate($startDate, $endDate),
            'customer_growth_rate' => $this->calculateCustomerGrowthRate($startDate, $endDate),
            'year_over_year_growth' => $yearOverYearGrowth,
            'month_over_month_growth' => $this->calculateMonthOverMonthGrowth($startDate, $endDate),
        ];
    }

    private function calculateProductMetrics(Carbon $startDate, Carbon $endDate): array
    {
        $productSales = DB::table('sale_items')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->join('products', 'sale_items.product_id', '=', 'products.id')
            ->whereBetween('sales.created_at', [$startDate, $endDate])
            ->selectRaw('
                products.id,
                products.name,
                products.sku,
                SUM(sale_items.quantity) as total_quantity,
                SUM(sale_items.subtotal) as total_revenue,
                COUNT(DISTINCT sales.id) as transactions,
                AVG(sale_items.unit_price) as average_price,
                SUM(sale_items.quantity * sale_items.unit_price) as gross_revenue
            ')
            ->groupBy('products.id', 'products.name', 'products.sku')
            ->orderBy('total_revenue', 'desc')
            ->get();

        return $productSales->map(function($product) {
            return [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'product_sku' => $product->sku,
                'total_quantity' => (int) $product->total_quantity,
                'total_revenue' => (float) $product->total_revenue,
                'transactions' => (int) $product->transactions,
                'average_price' => (float) $product->average_price,
                'revenue_per_transaction' => $product->transactions > 0 ? $product->total_revenue / $product->transactions : 0,
                'items_per_transaction注册' => $product->transactions > 0 ? $product->total_quantity / $product->transactions : 0,
                'profit_margin' => $this->calculateProductProfitMargin($product->id),
            ];
        })->toArray();
    }

    private function calculateRegionalMetrics(Carbon $startDate, Carbon $endDate): array
    {
        $regionalSales = Sale::join('locations', 'sales.location_id', '=', 'locations.id')
            ->whereBetween('sales.created_at', [$startDate, $endDate])
            ->selectRaw('
                locations.id,
                locations.name,
                locations.region,
                COUNT(sales.id) as transactions,
                SUM(sales.total_amount) as total_revenue,
                COUNT(DISTINCT sales.customer_id) as unique_customers,
                AVG(sales.total_amount) as average_transaction_value
            ')
            ->groupBy('locations.id', 'locations.name', 'locations.region')
            ->orderBy('total_revenue', 'desc')
            ->get();

        return $regionalSales->map(function($region) {
            return [
                'location_id' => $region->id,
                'location_name' => $region->name,
                'region' => $region->region,
                'transactions' => (int) $region->transactions,
                'total_revenue' => (float) $region->total_revenue,
                'unique_customers' => (int) $region->unique_customers,
                'average_transaction_value' => (float) $region->average_transaction_value,
                'revenue_per_customer' => $region->unique_customers > 0 ? $region->total_revenue / $region->unique_customers : 0,
                'market_penetration' => $this->calculateMarketPenetration($region->id),
            ];
        })->toArray();
    }

    private function calculateTeamMetrics(Carbon $startDate, Carbon $endDate): array
    {
        // Simplified team metrics - would need sales staff assignment data
        $totalRevenue = Sale::whereBetween('created_at', [$startDate, $endDate])->sum('total_amount');
        $totalTransactions = Sale::whereBetween('created_at', [$startDate, $endDate])->count();

        return [
            'team_revenue' => $totalRevenue,
            'team_transactions' => $totalTransactions,
            'average_deal_size' => $totalTransactions > 0 ? $totalRevenue / $totalTransactions : 0,
            'team_conversion_rate' => $this->calculateTeamConversionRate($startDate, $endDate),
            'team_productivity' => $this->calculateTeamProductivity($startDate, $endDate),
            'quota_attainment' => $this->calculateQuotaAttainment($startDate, $endDate),
        ];
    }

    private function calculateIndividualMetrics(Carbon $startDate, Carbon $endDate): array
    {
        // Simplified individual metrics - would need sales staff assignment data
        return [];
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

    // Additional helper methods would be implemented here...
    private function calculateRevenuePerCustomer(Carbon $startDate, Carbon $endDate): float { return 0; }
    private function calculateRepeatCustomerRate(Carbon $startDate, Carbon $endDate): float { return 0; }
    private function calculateSalesPerHour(Carbon $startDate, Carbon $endDate): float { return 0; }
    private function calculateOverallConversionRate(Carbon $startDate, Carbon $endDate): float { return 0; }
    private function calculateAverageTransactionTime(Carbon $startDate, Carbon $endDate): float { return 0; }
    private function calculateAverageSalesCycle(Carbon $startDate, Carbon $endDate): float { return 0; }
    private function calculateLeadToCloseRate(Carbon $startDate, Carbon $endDate): float { return 0; }
    private function calculateTransactionGrowthRate(Carbon $startDate, Carbon $endDate): float { return 0; }
    private function calculateCustomerGrowthRate(Carbon $startDate, Carbon $endDate): float { return 0; }
    private function calculateYearOverYearGrowth(Carbon $startDate, Carbon $endDate): float { return 0; }
    private function calculateMonthOverMonthGrowth(Carbon $startDate, Carbon $endDate): float { return 0; }
    private function calculateProductProfitMargin(int $productId): float { return 0; }
    private function calculateMarketPenetration(int $locationId): float { return 0; }
    private function calculateTeamConversionRate(Carbon $startDate, Carbon $endDate): float { return 0; }
    private function calculateTeamProductivity(Carbon $startDate, Carbon $endDate): float { return 0; }
    private function calculateQuotaAttainment(Carbon $startDate, Carbon $endDate): float { return 0; }
    private function analyzePerformanceTrends(Carbon $startDate, Carbon $endDate): array { return []; }
    private function compareWithTargets(Carbon $startDate, Carbon $endDate): array { return []; }
    private function analyzeProductTrends(Carbon $startDate, Carbon $endDate): array { return []; }
    private function rankProducts(array $productMetrics): array { return []; }
    private function analyzeCrossSellPatterns(Carbon $startDate, Carbon $endDate): array { return []; }
    private function segmentProducts(array $productMetrics): array { return []; }
    private function generateProductRecommendations(array $metrics, array $trends): array { return []; }
    private function analyzeRegionalTrends(Carbon $startDate, Carbon $endDate): array { return []; }
    private function calculateRegionalMarketShare(Carbon $startDate, Carbon $endDate): array { return []; }
    private function analyzeTerritoryPerformance(Carbon $startDate, Carbon $endDate): array { return []; }
    private function rankRegions(array $regionalMetrics): array { return []; }
    private function identifyExpansionOpportunities(array $metrics, array $marketShare): array { return []; }
    private function analyzeTeamTrends(Carbon $startDate, Carbon $endDate): array { return []; }
    private function analyzeCommissionPerformance(Carbon $startDate, Carbon $endDate): array { return []; }
    private function rankSalesTeam(array $individualMetrics): array { return []; }
    private function identifyTrainingNeeds(array $individualMetrics): array { return []; }
    private function generateIncentiveRecommendations(array $teamMetrics, array $individualMetrics): array { return []; }
    private function calculateConversionMetrics(Carbon $startDate, Carbon $endDate): array { return []; }
    private function analyzeSalesFunnel(Carbon $startDate, Carbon $endDate): array { return []; }
    private function analyzeConversionTrends(Carbon $startDate, Carbon $endDate): array { return []; }
    private function analyzeCartAbandonment(Carbon $startDate, Carbon $endDate): array { return []; }
    private function identifyOptimizationOpportunities(array $metrics, array $funnel): array { return []; }
    private function getHistoricalSalesData(string $period, ?int $productId, ?int $locationId): array { return []; }
    private function applySalesForecastingModel(array $data, string $horizon): array { return []; }
    private function calculateForecastAccuracy(array $historical, array $forecast): array { return []; }
    private function performScenarioAnalysis(array $forecast): array { return []; }
    private function calculateForecastConfidenceIntervals(array $forecast): array { return []; }
    private function getTopPerformers(string $period): array { return []; }
    private function getSalesAlerts(): array { return []; }
}
