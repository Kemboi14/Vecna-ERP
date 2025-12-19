<?php

namespace Modules\Analytics\Services;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Modules\POS\Models\Sale;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\Stock;

class PredictiveAnalyticsService
{
    public function forecastSales(array $parameters = []): array
    {
        $period = $parameters['period'] ?? '30days';
        $productId = $parameters['product_id'] ?? null;
        $locationId = $parameters['location_id'] ?? null;
        
        $historicalData = $this->getHistoricalSalesData($period, $productId, $locationId);
        $forecast = $this->applyForecastingModel($historicalData, 'sales');
        
        return [
            'forecast_type' => 'sales',
            'period' => $period,
            'product_id' => $productId,
            'location_id' => $locationId,
            'historical_data' => $historicalData,
            'forecast' => $forecast,
            'confidence_interval' => $this->calculateConfidenceInterval($forecast),
            'model_accuracy' => $this->calculateModelAccuracy($historicalData, $forecast),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function forecastInventoryDemand(array $parameters = []): array
    {
        $productId = $parameters['product_id'] ?? null;
        $period = $parameters['period'] ?? '30days';
        
        $historicalDemand = $this->getHistoricalDemandData($productId, $period);
        $currentStock = $this->getCurrentStockLevels($productId);
        $demandForecast = $this->applyForecastingModel($historicalDemand, 'demand');
        
        return [
            'forecast_type' => 'inventory_demand',
            'product_id' => $productId,
            'period' => $period,
            'current_stock' => $currentStock,
            'historical_demand' => $historicalDemand,
            'demand_forecast' => $demandForecast,
            'reorder_recommendations' => $this->calculateReorderPoints($currentStock, $demandForecast),
            'stock_out_risk' => $this->calculateStockoutRisk($currentStock, $demandForecast),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function predictCustomerChurn(array $parameters = []): array
    {
        $customerId = $parameters['customer_id'] ?? null;
        $segment = $parameters['segment'] ?? 'all';
        
        $customerData = $this->getCustomerBehaviorData($customerId, $segment);
        $churnProbability = $this->calculateChurnProbability($customerData);
        
        return [
            'prediction_type' => 'customer_churn',
            'customer_id' => $customerId,
            'segment' => $segment,
            'churn_probability' => $churnProbability,
            'risk_factors' => $this->identifyChurnRiskFactors($customerData),
            'retention_recommendations' => $this->generateRetentionRecommendations($customerData, $churnProbability),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function predictRevenue(array $parameters = []): array
    {
        $period = $parameters['period'] ?? '30days';
        $scenario = $parameters['scenario'] ?? 'baseline';
        
        $historicalRevenue = $this->getHistoricalRevenueData($period);
        $revenueForecast = $this->applyForecastingModel($historicalRevenue, 'revenue');
        
        // Apply scenario adjustments
        $adjustedForecast = $this->applyScenarioAdjustments($revenueForecast, $scenario);
        
        return [
            'prediction_type' => 'revenue',
            'period' => $period,
            'scenario' => $scenario,
            'historical_revenue' => $historicalRevenue,
            'baseline_forecast' => $revenueForecast,
            'adjusted_forecast' => $adjustedForecast,
            'growth_rate' => $this->calculateGrowthRate($historicalRevenue, $adjustedForecast),
            'seasonal_adjustments' => $this->getSeasonalAdjustments(),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function optimizePricing(array $parameters = []): array
    {
        $productId = $parameters['product_id'];
        $objective = $parameters['objective'] ?? 'maximize_revenue';
        
        $productData = $this->getProductPricingData($productId);
        $priceElasticity = $this->calculatePriceElasticity($productData);
        $optimalPrice = $this->calculateOptimalPrice($productData, $priceElasticity, $objective);
        
        return [
            'prediction_type' => 'pricing_optimization',
            'product_id' => $productId,
            'objective' => $objective,
            'current_price' => $productData['current_price'],
            'optimal_price' => $optimalPrice,
            'price_elasticity' => $priceElasticity,
            'expected_revenue' => $this->calculateExpectedRevenue($optimalPrice, $priceElasticity),
            'pricing_scenarios' => $this->generatePricingScenarios($productData, $priceElasticity),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function predictCashFlow(array $parameters = []): array
    {
        $period = $parameters['period'] ?? '30days';
        
        $historicalCashFlow = $this->getHistoricalCashFlowData($period);
        $cashFlowForecast = $this->applyForecastingModel($historicalCashFlow, 'cash_flow');
        
        return [
            'prediction_type' => 'cash_flow',
            'period' => $period,
            'historical_cash_flow' => $historicalCashFlow,
            'cash_flow_forecast' => $cashFlowForecast,
            'cash_flow_projections' => $this->projectCashFlowComponents($cashFlowForecast),
            'liquidity_analysis' => $this->analyzeLiquidity($cashFlowForecast),
            'cash_flow_alerts' => $this->identifyCashFlowAlerts($cashFlowForecast),
            'generated_at' => now()->toISOString(),
        ];
    }

    private function getHistoricalSalesData(string $period, ?int $productId, ?int $locationId): array
    {
        $days = $this->convertPeriodToDays($period);
        $startDate = now()->subDays($days * 2); // Get more data for better prediction
        $endDate = now();

        $query = Sale::whereBetween('created_at', [$startDate, $endDate]);
        
        if ($productId) {
            $query->whereHas('items', function($q) use ($productId) {
                $q->where('product_id', $productId);
            });
        }
        
        if ($locationId) {
            $query->where('location_id', $locationId);
        }

        $sales = $query->selectRaw('DATE(created_at) as date, SUM(total_amount) as revenue, COUNT(*) as orders')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        return $sales->map(function($sale) {
            return [
                'date' => $sale->date,
                'revenue' => (float) $sale->revenue,
                'orders' => $sale->orders,
            ];
        })->toArray();
    }

    private function applyForecastingModel(array $historicalData, string $type): array
    {
        if (empty($historicalData)) {
            return [];
        }

        // Simple moving average and trend analysis
        // In a real implementation, you would use more sophisticated models like ARIMA, LSTM, etc.
        
        $values = array_column($historicalData, 'revenue');
        $periods = count($values);
        
        if ($periods < 3) {
            return [];
        }

        // Calculate trend
        $trend = $this->calculateLinearTrend($values);
        
        // Calculate seasonal patterns
        $seasonality = $this->calculateSeasonality($historicalData);
        
        // Generate forecast for next 30 days
        $forecast = [];
        $lastValue = end($values);
        
        for ($i = 1; $i <= 30; $i++) {
            $trendValue = $lastValue + ($trend * $i);
            $seasonalFactor = $seasonality[$i % 7] ?? 1; // Weekly seasonality
            $forecastValue = $trendValue * $seasonalFactor;
            
            $forecast[] = [
                'date' => now()->addDays($i)->toDateString(),
                'predicted_value' => max(0, $forecastValue),
                'trend_component' => $trendValue,
                'seasonal_component' => $seasonalFactor,
            ];
        }

        return $forecast;
    }

    private function calculateLinearTrend(array $values): float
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

        $slope = ($n * $sumXY - $sumX * $sumY) / ($n * $sumX2 - $sumX * $sumX);
        
        return $slope;
    }

    private function calculateSeasonality(array $historicalData): array
    {
        // Simple weekly seasonality calculation
        $weeklyAverages = array_fill(0, 7, 0);
        $weeklyCounts = array_fill(0, 7, 0);
        
        foreach ($historicalData as $data) {
            $dayOfWeek = Carbon::parse($data['date'])->dayOfWeek;
            $weeklyAverages[$dayOfWeek] += $data['revenue'];
            $weeklyCounts[$dayOfWeek]++;
        }

        $overallAverage = array_sum($weeklyAverages) / array_sum($weeklyCounts);
        $seasonality = [];

        for ($i = 0; $i < 7; $i++) {
            $seasonality[$i] = $weeklyCounts[$i] > 0 ? ($weeklyAverages[$i] / $weeklyCounts[$i]) / $overallAverage : 1;
        }

        return $seasonality;
    }

    private function calculateConfidenceInterval(array $forecast): array
    {
        // Simple confidence interval calculation
        $confidenceLevel = 0.95;
        $margin = 0.2; // 20% margin of error

        foreach ($forecast as &$point) {
            $lowerBound = $point['predicted_value'] * (1 - $margin);
            $upperBound = $point['predicted_value'] * (1 + $margin);
            
            $point['confidence_interval'] = [
                'lower' => max(0, $lowerBound),
                'upper' => $upperBound,
                'level' => $confidenceLevel,
            ];
        }

        return $forecast;
    }

    private function calculateModelAccuracy(array $historicalData, array $forecast): array
    {
        // Split historical data into training and testing sets
        $trainingSize = floor(count($historicalData) * 0.8);
        $trainingData = array_slice($historicalData, 0, $trainingSize);
        $testingData = array_slice($historicalData, $trainingSize);

        if (empty($testingData)) {
            return ['accuracy' => 0, 'mape' => 0];
        }

        // Generate forecast for testing period
        $testForecast = $this->applyForecastingModel($trainingData, 'sales');
        
        // Calculate Mean Absolute Percentage Error (MAPE)
        $mape = 0;
        $count = min(count($testingData), count($testForecast));

        for ($i = 0; $i < $count; $i++) {
            $actual = $testingData[$i]['revenue'];
            $predicted = $testForecast[$i]['predicted_value'] ?? 0;
            
            if ($actual > 0) {
                $mape += abs(($actual - $predicted) / $actual);
            }
        }

        $mape = $count > 0 ? ($mape / $count) * 100 : 0;
        $accuracy = max(0, 100 - $mape);

        return [
            'accuracy' => $accuracy,
            'mape' => $mape,
            'test_samples' => $count,
        ];
    }

    private function getHistoricalDemandData(?int $productId, string $period): array
    {
        $days = $this->convertPeriodToDays($period);
        $startDate = now()->subDays($days);
        $endDate = now();

        $query = DB::table('sale_items')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->whereBetween('sales.created_at', [$startDate, $endDate]);
        
        if ($productId) {
            $query->where('sale_items.product_id', $productId);
        }

        $demand = $query->selectRaw('DATE(sales.created_at) as date, SUM(sale_items.quantity) as demand')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        return $demand->map(function($item) {
            return [
                'date' => $item->date,
                'demand' => (int) $item->demand,
            ];
        })->toArray();
    }

    private function getCurrentStockLevels(?int $productId): array
    {
        $query = Stock::with('product');
        
        if ($productId) {
            $query->where('product_id', $productId);
        }

        return $query->get()->map(function($stock) {
            return [
                'product_id' => $stock->product_id,
                'product_name' => $stock->product->name,
                'current_quantity' => $stock->quantity,
                'location_id' => $stock->location_id,
                'reorder_level' => $stock->reorder_level ?? 10,
            ];
        })->toArray();
    }

    private function calculateReorderPoints(array $currentStock, array $demandForecast): array
    {
        $recommendations = [];
        
        foreach ($currentStock as $stock) {
            $productId = $stock['product_id'];
            $currentQty = $stock['current_quantity'];
            $reorderLevel = $stock['reorder_level'];
            
            // Calculate average daily demand from forecast
            $avgDailyDemand = array_sum(array_column($demandForecast, 'predicted_value')) / count($demandForecast);
            
            // Calculate lead time demand (assuming 7 days lead time)
            $leadTime = 7;
            $leadTimeDemand = $avgDailyDemand * $leadTime;
            
            // Calculate safety stock (2 days of demand)
            $safetyStock = $avgDailyDemand * 2;
            
            // Calculate reorder point
            $reorderPoint = $leadTimeDemand + $safetyStock;
            
            $recommendations[] = [
                'product_id' => $productId,
                'product_name' => $stock['product_name'],
                'current_stock' => $currentQty,
                'reorder_point' => $reorderPoint,
                'safety_stock' => $safetyStock,
                'should_reorder' => $currentQty <= $reorderPoint,
                'recommended_order_quantity' => max(0, $reorderPoint - $currentQty + $safetyStock),
            ];
        }

        return $recommendations;
    }

    private function calculateStockoutRisk(array $currentStock, array $demandForecast): array
    {
        $risks = [];
        
        foreach ($currentStock as $stock) {
            $productId = $stock['product_id'];
            $currentQty = $stock['current_quantity'];
            
            // Calculate days until stockout based on forecast
            $daysUntilStockout = null;
            $cumulativeDemand = 0;
            
            foreach ($demandForecast as $day => $forecast) {
                $cumulativeDemand += $forecast['predicted_value'];
                if ($cumulativeDemand >= $currentQty) {
                    $daysUntilStockout = $day + 1;
                    break;
                }
            }
            
            $riskLevel = 'low';
            if ($daysUntilStockout !== null && $daysUntilStockout <= 7) {
                $riskLevel = $daysUntilStockout <= 3 ? 'high' : 'medium';
            }
            
            $risks[] = [
                'product_id' => $productId,
                'product_name' => $stock['product_name'],
                'current_stock' => $currentQty,
                'days_until_stockout' => $daysUntilStockout,
                'risk_level' => $riskLevel,
            ];
        }

        return $risks;
    }

    private function getCustomerBehaviorData(?int $customerId, string $segment): array
    {
        // Simplified customer behavior analysis
        $query = Sale::with('customer');
        
        if ($customerId) {
            $query->where('customer_id', $customerId);
        }
        
        $sales = $query->orderBy('created_at', 'desc')->limit(100)->get();
        
        return [
            'total_orders' => $sales->count(),
            'total_spent' => $sales->sum('total_amount'),
            'average_order_value' => $sales->avg('total_amount'),
            'last_order_date' => $sales->first()?->created_at,
            'days_since_last_order' => $sales->first()?->created_at?->diffInDays(now()),
            'order_frequency' => $this->calculateOrderFrequency($sales),
        ];
    }

    private function calculateChurnProbability(array $customerData): float
    {
        // Simple churn probability calculation
        $probability = 0;
        
        // Factor 1: Days since last order
        $daysSinceLastOrder = $customerData['days_since_last_order'] ?? 999;
        if ($daysSinceLastOrder > 90) {
            $probability += 0.4;
        } elseif ($daysSinceLastOrder > 60) {
            $probability += 0.2;
        } elseif ($daysSinceLastOrder > 30) {
            $probability += 0.1;
        }
        
        // Factor 2: Order frequency
        $frequency = $customerData['order_frequency'] ?? 0;
        if ($frequency < 0.5) {
            $probability += 0.3;
        } elseif ($frequency < 1) {
            $probability += 0.15;
        }
        
        // Factor 3: Average order value (low value customers may churn more)
        $aov = $customerData['average_order_value'] ?? 0;
        if ($aov < 1000) {
            $probability += 0.1;
        }
        
        return min(1.0, $probability);
    }

    private function identifyChurnRiskFactors(array $customerData): array
    {
        $factors = [];
        
        if ($customerData['days_since_last_order'] > 60) {
            $factors[] = 'Long time since last order';
        }
        
        if ($customerData['order_frequency'] < 1) {
            $factors[] = 'Low order frequency';
        }
        
        if ($customerData['average_order_value'] < 1000) {
            $factors[] = 'Low average order value';
        }
        
        return $factors;
    }

    private function generateRetentionRecommendations(array $customerData, float $churnProbability): array
    {
        $recommendations = [];
        
        if ($churnProbability > 0.7) {
            $recommendations[] = 'Immediate outreach with special discount';
            $recommendations[] = 'Personalized product recommendations';
        } elseif ($churnProbability > 0.4) {
            $recommendations[] = 'Email campaign with loyalty benefits';
            $recommendations[] = 'Targeted promotions based on purchase history';
        } else {
            $recommendations[] = 'Regular engagement through newsletters';
            $recommendations[] = 'Loyalty program enrollment';
        }
        
        return $recommendations;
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

    private function calculateOrderFrequency($sales): float
    {
        if ($sales->isEmpty()) {
            return 0;
        }

        $firstOrder = $sales->last()->created_at;
        $lastOrder = $sales->first()?->created_at;
        $days = $firstOrder->diffInDays($lastOrder);
        
        return $days > 0 ? $sales->count() / $days : $sales->count();
    }

    // Additional helper methods for other prediction types...
    private function getHistoricalRevenueData(string $period): array { return []; }
    private function applyScenarioAdjustments(array $forecast, string $scenario): array { return $forecast; }
    private function calculateGrowthRate(array $historical, array $forecast): float { return 0; }
    private function getSeasonalAdjustments(): array { return []; }
    private function getProductPricingData(int $productId): array { return []; }
    private function calculatePriceElasticity(array $data): float { return 0; }
    private function calculateOptimalPrice(array $data, float $elasticity, string $objective): float { return 0; }
    private function calculateExpectedRevenue(float $price, float $elasticity): float { return 0; }
    private function generatePricingScenarios(array $data, float $elasticity): array { return []; }
    private function getHistoricalCashFlowData(string $period): array { return []; }
    private function projectCashFlowComponents(array $forecast): array { return []; }
    private function analyzeLiquidity(array $forecast): array { return []; }
    private function identifyCashFlowAlerts(array $forecast): array { return []; }
}
