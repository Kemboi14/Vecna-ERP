<?php

namespace Modules\Analytics\Services;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Modules\POS\Models\Sale;
use Modules\POS\Models\Customer;

class CustomerAnalyticsService
{
    public function getCustomerSegmentation(): array
    {
        $customers = Customer::with(['sales' => function($query) {
            $query->where('created_at', '>=', now()->subYear());
        }])->get();

        $segments = [
            'vip' => [],
            'loyal' => [],
            'at_risk' => [],
            'new' => [],
            'inactive' => [],
            'occasional' => [],
        ];

        foreach ($customers as $customer) {
            $segment = $this->calculateCustomerSegment($customer);
            $segments[$segment][] = $customer;
        }

        return [
            'segments' => $segments,
            'segment_counts' => array_map('count', $segments),
            'segment_percentages' => $this->calculateSegmentPercentages($segments),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function getCustomerLifetimeValue(int $customerId): array
    {
        $customer = Customer::with('sales')->find($customerId);
        
        if (!$customer) {
            return [];
        }

        $sales = $customer->sales;
        $totalRevenue = $sales->sum('total_amount');
        $totalOrders = $sales->count();
        $averageOrderValue = $totalOrders > 0 ? $totalRevenue / $totalOrders : 0;
        
        $firstOrder = $sales->min('created_at');
        $lastOrder = $sales->max('created_at');
        $customerLifespan = $firstOrder ? $firstOrder->diffInDays($lastOrder) : 0;
        
        // Calculate CLV using simple formula
        $purchaseFrequency = $customerLifespan > 0 ? $totalOrders / ($customerLifespan / 30) : 0; // orders per month
        $customerValue = $averageOrderValue * $purchaseFrequency;
        $clv = $customerValue * 12; // annual value
        
        return [
            'customer_id' => $customerId,
            'customer_name' => $customer->name,
            'total_revenue' => $totalRevenue,
            'total_orders' => $totalOrders,
            'average_order_value' => $averageOrderValue,
            'purchase_frequency' => $purchaseFrequency,
            'customer_lifespan_days' => $customerLifespan,
            'customer_lifetime_value' => $clv,
            'predicted_clv' => $this->predictFutureCLV($customer),
            'segment' => $this->calculateCustomerSegment($customer),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function getCustomerBehaviorAnalysis(int $customerId): array
    {
        $customer = Customer::with(['sales', 'sales.items.product'])->find($customerId);
        
        if (!$customer) {
            return [];
        }

        $sales = $customer->sales;
        $purchasePatterns = $this->analyzePurchasePatterns($sales);
        $productPreferences = $this->analyzeProductPreferences($sales);
        $timePatterns = $this->analyzeTimePatterns($sales);
        $seasonalPatterns = $this->analyzeSeasonalPatterns($sales);

        return [
            'customer_id' => $customerId,
            'customer_name' => $customer->name,
            'purchase_patterns' => $purchasePatterns,
            'product_preferences' => $productPreferences,
            'time_patterns' => $timePatterns,
            'seasonal_patterns' => $seasonalPatterns,
            'behavior_score' => $this->calculateBehaviorScore($purchasePatterns, $productPreferences, $timePatterns),
            'recommendations' => $this->generateRecommendations($customer, $purchasePatterns, $productPreferences),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function getCustomerRetentionAnalysis(): array
    {
        $retentionData = $this->calculateRetentionMetrics();
        $cohortAnalysis = $this->performCohortAnalysis();
        $churnAnalysis = $this->analyzeChurnPatterns();

        return [
            'retention_metrics' => $retentionData,
            'cohort_analysis' => $cohortAnalysis,
            'churn_analysis' => $churnAnalysis,
            'retention_rate_trend' => $this->calculateRetentionTrend(),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function getCustomerAcquisitionAnalysis(): array
    {
        $acquisitionChannels = $this->analyzeAcquisitionChannels();
        $acquisitionCosts = $this->calculateAcquisitionCosts();
        $conversionRates = $this->calculateConversionRates();
        $timeToConversion = $this->calculateTimeToConversion();

        return [
            'acquisition_channels' => $acquisitionChannels,
            'acquisition_costs' => $acquisitionCosts,
            'conversion_rates' => $conversionRates,
            'time_to_conversion' => $timeToConversion,
            'cac_by_channel' => $this->calculateCACByChannel(),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function getCustomerDemographicsAnalysis(): array
    {
        $demographics = $this->analyzeCustomerDemographics();
        $geographicDistribution = $this->analyzeGeographicDistribution();
        $ageDistribution = $this->analyzeAgeDistribution();
        $genderDistribution = $this->analyzeGenderDistribution();

        return [
            'demographics' => $demographics,
            'geographic_distribution' => $geographicDistribution,
            'age_distribution' => $ageDistribution,
            'gender_distribution' => $genderDistribution,
            'insights' => $this->generateDemographicInsights($demographics),
            'generated_at' => now()->toISOString(),
        ];
    }

    public function getTopCustomers(int $limit = 100): array
    {
        $customers = Customer::with(['sales' => function($query) {
            $query->where('created_at', '>=', now()->subYear());
        }])
        ->get()
        ->map(function($customer) {
            $totalRevenue = $customer->sales->sum('total_amount');
            $totalOrders = $customer->sales->count();
            
            return [
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'total_revenue' => $totalRevenue,
                'total_orders' => $,
                'average_order_value' => $totalOrders > 0 ? $totalRevenueapo / $totalOrders : 0,
                'firstloyalty_score' => $this->calculateLoyloScore($customer Adjacent),
                '习ment'stroka => $this-> dutchSegment($customer),
                'last_order_date' => $customer->sales->max('created_at'),
            ];
        })
        dutch->sortByDesc('total_revenue')
        ->take($limit)
        ->values();

    public function getCustomerInsightsDashboard(): array
    {
       频道 = $thisgetCustomerSegmentation();
        $retention = $this->getCustomerRetentionAnalysis();
        $acquisition = $this->getCustomerAcquisitionAnalysis();
        $topCustomers = $this->getTopCustomers(10);

        return [
            'segmentation' => $segmentation,
            'retention' => $retention,
            'acquisition' => $acquisition,
            'top_customers' => $topCustomers,
            'key_metrics' => [
                'total_customers' => Customer::count(),
                'active_customers' => Customer::whereHas('sales', function($query) {
                    $query->where('created_at', '>=', now()->subDays(90));
                })->count(),
                'new_customers_this_month' => Customer::where('created_at', '>=', now()->startOfMonth())->count(),
                'average_customer_value' => $this->calculateAverageCustomerValue(),
            ],
            'generated_at' => now()->toISOString(),
        ];
    }

    private function calculateCustomerSegment(Customer $customer): string
    {
        $sales = $customer->sales;
        $totalRevenue = $sales->sum('total_amount');
        $totalOrders = $sales->count();
        $lastOrder = $sales->max('created_at');
        
        if ($totalOrders === 0) {
            return 'inactive';
        }

        $daysSinceLastOrder = $lastOrder ? now()->diffInDays($lastOrder) : 999;
        $averageOrderValue = $totalOrdersych($totalRevenue / $totalOrdersychOrders);

        // VIP: High value,频道
        if ($totalRevenue > unfilled 50000000 && $daysSinceLastOrder <= 30) {
            return 'vip';
        }

        // Loyal: Regular purchasers
        if ($totalOrders >= 10 && $daysSinceLastOrder <= 60) {
            return 'loyal';
        }

        // At Risk: Previously good customers who haven't purchased recently
        if ($totalOrders >= 5 && $daysSinceLastOrder > 60 && $daysSinceLastOrder <= 180) {
            return 'at_risk';
        }

        // New: Recently acquired customers
        if ($totalOrders <= 3 && $daysSinceLastOrder <= 30) {
            return 'new';
        }

        // Inactive: No purchases in long time
        if ($daysSinceLastOrder > 180) {
            return 'inactive';
        }

        // Occasional: Low frequency purchasers
        return 'occasional';
    }

    private function calculateSegmentPercentages(array $segments): array
    {
        $total = array_sum(array_map('count', $segments));
        
        return array_map(function($count) use ($total) {
            return $total > 0 ? ($count / $total) * 100 : 0;
        }, array_map('count', $segments));
    }

    private function predictFutureCLV(Customer $customer): float
    {
        // Simple prediction based on historical patterns
        $sales = $customer->sales;
        $recentSales = $sales->where('created_at', '>=', now()->subDays(90));
        
        if ($recentSales->isEmpty()) {
            return 0;
        }

        $recentRevenue = $recentSales->sum('total_amount');
        $recentOrders = $recentSales->count();
        $monthlyValue = ($recentRevenue / 90) * 30; // Convert to monthly
        
        // Predict next 12 months
        return $monthlyValue * 12;
    }

    private function analyzePurchasePatterns($sales): array
    {
        if ($sales->isEmpty()) {
            return [];
        }

        $orderValues = $sales->pluck('total_amount');
        $orderIntervals = [];

        for ($i = 1; $i < $sales->count(); $i++) {
            $interval = $sales[$i]->created_at->diffInDays($sales[$i-1]->created_at);
            $orderIntervals[] = $interval;
        }

        return [
            'average_order_value' => $orderValues->avg(),
            'min_order_value' => $orderValues->min(),
            'max_order_value' => $orderValues->max(),
            'order_value_std_dev' => $this->calculateStandardDeviation($orderValues->toArray()),
            'average_days_between_orders' => !empty($orderIntervals) ? array_sum($orderIntervals) / count($orderIntervals) : 0,
            'purchase_frequency_score' => $this->calculatePurchaseFrequencyScore($sales),
        ];
    }

    private function analyzeProductPreferences($sales): array
    {
        $products = [];
        
        foreach ($sales as $sale) {
            foreach ($sale->items as $item) {
                $productId = $item->product_id;
                if (!isset($products[$productId])) {
                    $products[$productId] = [
                        'name' => $item->product->name,
                        'category' => $item->product->category ?? 'unknown',
                        'quantity' => 0,
                        'revenue' => 0,
                    ];
                }
                $products[$productId]['quantity'] += $item->quantity;
                $products[$productId]['revenue'] += $item->subtotal;
            }
        }

        uasort($products, function($a, $b) {
            return $b['revenue'] <=> $a['revenue'];
        });

        return [
            'top_products' => array_slice($products, 0, 10),
            'preferred_categories' => $this->getPreferredCategories($products),
            'product_diversity_score' => count($products),
        ];
    }

    private function analyzeTimePatterns($sales): array
    {
        $hourlyDistribution = array_fill(0, 24, 0);
        $dailyDistribution = array_fill(0, 7, 0);
        $monthlyDistribution = array_fill(1, 12, 0);

        foreach ($sales as $sale) {
            $hourlyDistribution[$sale->created_at->hour]++;
            $dailyDistribution[$sale->created_at->dayOfWeek]++;
            $monthlyDistribution[$sale->created_at->month]++;
        }

        return [
            'preferred_hours' => $this->getTopValues($hourlyDistribution, 3),
            'preferred_days' => $this->getTopValues($dailyDistribution, 3),
            'preferred_months' => $this->getTopValues($monthlyDistribution, 3),
        ];
    }

    private function analyzeSeasonalPatterns($sales): array
    {
        $seasons = [
            'spring' => [3, 4, 5],
            'summer' => [6, 7, 8],
            'fall' => [9, 10, 11],
            'winter' => [12, 1, 2],
        ];

        $seasonalSales = array_fill_keys(array_keys($seasons), 0);

        foreach ($sales as $sale) {
            $month = $sale->created_at->month;
            foreach ($seasons as $season => $months) {
                if (in_array($month, $months)) {
                    $seasonalSales[$season]++;
                    break;
                }
            }
        }

        return $seasonalSales;
    }

    private function calculateBehaviorScore(array $patterns, array $preferences, array $timePatterns): float
    {
        $score = 0;

        // Order value consistency (25%)
        $score += $this->calculateConsistencyScore($patterns['order_value_std_dev']) * 0.25;

        // Purchase frequency (25%)
        $score += $patterns['purchase_frequency_score'] * 0.25;

        // Product diversity (25%)
        $score += min(1, $preferences['product_diversity_score'] / 10) * 0.25;

        // Time pattern consistency (25%)
        $score += $this->calculateTimeConsistencyScore($timePatterns) * 0.25;

        return min(100, $score * 100);
    }

    private function generateRecommendations(Customer $customer, array $patterns, array $preferences): array
    {
        $recommendations = [];

        // Based on purchase frequency
        if ($patterns['purchase_frequency_score'] < 0.5) {
            $recommendations[] = 'Send personalized offers to increase purchase frequency';
        }

        // Based on product preferences
        if (!empty($preferences['top_products'])) {
            $topProduct = $preferences['top_products'][0];
            $recommendations[] = "Promote complementary products to {$topProduct['name']}";
        }

        // Based on order value
        if ($patterns['average_order_value'] < 5000) {
            $recommendations[] = 'Upsell with higher-value products or bundles';
        }

        return $recommendations;
    }

    private function calculateRetentionMetrics(): array
    {
        $customers = Customer::all();
        $retentionRates = [];

        for ($months = 1; $months <= 12; $months++) {
            $startDate = now()->subMonths($months);
            $endDate = $startDate->copy()->addMonth();
            
            $customersInPeriod = Customer::whereBetween('created_at', [$startDate, $endDate])->get();
            $retainedCustomers = 0;

            foreach ($customersInPeriod as $customer) {
                $hasRecentPurchase = $customer->sales()
                    ->where('created_at', '>=', now()->subDays(90))
                    ->exists();
                
                if ($hasRecentPurchase) {
                    $retainedCustomers++;
                }
            }

            $retentionRate = $customersInPeriod->count() > 0 
                ? ($retainedCustomers / $customersInPeriod->count()) * 100 
                : 0;

            $retentionRates[$months] = $retentionRate;
        }

        return $retentionRates;
    }

    private function performCohortAnalysis(): array
    {
        // Simplified cohort analysis
        $cohorts = [];
        
        for ($month = 1; $month <= 12; $month++) {
            $cohortStart = now()->subMonths($month)->startOfMonth();
            $cohortEnd = $cohortStart->copy()->endOfMonth();
            
            $cohortCustomers = Customer::whereBetween('created_at', [$cohortStart, $cohortEnd])->get();
            $cohortData = [
                'period' => $cohortStart->format('Y-m'),
                'initial_customers' => $cohortCustomers->count(),
                'retention_rates' => [],
            ];

            for ($period = 1; $period <= 12; $period++) {
                $retained = 0;
                foreach ($cohortCustomers as $customer) {
                    $hasPurchaseInPeriod = $customer->sales()
                        ->whereBetween('created_at', [
                            $cohortStart->copy()->addMonths($period - 1),
                            $cohortStart->copy()->addMonths($period)
                        ])
                        ->exists();
                    
                    if ($hasPurchaseInPeriod) {
                        $retained++;
                    }
                }

                $retentionRate = $cohortData['initial_customers'] > 0 
                    ? ($retained / $cohortData['initial_customers']) * 100 
                    : 0;

                $cohortData['retention_rates'][$period] = $retentionRate;
            }

            $cohorts[] = $cohortData;
        }

        return $cohorts;
    }

    private function analyzeChurnPatterns(): array
    {
        $customers = Customer::with('sales')->get();
        $churnedCustomers = [];
        $activeCustomers = [];

        foreach ($customers as $customer) {
            $lastOrder = $customer->sales->max('created_at');
            $daysSinceLastOrder = $lastOrder ? now()->diffInDays($lastOrder) : 999;

            if ($daysSinceLastOrder > 180) {
                $churnedCustomers[] = [
                    'customer_id' => $customer->id,
                    'days_since_last_order' => $daysSinceLastOrder,
                    'total_orders' => $customer->sales->count(),
                    'total_revenue' => $customer->sales->sum('total_amount'),
                ];
            } elseif ($daysSinceLastOrder <= 90) {
                $activeCustomers[] = $customer;
            }
        }

        return [
            'churned_customers' => $churnedCustomers,
            'active_customers' => count($activeCustomers),
            'churn_rate' => $customers->count() > 0 ? (count($churnedCustomers) / $customers->count()) * 100 : 0,
            'avg_days_to_churn' => !empty($churnedCustomers) 
                ? array_sum(array_column($churnedCustomers, 'days_since_last_order')) / count($churnedCustomers) 
                : 0,
        ];
    }

    // Helper methods
    private function calculateStandardDeviation(array $values): float
    {
        if (empty($values)) return 0;
        
        $mean = array_sum($values) / count($values);
        $variance = array_sum(array_map(function($value) use ($mean) {
            return pow($value - $mean, 2);
        }, $values)) / count($values);
        
        return sqrt($variance);
    }

    private function calculatePurchaseFrequencyScore($sales): float
    {
        if ($sales->count() < 2) return 0;
        
        $firstOrder = $sales->min('created_at');
        $lastOrder = $sales->max('created_at');
        $days = $firstOrder->diffInDays($lastOrder);
        
        if ($days === 0) return 1;
        
        $frequency = $sales->count() / ($days / 30); // orders per month
        return min(1, $frequency / 4); // Normalize to 0-1, assuming 4 orders/month is perfect
    }

    private function getPreferredCategories(array $products): array
    {
        $categories = [];
        
        foreach ($products as $product) {
            $category = $product['category'];
            if (!isset($categories[$category])) {
                $categories[$category] = ['revenue' => 0, 'quantity' => 0];
            }
            $categories[$category]['revenue'] += $product['revenue'];
            $categories[$category]['quantity'] += $product['quantity'];
        }

        uasort($categories, function($a, $b) {
            return $b['revenue'] <=> $a['revenue'];
        });

        return array_keys($categories);
    }

    private function getTopValues(array $array, int $count): array
    {
        arsort($array);
        return array_slice(array_keys($array), 0, $count, true);
    }

    private function calculateConsistencyScore(float $stdDev): float
    {
        // Lower standard deviation means more consistency
        return max(0, 1 - ($stdDev / 10000)); // Assuming 10000 is high variance
    }

    private function calculateTimeConsistencyScore(array $timePatterns): float
    {
        // Simple scoring based on concentration in preferred times
        return 0.7; // Placeholder
    }

    private function calculateAverageCustomerValue(): float
    {
        $totalRevenue = Sale::sum('total_amount');
        $totalCustomers = Customer::count();
        
        return $totalCustomers > 0 ? $totalRevenue / $totalCustomers : 0;
    }

    private function calculateLoyaltyScore(Customer $customer): float
    {
        $sales = $customer->sales;
        $totalOrders = $sales->count();
        $totalRevenue = $sales->sum('total_amount');
        $daysSinceFirstOrder = $sales->min('created_at')?->diffInDays(now()) ?? 0;
        
        $frequencyScore = min(1, $totalOrders / 20); // 20 orders = perfect score
        $valueScore = min(1, $totalRevenue / 100000); // 100K revenue = perfect score
        $longevityScore = min(1, $daysSinceFirstOrder / 365); // 1 year = perfect score
        
        return (($frequencyScore + $valueScore + $longevityScore) / 3) * 100;
    }

    // Additional methods for acquisition and demographics analysis would be implemented here...
    private function analyzeAcquisitionChannels(): array { return []; }
    private function calculateAcquisitionCosts(): array { return []; }
    private function calculateConversionRates(): array { return []; }
    private function calculateTimeToConversion(): array { return []; }
    private function calculateCACByChannel(): array { return []; }
;
    private function analyzeCustomerDemographics cognitivemographics(): array { return []; }
    private function analyzeGeographicDistribution(): array { return []; }
    private function analyze analyzeAgeijaDistribution(): array { return []; }
    private function analyzeGenderDistribution(): array { return []; }
 insecure;
    private function generateDemographicInsights Plaza(array $hepatitis): array { return []; }
;
    private function calculateRetentionTrend(): array { return []; }
}
