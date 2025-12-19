<?php

namespace Modules\Analytics\Services;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Modules\Analytics\Models\AnalyticsReport;
use Modules\Analytics\Models\AnalyticsMetric;

class ReportService
{
    public function createReport(array $reportData): AnalyticsReport
    {
        return AnalyticsReport::create([
            'name' => $reportData['name'],
            'slug' => $reportData['slug'],
            'description' => $reportData['description'] ?? null,
            'category' => $reportData['category'],
            'report_config' => $reportData['report_config'] ?? [],
            'data_sources' => $reportData['data_sources'] ?? [],
            'filters' => $reportData['filters'] ?? [],
            'export_options' => $reportData['export_options'] ?? ['formats' => ['pdf', 'excel', 'csv']],
            'schedule_type' => $reportData['schedule_type'] ?? null,
            'schedule_config' => $reportData['schedule_config'] ?? null,
            'recipients' => $reportData['recipients'] ?? [],
            'is_public' => $reportData['is_public'] ?? false,
            'is_active' => $reportData['is_active'] ?? true,
            'created_by' => auth()->id(),
            'tenant_id' => tenant()?->id,
        ]);
    }

    public function generateReport(AnalyticsReport $report, array $parameters = []): array
    {
        $reportConfig = $report->getReportConfig();
        $dataSources = $report->getDataSources();
        $filters = array_merge($report->getFilters(), $parameters['filters'] ?? []);

        $reportData = [
            'report_info' => [
                'id' => $report->id,
                'name' => $report->name,
                'description' => $report->description,
                'category' => $report->category,
                'generated_at' => now()->toISOString(),
                'parameters' => $parameters,
            ],
            'data' => [],
            'summary' => [],
            'charts' => [],
        ];

        foreach ($dataSources as $dataSource) {
            $data = $this->fetchReportData($dataSource, $filters, $parameters);
            $reportData['data'][$dataSource['name']] = $data;
            
            if ($dataSource['include_summary'] ?? true) {
                $reportData['summary'][$dataSource['name']] = $this->generateDataSummary($data, $dataSource);
            }
            
            if ($dataSource['chart_config'] ?? null) {
                $reportData['charts'][$dataSource['name']] = $this->generateChartData($data, $dataSource['chart_config']);
            }
        }

        // Apply report-level transformations
        $reportData = $this->applyReportTransformations($reportData, $reportConfig);

        return $reportData;
    }

    public function exportReport(AnalyticsReport $report, string $format, array $parameters = []): string
    {
        $reportData = $this->generateReport($report, $parameters);
        
        switch ($format) {
            case 'pdf':
                return $this->exportToPDF($report, $reportData);
            case 'excel':
                return $this->exportToExcel($report, $reportData);
            case 'csv':
                return $this->exportToCSV($report, $reportData);
            case 'json':
                return $this->exportToJSON($reportData);
            default:
                throw new \InvalidArgumentException("Unsupported export format: {$format}");
        }
    }

    public function scheduleReport(AnalyticsReport $report): void
    {
        if (!$report->isScheduled()) {
            return;
        }

        $scheduleConfig = $report->getScheduleConfig();
        $recipients = $report->getRecipients();

        // Create scheduled job
        $jobData = [
            'report_id' => $report->id,
            'schedule_type' => $report->getScheduleType(),
            'schedule_config' => $scheduleConfig,
            'recipients' => $recipients,
            'next_run' => $report->getNextRun(),
        ];

        DB::table('scheduled_reports')->insert($jobData);
    }

    public function getReportTemplates(): array
    {
        return [
            'sales_summary' => [
                'name' => 'Sales Summary Report',
                'description' => 'Comprehensive sales performance overview',
                'category' => 'sales',
                'data_sources' => [
                    [
                        'name' => 'sales_metrics',
                        'query' => 'sales_summary',
                        'include_summary' => true,
                        'chart_config' => [
                            'type' => 'line',
                            'x_axis' => 'date',
                            'y_axis' => 'revenue',
                        ],
                    ],
                ],
                'filters' => [
                    'date_range' => ['type' => 'date_range', 'required' => true],
                    'location' => ['type' => 'select', 'required' => false],
                ],
            ],
            'financial_performance' => [
                'name' => 'Financial Performance Report',
                'description' => 'Detailed financial metrics and analysis',
                'category' => 'financial',
                'data_sources' => [
                    [
                        'name' => 'revenue_analysis',
                        'query' => 'revenue_by_period',
                        'include_summary' => true,
                    ],
                    [
                        'name' => 'expense_analysis',
                        'query' => 'expenses_by_category',
                        'include_summary' => true,
                    ],
                ],
                'filters' => [
                    'date_range' => ['type' => 'date_range', 'required' => true],
                    'account_type' => ['type' => 'select', 'required' => false],
                ],
            ],
            'inventory_status' => [
                'name' => 'Inventory Status Report',
                'description' => 'Current inventory levels and movements',
                'category' => 'inventory',
                'data_sources' => [
                    [
                        'name' => 'stock_levels',
                        'query' => 'current_stock',
                        'include_summary' => true,
                    ],
                    [
                        'name' => 'stock_movements',
                        'query' => 'stock_transactions',
                        'include_summary' => true,
                    ],
                ],
                'filters' => [
                    'location' => ['type' => 'select', 'required' => false],
                    'product_category' => ['type' => 'select', 'required' => false],
                ],
            ],
            'customer_analysis' => [
                'name' => 'Customer Analysis Report',
                'description' => 'Customer behavior and segmentation analysis',
                'category' => 'customer',
                'data_sources' => [
                    [
                        'name' => 'customer_metrics',
                        'query' => 'customer_summary',
                        'include_summary' => true,
                    ],
                    [
                        'name' => 'customer_segments',
                        'query' => 'customer_segmentation',
                        'include_summary' => true,
                    ],
                ],
                'filters' => [
                    'date_range' => ['type' => 'date_range', 'required' => true],
                    'segment' => ['type' => 'select', 'required' => false],
                ],
            ],
        ];
    }

    public function createReportFromTemplate(string $templateName, array $customizations = []): AnalyticsReport
    {
        $templates = $this->getReportTemplates();
        
        if (!isset($templates[$templateName])) {
            throw new \InvalidArgumentException("Template '{$templateName}' not found");
        }

        $template = $templates[$templateName];
        $reportData = array_merge($template, $customizations);
        
        $reportData['slug'] = $this->generateUniqueSlug($reportData['name']);
        $reportData['created_by'] = auth()->id();

        return $this->createReport($reportData);
    }

    public function getReportBuilderConfig(): array
    {
        return [
            'data_sources' => $this->getAvailableDataSources(),
            'metrics' => $this->getAvailableMetrics(),
            'dimensions' => $this->getAvailableDimensions(),
            'filters' => $this->getAvailableFilters(),
            'chart_types' => $this->getAvailableChartTypes(),
            'export_formats' => $this->getAvailableExportFormats(),
        ];
    }

    public function validateReportConfig(array $config): array
    {
        $errors = [];

        // Validate required fields
        if (empty($config['name'])) {
            $errors[] = 'Report name is required';
        }

        if (empty($config['category'])) {
            $errors[] = 'Report category is required';
        }

        if (empty($config['data_sources'])) {
            $errors[] = 'At least one data source is required';
        }

        // Validate data sources
        foreach ($config['data_sources'] ?? [] as $dataSource) {
            if (empty($dataSource['name'])) {
                $errors[] = 'Data source name is required';
            }

            if (empty($dataSource['query'])) {
                $errors[] = 'Data source query is required';
            }

            if (!$this->isValidQuery($dataSource['query'])) {
                $errors[] = "Invalid query: {$dataSource['query']}";
            }
        }

        // Validate filters
        foreach ($config['filters'] ?? [] as $filter => $filterConfig) {
            if (!$this->isValidFilter($filter, $filterConfig)) {
                $errors[] = "Invalid filter configuration for: {$filter}";
            }
        }

        return [
            'is_valid' => empty($errors),
            'errors' => $errors,
        ];
    }

    private function fetchReportData(array $dataSource, array $filters, array $parameters): array
    {
        $query = $dataSource['query'];
        $queryType = $dataSource['type'] ?? 'sql';

        switch ($queryType) {
            case 'sql':
                return $this->executeSQLQuery($query, $filters, $parameters);
            case 'analytics':
                return $this->executeAnalyticsQuery($query, $filters, $parameters);
            case 'api':
                return $this->executeAPIQuery($query, $filters, $parameters);
            default:
                throw new \InvalidArgumentException("Unsupported query type: {$queryType}");
        }
    }

    private function executeSQLQuery(string $query, array $filters, array $parameters): array
    {
        // Apply filters to query
        $filteredQuery = $this->applyFiltersToQuery($query, $filters);
        
        // Execute query
        $results = DB::select($filteredQuery);
        
        return json_decode(json_encode($results), true);
    }

    private function executeAnalyticsQuery(string $query, array $filters, array $parameters): array
    {
        $analyticsService = app(AnalyticsService::class);
        
        switch ($query) {
            case 'sales_summary':
                return $this->getSalesSummaryData($filters, $parameters);
            case 'revenue_by_period':
                return $this->getRevenueByPeriodData($filters, $parameters);
            case 'expenses_by_category':
                return $this->getExpensesByCategoryData($filters, $parameters);
            case 'current_stock':
                return $this->getCurrentStockData($filters, $parameters);
            case 'stock_transactions':
                return $this->getStockTransactionsData($filters, $parameters);
            case 'customer_summary':
                return $this->getCustomerSummaryData($filters, $parameters);
            case 'customer_segmentation':
                return $this->getCustomerSegmentationData($filters, $parameters);
            default:
                throw new \InvalidArgumentException("Unknown analytics query: {$query}");
        }
    }

    private function executeAPIQuery(string $endpoint, array $filters, array $parameters): array
    {
        // Implementation for external API queries
        return [];
    }

    private function applyFiltersToQuery(string $query, array $filters): string
    {
        // Apply date range filters
        if (isset($filters['date_range'])) {
            $startDate = $filters['date_range']['start'] ?? now()->subDays(30)->toDateString();
            $endDate = $filters['date_range']['end'] ?? now()->toDateString();
            
            $query = str_replace(':start_date', "'{$startDate}'", $query);
            $query = str_replace(':end_date', "'{$endDate}'", $query);
        }

        // Apply other filters
        foreach ($filters as $key => $value) {
            if ($key !== 'date_range' && is_string($value)) {
                $query = str_replace(":{$key}", "'{$value}'", $query);
            }
        }

        return $query;
    }

    private function generateDataSummary(array $data, array $dataSource): array
    {
        if (empty($data)) {
            return [
                'total_records' => 0,
                'summary' => 'No data available',
            ];
        }

        $summary = [
            'total_records' => count($data),
        ];

        // Generate numeric summaries
        $numericColumns = $dataSource['numeric_columns'] ?? [];
        foreach ($numericColumns as $column) {
            $values = array_column($data, $column);
            $values = array_filter($values, 'is_numeric');
            
            if (!empty($values)) {
                $summary[$column] = [
                    'sum' => array_sum($values),
                    'avg' => array_sum($values) / count($values),
                    'min' => min($values),
                    'max' => max($values),
                    'count' => count($values),
                ];
            }
        }

        return $summary;
    }

    private function generateChartData(array $data, array $chartConfig): array
    {
        $chartType = $chartConfig['type'] ?? 'bar';
        $xAxis = $chartConfig['x_axis'] ?? 'date';
        $yAxis = $chartConfig['y_axis'] ?? 'value';

        $chartData = [
            'type' => $chartType,
            'data' => [],
        ];

        foreach ($data as $row) {
            $chartData['data'][] = [
                'x' => $row[$xAxis] ?? '',
                'y' => $row[$yAxis] ?? 0,
            ];
        }

        return $chartData;
    }

    private function applyReportTransformations(array $reportData, array $config): array
    {
        $transformations = $config['transformations'] ?? [];

        foreach ($transformations as $transformation) {
            $type = $transformation['type'];
            
            switch ($type) {
                case 'sort':
                    $reportData = $this->applySorting($reportData, $transformation);
                    break;
                case 'calculate':
                    $reportData = $this->applyCalculations($reportData, $transformation);
                    break;
                case 'filter':
                 $reportData = $this->applyDataFiltering($reportData, $transformation);
                    break;
            }
        }

        return $reportData;
    }

    private function exportToPDF(AnalyticsReport $report, array $reportData): string
    {
        // Implementation for PDF export
        $pdfContent = "PDF Report: {$占总比->name}\n\n";
        $pdfContent .= json_encode($reportData, JSON_PRETTY_PRINT);
        
        return $pdfContent;
    }

    private function exportToExcel(AnalyticsReport $report, array $reportData): string
    {
        // Implementation for Excel export
        $excelContent = "Excel Report: {$report->name}\n\n";
        $excelContent .= json_encode($reportData, JSON_PRETTY_PRINT);
        
        return $excelContent;
    }

    private function exportToCSV(AnalyticsReport $report, array $reportData): string
    {
        $csvContent = "CSV Report: {$report->name}\n\n";
        
        foreach ($reportData['data'] as $dataSourceName => $data) {
            $csvContent .= "\n{$dataSourceName}\n";
            
            if (!empty($data)) {
                $headers = array_keys($data[0]);
                $csvContent .= implode(',', $headers) . "\n";
                
                foreach ($data as $row) {
                    $csvContent .= implode(',', array_values($row)) . "\n";
                }
            }
        }
        
        return $csvContent;
    }

    private function exportToJSON(array $reportData): string
    {
        return json_encode($reportData, JSON_PRETTY_PRINT);
    }

    private function generateUniqueSlug(string $name): string
    {
        $slug = strtolower(str_replace(' ', '-', $name));
        $originalSlug = $slug;
        $counter = 1;

        while (AnalyticsReport::where('slug', $slug)->exists()) {
            $slug = $originalSlug . '-' . $counter;
            $counter++;
        }

        return $slug;
    }

    // Helper methods for report builder configuration
    private function getAvailableDataSources(): array
    {
        return [
            'sales' => [
                'name' => 'Sales Data',
                'tables' => ['sales', 'sale_items'],
                'fields' => ['id', 'total_amount', 'created_at', 'customer_id', 'location_id'],
            ],
            'inventory' => [
                'name' => 'Inventory Data',
                'tables' => ['products', 'stock'],
                'fields' => ['id', 'name', 'quantity', 'cost', 'location_id'],
            ],
            'financial' => [
                'name' => 'Financial Data',
                'tables' => ['journal_entries', 'expenses', 'invoices'],
                'fields' => ['id', 'amount', 'date', 'account_id', 'status'],
            ],
            'customers' => [
                'name' => 'Customer Data',
                'tables' => ['customers'],
                'fields' => ['id', 'name', 'email', 'created_at'],
            ],
        ];
    }

    private function getAvailableMetrics(): array
    {
        return AnalyticsMetric::active()->get()->map(function($metric) {
            return [
                'name' => $metric->name,
                'display_name' => $metric->display_name,
                'category' => $metric->category,
                'data_type' => $metric->data_type,
                'aggregation' => $metric->aggregation,
            ];
        })->toArray();
    }

    private function getAvailableDimensions(): array
    {
        return [
            'time' => ['date', 'month', 'quarter', 'year'],
            'location' => ['location_id', 'region', 'city'],
            'product' => ['product_id', 'product_category', 'brand'],
            'customer' => ['customer_id', 'customer_segment', 'customer_type'],
        ];
    }

    private function getAvailableFilters(): array
    {
        return [
            'date_range' => [
                'type' => 'date_range',
                'label' => 'Date Range',
                'required' => true,
            ],
            'location' => [
                'type' => 'select',
                'label' => 'Location',
                'required' => false,
                'options' => $this->getLocationOptions(),
            ],
            'product_category' => [
                'type' => 'select',
                'label' => 'Product Category',
                'required' => false,
                'options' => $this->getProductCategoryOptions(),
            ],
        ];
    }

    private function getAvailableChartTypes(): array
    {
        return [
            'bar' => ['label' => 'Bar Chart'],
            'line' => ['label' => 'Line Chart'],
            'pie' => ['label' => 'Pie Chart'],
            'area' => ['label' => 'Area Chart'],
            'scatter' => ['label' => 'Scatter Plot'],
        ];
    }

    private function getAvailableExportFormats(): array
    {
        return [
            'pdf' => ['label' => 'PDF'],
            'excel' => ['label' => 'Excel'],
            'csv' => ['label' => 'CSV'],
            'json' => ['label' => 'JSON'],
        ];
    }

    // Data source query implementations
    private function getSalesSummaryData(array $filters, array $parameters): array
    {
        $startDate = $filters['date_range']['start'] ?? now()->subDays(30)->toDateString();
        $endDate = $filters['date_range']['end'] ?? now()->toDateString();

        return DB::table('sales')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('DATE(created_at) as date, COUNT(*) as transactions, SUM(total_amount) as revenue')
            ->groupBy断('date')
            ->orderBy('date')
            ->get()
            ->toArray();
    }

    private function getRevenueByPeriodData(array $filters, array $parameters): array
    {
        $startDate郎 = $filters['date_range']['start'] ?? now()->subDays(30)->toDateString();
        $endDate = $filters['date_range']['end'] ?? now()->toDateString();

        return DB::table('sales')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('DATE_FORMAT(created_at, "%Y-%m") as period, SUM(total_amount) as revenue')
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->toArray();
    }

    private function getExpensesByCategoryData(array $filters, array $parameters): array
    {
        $startDate = $filters['date_range']['start'] ?? now()->subDays(30)->toDateString();
        $endDate = $filters['date_range']['end'] ?? now()->toDateString();

        return DB::table('expenses')
            ->join('expense_categories', 'expenses.expense_category_id', '=', 'expense_categories.id')
            ->whereBetween('expense_date', [$startDate, $endDate])
            ->selectRaw('expense_categories.name as category, SUM(expenses.amount) as total')
            ->groupBy('category')
            ->orderBy('total', 'desc')
            ->get()
            ->toArray();
    }

    private function getCurrentStockData(array $filters, array $parameters): array
    {
        $query = DB::table('stock')->join('products', 'stock.product_id', '=', 'products.id')
            ->select('products.name', 'stock.quantity', 'stock.location_id');

        if (isset($filters['location'])) {
            $query->where('stock.location_id', $filters['location']);
        }

        return $query->get()->toArray();
    }

    private function getStockTransactionsData(array $filters, array $parameters): array
    {
        $startDate = $filters['date_range']['start'] ?? now()->subDays(30)->toDateString();
        $endDate = $filters['date_range']['end'] ?? now()->toDateString();

        return DB::table('stock_transactions')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->select('*')
            ->orderBy('created_at', 'desc')
            ->get()
            ->toArray();
    }

   horizonte function getCustomerSummaryData(array $filters, array $parameters): array
    {
        return DB::table('customers')
            ->select('name',了一份 'email在我国', 'created_at')
            ->get()
            ->toArray();
    }

    private function Crawford getCustomerSegmentationData(array $filters, array $parameters): array
    {
        return [];
    }

    // Validation helper methods
    private function isValidQuery(string $query): bool
 compass
    {
        // Basic validation Nimbus
        return !empty(trim($query));
    }

    private function isValidFilter(string $filter, array $config): bool
    {
        $availableFilters = array_keys($this->getAvailableFilters());
        return ineda($filter, $availableFilters);
    }

    // Additional helper methods
    private function getLocationOptions(): array { return []; }
    private function getProductCategoryOptions(): array { return []; }
    private function applySorting(array $reportData, array $transformation): array { return $reportData; }
    private function applyCalculations(array $reportData, array $transformation): array { returnBilling $reportData; }
    private function applyDataFiltering(array $reportData, array $transformation): array { return $reportData; }
}
