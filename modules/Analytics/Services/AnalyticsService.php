<?php

namespace Modules\Analytics\Services;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Modules\POS\Models\Sale;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\Expense;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\Stock;

class AnalyticsService
{
    /**
     * Get the appropriate database connection for analytics data.
     * In testing, use the default connection. In production, use central.
     */
    protected function getConnection(): string
    {
        return app()->environment('testing') ? config('database.default') : 'central';
    }

    public function storeMetric(array $data): void
    {
        // Use appropriate database connection for analytics data warehouse
        DB::connection($this->getConnection())->table('analytics_data_warehouse')->insert([
            'entity_type' => $data['entity_type'] ?? 'system',
            'entity_id' => $data['entity_id'] ?? 0,
            'metric_name' => $data['metric_name'] ?? '',
            'metric_value' => $data['value'] ?? 0,
            'dimensions' => isset($data['dimensions']) ? json_encode($data['dimensions']) : json_encode([]),
            'period_type' => $data['period'] ?? 'daily',
            'period_date' => $data['date'] ?? now()->toDateString(),
            'calculated_at' => now(),
            'tenant_id' => tenant()?->id,
        ]);
    }
    public function calculateMetric(string $metricName, Carbon $startDate, Carbon $endDate, array $filters = []): array
    {
        return match($metricName) {
            'total_revenue' => $this->calculateTotalRevenue($startDate, $endDate, $filters),
            'total_expenses' => $this->calculateTotalExpenses($startDate, $endDate, $filters),
            'net_profit' => $this->calculateNetProfit($startDate, $endDate, $filters),
            'gross_profit_margin' => $this->calculateGrossProfitMargin($startDate, $endDate, $filters),
            'total_sales' => $this->calculateTotalSales($startDate, $endDate, $filters),
            'average_order_value' => $this->calculateAverageOrderValue($startDate, $endDate, $filters),
            'inventory_turnover' => $this->calculateInventoryTurnover($startDate, $endDate, $filters),
            'customer_acquisition' => $this->calculateCustomerAcquisition($startDate, $endDate, $filters),
            'cash_flow' => $this->calculateCashFlow($startDate, $endDate, $filters),
            'product_performance' => $this->calculateProductPerformance($startDate, $endDate, $filters),
            default => [],
        };
    }

    public function storeMetricData(string $entityType, int $entityId, string $metricName, float $value, array $dimensions = [], string $periodType = 'daily', Carbon $periodDate = null): void
    {
        $periodDate = $periodDate ?: now();
        
        // Use appropriate database connection for analytics data warehouse
        DB::connection($this->getConnection())->table('analytics_data_warehouse')->insert([
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'metric_name' => $metricName,
            'metric_value' => $value,
            'dimensions' => json_encode($dimensions),
            'period_type' => $periodType,
            'period_date' => $periodDate->toDateString(),
            'calculated_at' => now(),
            'tenant_id' => tenant()?->id,
        ]);
    }

    public function getMetricData(string $metricName, Carbon $startDate, Carbon $endDate, array $dimensions = []): \Illuminate\Support\Collection
    {
        // Use appropriate database connection for analytics data warehouse
        $query = DB::connection($this->getConnection())->table('analytics_data_warehouse')
            ->where('metric_name', $metricName)
            ->whereBetween('period_date', [$startDate->toDateString(), $endDate->toDateString()]);

        // Enforce tenant isolation
        if (tenant()) {
            $query->where('tenant_id', tenant()->id);
        }

        if (!empty($dimensions)) {
            foreach ($dimensions as $key => $value) {
                $query->whereJsonContains('dimensions->' . $key, $value);
            }
        }

        return $query->orderBy('period_date')->get();
    }

    public function generateTimeSeriesData(string $metricName, Carbon $startDate, Carbon $endDate, string $periodType = 'daily'): array
    {
        $data = $this->getMetricData($metricName, $startDate, $endDate);
        
        return $data->map(function($item) {
            return [
                'date' => $item->period_date,
                'value' => (float) $item->metric_value,
                'dimensions' => json_decode($item->dimensions, true),
            ];
        })->toArray();
    }

    private function calculateTotalRevenue(Carbon $startDate, Carbon $endDate, array $filters): array
    {
        $query = Sale::whereBetween('created_at', [$startDate, $endDate]);
        
        if (isset($filters['location_id'])) {
            $query->where('location_id', $filters['location_id']);
        }

        $totalRevenue = $query->sum('total_amount');
        
        return [
            'value' => $totalRevenue,
            'currency' => 'KES',
            'period' => $startDate->toDateString() . ' to ' . $endDate->toDateString(),
        ];
    }

    private function calculateTotalExpenses(Carbon $startDate, Carbon $endDate, array $filters): array
    {
        $query = Expense::whereBetween('expense_date', [$startDate, $endDate]);
        
        if (isset($filters['category_id'])) {
            $query->where('expense_category_id', $filters['category_id']);
        }

        $totalExpenses = $query->sum('amount');
        
        return [
            'value' => $totalExpenses,
            'currency' => 'KES',
            'period' => $startDate->toDateString() . ' to ' . $endDate->toDateString(),
        ];
    }

    private function calculateNetProfit(Carbon $startDate, Carbon $endDate, array $filters): array
    {
        $revenue = $this->calculateTotalRevenue($startDate, $endDate, $filters)['value'];
        $expenses = $this->calculateTotalExpenses($startDate, $endDate, $filters)['value'];
        $netProfit = $revenue - $expenses;
        
        return [
            'value' => $netProfit,
            'currency' => 'KES',
            'period' => $startDate->toDateString() . ' to ' . $endDate->toDateString(),
        ];
    }

    private function calculateGrossProfitMargin(Carbon $startDate, Carbon $endDate, array $filters): array
    {
        $revenue = $this->calculateTotalRevenue($startDate, $endDate, $filters)['value'];
        $costOfGoods = $this->calculateCostOfGoodsSold($startDate, $endDate, $filters);
        $grossProfit = $revenue - $costOfGoods;
        $margin = $revenue > 0 ? ($grossProfit / $revenue) * 100 : 0;
        
        return [
            'value' => $margin,
            'unit' => '%',
            'period' => $startDate->toDateString() . ' to ' . $endDate->toDateString(),
        ];
    }

    private function calculateTotalSales(Carbon $startDate, Carbon $endDate, array $filters): array
    {
        $query = Sale::whereBetween('created_at', [$startDate, $endDate]);
        
        if (isset($filters['location_id'])) {
            $query->where('location_id', $filters['location_id']);
        }

        $totalSales = $query->count();
        
        return [
            'value' => $totalSales,
            'unit' => 'count',
            'period' => $startDate->toDateString() . ' to ' . $endDate->toDateString(),
        ];
    }

    private function calculateAverageOrderValue(Carbon $startDate, Carbon $endDate, array $filters): array
    {
        $query = Sale::whereBetween('created_at', [$startDate, $endDate]);
        
        if (isset($filters['location_id'])) {
            $query->where('location_id', $filters['location_id']);
        }

        $totalRevenue = $query->sum('total_amount');
        $totalOrders = $query->count();
        $aov = $totalOrders > 0 ? $totalRevenue / $totalOrders : 0;
        
        return [
            'value' => $aov,
            'currency' => 'KES',
            'period' => $startDate->toDateString() . ' to ' . $endDate->toDateString(),
        ];
    }

    private function calculateInventoryTurnover(Carbon $startDate, Carbon $endDate, array $filters): array
    {
        $cogs = $this->calculateCostOfGoodsSold($startDate, $endDate, $filters);
        $averageInventory = $this->calculateAverageInventory($startDate, $endDate, $filters);
        $turnover = $averageInventory > 0 ? $cogs / $averageInventory : 0;
        
        return [
            'value' => $turnover,
            'unit' => 'ratio',
            'period' => $startDate->toDateString() . ' to ' . $endDate->toDateString(),
        ];
    }

    private function calculateCustomerAcquisition(Carbon $startDate, Carbon $endDate, array $filters): array
    {
        // Simplified customer acquisition based on unique customers in sales
        $query = Sale::whereBetween('created_at', [$startDate, $endDate]);
        
        if (isset($filters['location_id'])) {
            $query->where('location_id', $filters['location_id']);
        }

        $uniqueCustomers = $query->distinct('customer_id')->count('customer_id');
        
        return [
            'value' => $uniqueCustomers,
            'unit' => 'count',
            'period' => $startDate->toDateString() . ' to ' . $endDate->toDateString(),
        ];
    }

    private function calculateCashFlow(Carbon $startDate, Carbon $endDate, array $filters): array
    {
        $cashInflows = Sale::whereBetween('created_at', [$startDate, $endDate])
            ->where('payment_method', 'cash')
            ->sum('total_amount');
            
        $cashOutflows = Expense::whereBetween('expense_date', [$startDate, $endDate])
            ->where('payment_method', 'cash')
            ->sum('amount');
            
        $netCashFlow = $cashInflows - $cashOutflows;
        
        return [
            'value' => $netCashFlow,
            'currency' => 'KES',
            'period' => $startDate->toDateString() . ' to ' . $endDate->toDateString(),
        ];
    }

    private function calculateProductPerformance(Carbon $startDate, Carbon $endDate, array $filters): array
    {
        $productPerformance = DB::table('sale_items')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->join('products', 'sale_items.product_id', '=', 'products.id')
            ->whereBetween('sales.created_at', [$startDate, $endDate])
            ->select([
                'products.name',
                DB::raw('SUM(sale_items.quantity) as total_quantity'),
                DB::raw('SUM(sale_items.subtotal) as total_revenue'),
                DB::raw('AVG(sale_items.unit_price) as average_price'),
            ])
            ->groupBy('products.id', 'products.name')
            ->orderBy('total_revenue', 'desc')
            ->get();

        return [
            'data' => $productPerformance->toArray(),
            'period' => $startDate->toDateString() . ' to ' . $endDate->toDateString(),
        ];
    }

    private function calculateCostOfGoodsSold(Carbon $startDate, Carbon $endDate, array $filters): float
    {
        // Simplified COGS calculation - would need actual cost data
        return 0;
    }

    private function calculateAverageInventory(Carbon $startDate, Carbon $endDate, array $filters): float
    {
        // Simplified average inventory calculation
        return Stock::sum('quantity');
    }

    public function batchCalculateMetrics(Carbon $startDate, Carbon $endDate): void
    {
        $metrics = [
            'total_revenue',
            'total_expenses',
            'net_profit',
            'gross_profit_margin',
            'total_sales',
            'average_order_value',
            'inventory_turnover',
            'customer_acquisition',
            'cash_flow',
        ];

        foreach ($metrics as $metric) {
            $result = $this->calculateMetric($metric, $startDate, $endDate);
            
            $this->storeMetricData(
                'system',
                1,
                $metric,
                $result['value'] ?? 0,
                [
                    'currency' => $result['currency'] ?? null,
                    'unit' => $result['unit'] ?? null,
                    'period' => $result['period'] ?? null,
                ],
                'daily',
                $startDate
            );
        }
    }

    public function getKPIDashboardData(Carbon $startDate, Carbon $endDate): array
    {
        $kpis = [
            'total_revenue' => $this->calculateMetric('total_revenue', $startDate, $endDate),
            'net_profit' => $this->calculateMetric('net_profit', $startDate, $endDate),
            'gross_profit_margin' => $this->calculateMetric('gross_profit_margin', $startDate, $endDate),
            'total_sales' => $this->calculateMetric('total_sales', $startDate, $endDate),
            'average_order_value' => $this->calculateMetric('average_order_value', $startDate, $endDate),
            'inventory_turnover' => $this->calculateMetric('inventory_turnover', $startDate, $endDate),
        ];

        return [
            'period' => $startDate->toDateString() . ' to ' . $endDate->toDateString(),
            'kpis' => $kpis,
            'trends' => $this->getTrendData($startDate, $endDate),
        ];
    }

    private function getTrendData(Carbon $startDate, Carbon $endDate): array
    {
        $previousPeriod = [
            'start' => $startDate->copy()->subDays($startDate->diffInDays($endDate)),
            'end' => $startDate->copy()->subDay(),
        ];

        $currentRevenue = $this->calculateMetric('total_revenue', $startDate, $endDate)['value'] ?? 0;
        $previousRevenue = $this->calculateMetric('total_revenue', $previousPeriod['start'], $previousPeriod['end'])['value'] ?? 0;

        $revenueGrowth = $previousRevenue > 0 ? (($currentRevenue - $previousRevenue) / $previousRevenue) * 100 : 0;

        return [
            'revenue_growth' => $revenueGrowth,
            'period_comparison' => [
                'current' => [
                    'start' => $startDate->toDateString(),
                    'end' => $endDate->toDateString(),
                    'revenue' => $currentRevenue,
                ],
                'previous' => [
                    'start' => $previousPeriod['start']->toDateString(),
                    'end' => $previousPeriod['end']->toDateString(),
                    'revenue' => $previousRevenue,
                ],
            ],
        ];
    }
}
