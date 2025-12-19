<?php

namespace Modules\Analytics\Services;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\Stock;
use Modules\Inventory\Models\Supplier;
use Modules\POS\Models\Sale;
use Modules\POS\Models\SaleItem;

class InventoryAnalyticsService
{
    public function forecastInventoryDemand(array $parameters = []): array
    {
        $productId = $parameters['product_id'] ?? null;
        $locationId = $parameters['location_id'] ?? null;
        $forecastPeriod = $parameters['period'] ?? '30days';

        $historicalDemand = $this->getHistoricalDemandData($productId, $locationId, $forecastPeriod);
        $demandForecast = $this->applyDemandForecastingModel($historicalDemand);
        
        return [
            'forecast_type' => 'inventory_demand',
            'product_id' => $productId,
            'location_id' => $locationId,
            'forecast_period' => $forecastPeriod,
            'historical_demand' => $historicalDemand,
            'demand_forecast' => $demandForecast,
            'seasonal_factors' => $this->calculateSeasonalFactors($historicalDemand),
            'confidence_intervals' => $this->calculateForecastConfidence($demandForecast),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function optimizeInventoryLevels(array $parameters = []): array
    {
        $productId = $parameters['product_id'] ?? null;
        $locationId = $parameters['location_id'] ?? null;
        $serviceLevel = $parameters['service_level'] ?? 0.95;

        $currentStock = $this->getCurrentStockLevels($productId, $locationId);
        $demandForecast = $this->forecastInventoryDemand($parameters);
        $leadTimeData = $this->getLeadTimeData($productId);
        
        $optimization = $this->calculateOptimalInventoryLevels(
            $currentStock,
            $demandForecast,
            $leadTimeData,
            $serviceLevel
        );

        return [
            'optimization_type' => 'inventory_levels',
            'product_id' => $productId,
            'location_id' => $locationId,
            'service_level' => $serviceLevel,
            'current_stock' => $currentStock,
            'optimization' => $optimization,
            'recommendations' => $this->generateInventoryRecommendations($optimization),
            'cost_analysis' => $this->analyzeInventoryCosts($optimization),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function analyzeInventoryTurnover(array $parameters = []): array
    {
        $period = $parameters['period'] ?? '90days';
        $productId = $parameters['product_id'] ?? null;
        $locationId = $parameters['location_id'] ?? null;

        $turnoverData = $this->calculateInventoryTurnover($period, $productId, $locationId);
        $turnoverTrends = $this->analyzeTurnoverTrends($turnoverData);
        $benchmarking = $this->benchmarkTurnoverPerformance($turnoverData);

        return [
            'analysis_type' => 'inventory_turnover',
            'period' => $period,
            'product_id' => $productId,
            'location_id' => $locationId,
            'turnover_data' => $turnoverData,
            'turnover_trends' => $turnoverTrends,
            'benchmarking' => $benchmarking,
            'slow_moving_items' => $this->identifySlowMovingItems($turnoverData),
            'fast_moving_items' => $this->identifyFastMovingItems($turnoverData),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function analyzeSupplierPerformance(array $parameters = []): array
    {
        $supplierId = $parameters['supplier_id'] ?? null;
        $period = $parameters['period'] ?? '90days';

        $performanceData = $this->calculateSupplierPerformance($supplierId, $period);
        $reliabilityScore = $this->calculateSupplierReliability($performanceData);
        $costAnalysis = $this->analyzeSupplierCosts($performanceData);

        return [
            'analysis_type' => 'supplier_performance',
            'supplier_id' => $supplierId,
            'period' => $period,
            'performance_data' => $performanceData,
            'reliability_score' => $reliabilityScore,
            'cost_analysis' => $costAnalysis,
            'supplier_rankings' => $this->rankSuppliers($performanceData),
            'recommendations' => $this->generateSupplierRecommendations($performanceData),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function analyzeInventoryValue(array $parameters = []): array
    {
        $locationId = $parameters['location_id'] ?? null;
        $category = $parameters['category'] ?? null;

        $inventoryValue = $this->calculateInventoryValue($locationId, $category);
        $valueBreakdown = $this->analyzeValueBreakdown($inventoryValue);
        $agingAnalysis = $this->analyzeInventoryAging($inventoryValue);
        $obsolescenceRisk = $this->assessObsolescenceRisk($inventoryValue);

        return [
            'analysis_type' => 'inventory_value',
            'location_id' => $locationId,
            'category' => $category,
            'total_value' => $inventoryValue['total_value'],
            'value_breakdown' => $valueBreakdown,
            'aging_analysis' => $agingAnalysis,
            'obsolescence_risk' => $obsolescenceRisk,
            'value_trends' => $this->analyzeValueTrends($inventoryValue),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function getInventoryDashboard(array $parameters = []): array
    {
        $locationId = $parameters['location_id'] ?? null;

        return [
            'dashboard_type' => 'inventory',
            'location_id' => $locationId,
            'summary_metrics' => $this->getInventorySummaryMetrics($locationId),
            'stock_levels' => $this->getCurrentStockLevels(null, $locationId),
            'demand_forecast' => $this->forecastInventoryDemand(['location_id' => $locationId]),
            'turnover_analysis' => $this->analyzeInventoryTurnover(['location_id' => $locationId]),
            'value_analysis' => $this->analyzeInventoryValue(['location_id' => $locationId]),
            'alerts' => $this->getInventoryAlerts($locationId),
            'recommendations' => $this->getInventoryRecommendations($locationId),
            'generated_at' => now()->toISOString(),
        ];
    }

    private function getHistoricalDemandData(?int $productId, ?int $locationId, string $period): array
    {
        $days = $this->convertPeriodToDays($period);
        $startDate = now()->subDays($days);
        $endDate = now();

        $query = SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->join('products', 'sale_items.product_id', '=', 'products.id')
            ->whereBetween('sales.created_at', [$startDate, $endDate]);
        
        if ($productId) {
            $query->where('sale_items.product_id', $productId);
        }
        
        if ($locationId) {
            $query->where('sales.location_id', $locationId);
        }

        $demand = $query->selectRaw('DATE(sales.created_at) as date, sale_items.product_id, SUM(sale_items.quantity) as demand')
            ->groupBy('date', 'sale_items.product_id')
            ->orderBy('date')
            ->get();

        return $demand->map(function($item) {
            return [
                'date' => $item->date,
                'product_id' => $item->product_id,
                'demand' => (int) $item->demand,
            ];
        })->toArray();
    }

    private function applyDemandForecastingModel(array $historicalDemand): array
    {
        if (empty($historicalDemand)) {
            return [];
        }

        // Group demand by product
        $demandByProduct = [];
        foreach ($historicalDemand as $demand) {
            $productId = $demand['product_id'];
            if (!isset($demandByProduct[$productId])) {
                $demandByProduct[$productId] = [];
            }
            $demandByProduct[$productId][] = $demand;
        }

        $forecasts = [];
        foreach ($demandByProduct as $productId => $demandData) {
            $forecasts[$productId] = $this->forecastProductDemand($demandData);
        }

        return $forecasts;
    }

    private function forecastProductDemand(array $demandData): array
    {
        $dates = array_column($demandData, 'date');
        $demands = array_column($demandData, 'demand');
        
        if (count($demands) < 3) {
            return [];
        }

        // Simple exponential smoothing forecast
        $alpha = 0.3; // Smoothing parameter
        $forecast = [];
        $smoothed = [$demands[0]];
        
        for ($i = 1; $i < count($demands); $i++) {
            $smoothed[] = $alpha * $demands[$i] + (1 - $alpha) * $smoothed[$i-1];
        }

        // Generate 30-day forecast
        $lastSmoothed = end($smoothed);
        $trend = $this->calculateTrend($demands);
        
        for ($i = 1; $i <= 30; $i++) {
            $forecastValue = $lastSmoothed + ($trend * $i);
            $forecast[] = [
                'date' => now()->addDays($i)->toDateString(),
                'forecasted_demand' => max(0, round($forecastValue)),
                'confidence_level' => 0.8, // Simplified confidence
            ];
        }

        return $forecast;
    }

    private function calculateTrend(array $values): float
    {
        $n = count($values);
        if ($n < 2) return 0;

        $sumX = ($n * ($n - 1)) / 2;
        $sumY = array_sum($values);
        $sumXY = 0;
        $sumX2 = 0;

        for ($i = 0; $i < $n; $i++) {
            $sumXY += $i * $values[$i];
            $sumX2 += $i * $i;
        }

        return ($n * $sumXY - $sumX * $sumY) / ($n * $sumX2 - $sumX * $sumX);
    }

    private function getCurrentStockLevels(?int $productId, ?int $locationId): array
    {
        $query = Stock::with('product');
        
        if ($productId) {
            $query->where('product_id', $productId);
        }
        
        if ($locationId) {
            $query->where('location_id', $locationId);
        }

        return $query->get()->map(function($stock) {
            return [
                'product_id' => $stock->product_id,
                'product_name' => $stock->product->name,
                'product_sku' => $stock->product->sku ?? '',
                'location_id' => $stock->location_id,
                'current_quantity' => $stock->quantity,
                'reorder_level' => $stock->reorder_level ?? 0,
                'max_stock' => $stock->max_stock ?? 0,
                'unit_cost' => $stock->product->cost ?? 0,
                'total_value' => $stock->quantity * ($stock->product->cost ?? 0),
                'days_of_stock' => $this->calculateDaysOfStock($stock),
            ];
        })->toArray();
    }

    private function calculateDaysOfStock(Stock $stock): float
    {
        // Calculate average daily demand for this product
        $avgDailyDemand = SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sale_items.product_id', $stock->product_id)
            ->where('sales.location_id', $stock->location_id)
            ->where('sales.created_at', '>=', now()->subDays(30))
            ->avg('sale_items.quantity') ?? 0;

        return $avgDailyDemand > 0 ? $stock->quantity / $avgDailyDemand : 999;
    }

    private function getLeadTimeData(?int $productId): array
    {
        // Simplified lead time calculation
        // In a real implementation, this would come from purchase order data
        return [
            'average_lead_time' => 7, // days
            'lead_time_variance' => 2, // days
            'max_lead_time' => 14, // days
        ];
    }

    private function calculateOptimalInventoryLevels(array $currentStock, array $demandForecast, array $leadTimeData, float $serviceLevel): array
    {
        $optimization = [];
        
        foreach ($currentStock as $stock) {
            $productId = $stock['product_id'];
            $productForecast = $demandForecast['demand_forecast'][$productId] ?? [];
            
            if (empty($productForecast)) {
                continue;
            }

            $avgDailyDemand = array_sum(array_column($productForecast, 'forecasted_demand')) / count($productForecast);
            $leadTimeDemand = $avgDailyDemand * $leadTimeData['average_lead_time'];
            
            // Calculate safety stock using service level
            $zScore = $this->getZScore($serviceLevel);
            $demandStdDev = $this->calculateDemandStdDev($productForecast);
            $safetyStock = $zScore * $demandStdDev * sqrt($leadTimeData['average_lead_time']);
            
            // Calculate reorder point
            $reorderPoint = $leadTimeDemand + $safetyStock;
            
            // Calculate economic order quantity (EOQ)
            $annualDemand = $avgDailyDemand * 365;
            $orderingCost = 1000; // Assumed ordering cost
            $holdingCost = $stock['unit_cost'] * 0.25; // 25% holding cost
            $eoq = sqrt((2 * $annualDemand * $orderingCost) / $holdingCost);
            
            $optimization[] = [
                'product_id' => $productId,
                'product_name' => $stock['product_name'],
                'current_stock' => $stock['current_quantity'],
                'reorder_point' => round($reorderPoint),
                'safety_stock' => round($safetyStock),
                'economic_order_quantity' => round($eoq),
                'max_stock_level' => round($reorderPoint + $eoq),
                'should_reorder' => $stock['current_quantity'] <= $reorderPoint,
                'recommended_order_quantity' => max(0, round($eoq - ($stock['current_quantity'] - $reorderPoint))),
            ];
        }

        return $optimization;
    }

    private function getZScore(float $serviceLevel): float
    {
        // Simplified z-score lookup
        $zScores = [
            0.90 => 1.28,
            0.95 => 1.65,
            0.98 => 2.05,
            0.99 => 2.33,
        ];

        return $zScores[$serviceLevel] ?? 1.65;
    }

    private function calculateDemandStdDev(array $forecast): float
    {
        $demands = array_column($forecast, 'forecasted_demand');
        if (empty($demands)) return 0;

        $mean = array_sum($demands) / count($demands);
        $variance = array_sum(array_map(function($demand) use ($mean) {
            return pow($demand - $mean, 2);
        }, $demands)) / count($demands);

        return sqrt($variance);
    }

    private function generateInventoryRecommendations(array $optimization): array
    {
        $recommendations = [];
        
        foreach ($optimization as $item) {
            if ($item['should_reorder']) {
                $recommendations[] = [
                    'type' => 'reorder',
                    'product_id' => $item['product_id'],
                    'product_name' => $item['product_name'],
                    'message' => "Reorder {$item['product_name']} - Current stock: {$item['current_stock']}, Reorder point: {$item['reorder_point']}",
                    'priority' => $item['current_stock'] == 0 ? 'critical' : 'high',
                    'recommended_quantity' => $item['recommended_order_quantity'],
                ];
            }
        }

        return $recommendations;
    }

    private function analyzeInventoryCosts(array $optimization): array
    {
        $totalHoldingCost = 0;
        $totalOrderingCost = 0;
        $totalStockoutCost = 0;

        foreach ($optimization as $item) {
            $holdingCost = $item['current_stock'] * 100 * 0.25; // Simplified calculation
            $totalHoldingCost += $holdingCost;
        }

        return [
            'total_holding_cost' => $totalHoldingCost,
            'total_ordering_cost' => $totalOrderingCost,
            'total_stockout_cost' => $totalStockoutCost,
            'total_cost' => $totalHoldingCost + $totalOrderingCost + $totalStockoutCost,
        ];
    }

    private function calculateInventoryTurnover(string $period, ?int $productId, ?int $locationId): array
    {
        $days = $this->convertPeriodToDays($period);
        $startDate = now()->subDays($days);
        $endDate = now();

        $query = Stock::with('product');
        
        if ($productId) {
            $query->where('product_id', $productId);
        }
        
        if ($locationId) {
            $query->where('location_id', $locationId);
        }

        $stocks = $query->get();
        $turnoverData = [];

        foreach ($stocks as $stock) {
            $avgInventory = $stock->quantity;
            $cogs = SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
                ->where('sale_items.product_id', $stock->product_id)
                ->where('sales.location_id', $stock->location_id)
                ->whereBetween('sales.created_at', [$startDate, $endDate])
                ->sum('sale_items.quantity') * ($stock->product->cost ?? 0);

            $turnoverRatio = $avgInventory > 0 ? $cogs / ($avgInventory * ($stock->product->cost ?? 1)) : 0;
            $daysToSell = $turnoverRatio > 0 ? $days / $turnoverRatio : 999;

            $turnoverData[] = [
                'product_id' => $stock->product_id,
                'product_name' => Financial($stockject->product account->name),
Portal($stock->product->name),
                'current_stock' => $stock->quantity,
                'average_inventory' => $avgInventory,
                'cost_of_goods_sold' => $cogs,
                'turnover_ratio' => $turnoverRatio,
                'days_to_sell' => $daysToSell,
                'turnover_category' => $this->categorizeTurnover($turnoverRatio),
            ];
        }

        return $turnoverData;
    }

    private function categorizeTurnover(float $ratio): string
    {
        if ($ratio >= 12) return 'fast';
        if ($ratio >= 6) return 'normal';
        if ($ratio >= 3) return 'slow';
        return 'very_slow';
    }

    private function identifySlowMovingItems(array $turnoverData): array
    {
        return array_filter($turnoverData, function($item) {
            return in_array($item['turnover_category'], ['slow', 'very_slow']);
        });
    }

    private function identifyFastMovingItems(array $turnoverData): array
    {
        return array_filter($turnoverData, function($item) {
            return $item['turnover_category'] === 'fast';
        });
    }

    private function getInventorySummaryMetrics(?int $locationId): array
    {
        $query = Stock::with('product');
        
        if ($locationId) {
            $query->where('location_id', $locationId);
        }

        $stocks = $query->get();
        
        return [
            'total_products' => $stocks->count(),
            'total_stock_value' => $stocks->sum(function($stock) {
                return $stock->quantity * ($stock->product->cost ?? 0);
            }),
            'low_stock_items' => $stocks->where('quantity', '<=', DB::raw('reorder_level'))->count(),
            'out_of_stock_items' => $stocks->where('quantity', 0)->count(),
            'overstock_items' => $stocks->where('quantity', '>', DB::raw('max_stock'))->count(),
        ];
    }

    private function getInventoryAlerts(?int $locationId): array
    {
        $alerts = [];
        $stockLevels = $this->getCurrentStockLevels(null, $locationId);

        foreach ($stockLevels as $stock) {
            if ($stock['current_quantity'] == 0) {
                $alerts[] = [
                    'type' => 'stock_out',
                    'severity' => 'critical',
                    'message' => "Out of stock: {$stock['product_name']}",
                    'product_id' => $stock['product_id'],
                ];
            } elseif ($stock['current_quantity'] <= $stock['reorder_level']) {
                $alerts[] = [
                    'type' => 'low_stock',
                    'severity' => 'high',
                    'message' => "Low stock: {$stock['product_name']} ({$stock['current_quantity']} remaining)",
                    'product_id' => $stock['product_id'],
                ];
            }
        }

        return $alerts;
    }

    private function getInventoryRecommendations(?int $locationId): array
    {
        $optimization = $this->optimizeInventoryLevels(['location_id' => $locationId]);
        return $optimization['recommendations'] ?? [];
    }

    private function convertPeriodToDays(string $period): int
    {
        return match($period) {
            '7days' => 7,
            '30days' => 30,
            '90days' => 90,
            '1year' => 365,
            default => 30,
        };
    }

    // Additional helper methods would be implemented here...
    private function calculateSeasonalFactors(array $historicalDemand): array { return []; }
    private function calculateForecastConfidence(array $forecast): array { return []; }
    private function analyzeTurnoverTrends(array $turnoverData): array { return []; }
    private function benchmarkTurnoverPerformance(array $turnoverData): array { return []; }
    private function calculateSupplierPerformance(?int $supplierId, string $period): array { return []; }
    private function calculateSupplierReliability(array $performanceData): float { return 0; }
    private function analyzeSupplierCosts(array $performanceData): array { return []; }
    private function rankSuppliers(array $performanceData): array { return []; }
    private function generateSupplierRecommendations(array $performanceData): array { return []; }
    private function calculateInventoryValue(?int $locationId, ?string $category): array { return []; }
    private function analyzeValueBreakdown(array $inventoryValue): array { return []; }
    private function analyzeInventoryAging(array $inventoryValue): array { return []; }
    private function assessObsolescenceRisk(array $inventoryValue): array { return []; }
    private function analyzeValueTrends(array $inventoryValue): array { return []; }
    private function analyzeCustomerDemographics(): array { return []; }
    private function analyzeGeographicDistribution(): array { return []; }
    private function analyzeAgeDistribution(): array { return []; }
    private function analyzeGenderDistribution(): array { return []; }
    private function generateDemographicInsights(array $demographics): array { return []; }
    private function calculateRetentionTrend(): array { return []; }
}
