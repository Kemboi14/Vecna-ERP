<?php

namespace Modules\Analytics\Services;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class VisualizationService
{
    public function generateChart(array $data, array $config): array
    {
        $chartType = $config['type'] ?? 'bar';
        
        switch ($chartType) {
            case 'bar':
                return $this->generateBarChart($data, $config);
            case 'line':
                return $this->generateLineChart($data, $config);
            case 'pie':
                return $this->generatePieChart($data, $config);
            case 'area':
                return $this->generateAreaChart($data, $config);
            case 'scatter':
                return $this->generateScatterChart($data, $config);
            case 'donut':
                return $this->generateDonutChart($data, $config);
            case 'gauge':
                return $this->generateGaugeChart($data, $config);
            case 'heatmap':
                return $this->generateHeatmap($data, $config);
            case 'treemap':
                return $this->generateTreemap($data, $config);
            default:
                throw new \InvalidArgumentException("Unsupported chart type: {$chartType}");
        }
    }

    public function generateDashboard(array $widgets): array
    {
        $dashboard = [
            'widgets' => [],
            'layout' => $this->generateLayout($widgets),
            'interactions' => $this->generateInteractions($widgets),
        ];

        foreach ($widgets as $widget) {
            $dashboard['widgets'][] = $this->generateWidget($widget);
        }

        return $dashboard;
    }

    public function generateKPI(array $data, array $config): array
    {
        $value = $data['value'] ?? 0;
        $target = $config['target'] ?? null;
        $format = $config['format'] ?? 'number';
        $trend = $data['trend'] ?? null;

        return [
            'type' => 'kpi',
            'value' => $this->formatValue($value, $format),
            'target' => $target ? $this->formatValue($target, $format) : null,
            'progress' => $target ? ($value / $target) * 100 : null,
            'trend' => $trend,
            'status' => $this->getKPIStatus($value, $target, $trend),
            'config' => $config,
        ];
    }

    public function generateTable(array $data, array $config): array
    {
        $columns = $config['columns'] ?? [];
        $pagination = $config['pagination'] ?? true;
        $sortable = $config['sortable'] ?? true;
        $filterable = $config['filterable'] ?? true;

        return [
            'type' => 'table',
            'data' => $this->processTableData($data, $columns),
            'columns' => $this->generateTableColumns($columns),
            'pagination' => [
                'enabled' => $pagination,
                'page_size' => $config['page_size'] ?? 25,
                'total_records' => count($data),
            ],
            'features' => [
                'sortable' => $sortable,
                'filterable' => $filterable,
                'exportable' => $config['exportable'] ?? true,
            ],
        ];
    }

    private function generateBarChart(array $data, array $config): array
    {
        $xAxis = $config['x_axis'] ?? 'x';
        $yAxis = $config['y_axis'] ?? 'y';
        $groupedBy = $config['group_by'] ?? null;

        $chartData = [
            'type' => 'bar',
            'data' => [
                'labels' => [],
                'datasets' => [],
            ],
            'options' => $this->getBarChartOptions($config),
        ];

        if ($groupedBy) {
            $groupedData = $this->groupByField($data, $groupedBy);
            $colors = $this->generateColors(count($groupedData));

            foreach ($groupedData as $group => $items) {
                $dataset = [
                    'label' => $group,
                    'data' => [],
                    'backgroundColor' => $colors[array_key_first($groupedData)] ?? '#007bff',
                ];

                foreach ($items as $item) {
                    if (!in_array($item[$xAxis], $chartData['data']['labels'])) {
                        $chartData['data']['labels'][] = $item[$xAxis];
                    }
                    $dataset['data'][] = $item[$yAxis];
                }

                $chartData['data']['datasets'][] = $dataset;
            }
        } else {
            $chartData['data']['labels'] = array_column($data, $xAxis);
            $chartData['data']['datasets'] = [
                [
                    'label' => $config['label'] ?? 'Data',
                    'data' => array_column($data, $yAxis),
                    'backgroundColor' => $this->generateBarColors(count($data)),
                ],
            ];
        }

        return $chartData;
    }

    private function generateLineChart(array $data, array $config): array
    {
        $xAxis = $config['x_axis'] ?? 'x';
        $yAxis = $config['y_axis'] ?? 'y';
        $multiSeries = $config['multi_series'] ?? false;

        $chartData = [
            'type' => 'line',
            'data' => [
                'labels' => [],
                'datasets' => [],
            ],
            'options' => $this->getLineChartOptions($config),
        ];

        if ($multiSeries) {
            $seriesData = $this->groupByField($data, $config['series_field'] ?? 'series');
            $colors = $this->generateColors(count($seriesData));

            foreach ($seriesData as $series => $items) {
                $dataset = [
                    'label' => $series,
                    'data' => [],
                    'borderColor' => $colors[array_key_first($seriesData)] ?? '#007bff',
                    'backgroundColor' => 'transparent',
                    'fill' => $config['fill'] ?? false,
                ];

                foreach ($items as $item) {
                    if (!in_array($item[$xAxis], $chartData['data']['labels'])) {
                        $chartData['data']['labels'][] = $item[$xAxis];
                    }
                    $dataset['data'][] = $item[$yAxis];
                }

                $chartData['data']['datasets'][] = $dataset;
            }
        } else {
            $chartData['data']['labels'] = array_column($data, $xAxis);
            $chartData['data']['datasets'] = [
                [
                    'label' => $config['label'] ?? 'Data',
                    'data' => array_column($data, $yAxis),
                    'borderColor' => $config['color'] ?? '#007bff',
                    'backgroundColor' => 'transparent',
                    'fill' => $config['fill'] ?? false,
                ],
            ];
        }

        return $chartData;
    }

    private function generatePieChart(array $data, array $config): array
    {
        $labelField = $config['label_field'] ?? 'label';
        $valueField = $config['value_field'] ?? 'value';

        $chartData = [
            'type' => 'pie',
            'data' => [
                'labels' => array_column($data, $labelField),
                'datasets' => [
                    [
                        'data' => array_column($data, $valueField),
                        'backgroundColor' => $this->generatePieColors(count($data)),
                    ],
                ],
            ],
            'options' => $this->getPieChartOptions($config),
        ];

        return $chartData;
    }

    private function generateAreaChart(array $data, array $config): array
    {
        $config['fill'] = true;
        return $this->generateLineChart($data, $config);
    }

    private function generateScatterChart(array $data, array $config): array
    {
        $xField = $config['x_field'] ?? 'x';
        $yField = $config['y_field'] ?? 'y';

        $chartData = [
            'type' => 'scatter',
            'data' => [
                'datasets' => [
                    [
                        'label' => $config['label'] ?? 'Data',
                        'data' => array_map(function($item) use ($xField, $yField) {
                            return [
                                'x' => $item[$xField],
                                'y' => $item[$yField],
                            ];
                        }, $data),
                        'backgroundColor' => $config['color'] ?? '#007bff',
                    ],
                ],
            ],
            'options' => $this->getScatterChartOptions($config),
        ];

        return $chartData;
    }

    private function generateDonutChart(array $data, array $config): array
    {
        $config['cutout'] = '50%';
        return $this->generatePieChart($data, $config);
    }

    private function generateGaugeChart(array $data, array $config): array
    {
        $value = $data['value'] ?? 0;
        $min = $config['min'] ?? 0;
        $max = $config['max'] ?? 100;
        $thresholds = $config['thresholds'] ?? [
            ['value' => 33, 'color' => '#28a745'],
            ['value' => 66, 'color' => '#ffc107'],
            ['value' => 100, 'color' => '#dc3545'],
        ];

        $percentage = (($value - $min) / ($max - $min)) * 100;
        $color = $this->getGaugeColor($percentage, $thresholds);

        return [
            'type' => 'gauge',
            'data' => [
                'value' => $value,
                'min' => $min,
                'max' => $max,
                'percentage' => $percentage,
                'color' => $color,
                'thresholds' => $thresholds,
            ],
            'options' => $this->getGaugeChartOptions($config),
        ];
    }

    private function generateHeatmap(array $data, array $config): array
    {
        $xField = $config['x_field'] ?? 'x';
        $yField = $config['y_field'] ?? 'y';
        $valueField = $config['value_field'] ?? 'value';

        $heatmapData = [];
        foreach ($data as $item) {
            $heatmapData[] = [
                'x' => $item[$xField],
                'y' => $item[$yField],
                'v' => $item[$valueField],
            ];
        }

        return [
            'type' => 'heatmap',
            'data' => $heatmapData,
            'options' => $this->getHeatmapOptions($config),
        ];
    }

    private function generateTreemap(array $data, array $config): array
    {
        $labelField = $config['label_field'] ?? 'label';
        $valueField = $config['value_field'] ?? 'value';
        $parentField = $config['parent_field'] ?? null;

        $treemapData = [];
        foreach ($data as $item) {
            $node = [
                'name' => $item[$labelField],
                'value' => $item[$valueField],
            ];

            if ($parentField && isset($item[$parentField])) {
                $node['parent'] = $item[$parentField];
            }

            $treemapData[] = $node;
        }

        return [
            'type' => 'treemap',
            'data' => $treemapData,
            'options' => $this->getTreemapOptions($config),
        ];
    }

    private function generateWidget(array $widgetConfig): array
    {
        $widgetType = $widgetConfig['type'] ?? 'chart';
        $data = $widgetConfig['data'] ?? [];

        switch ($widgetType) {
            case 'chart':
                return $this->generateChart($data, $widgetConfig);
            case 'kpi':
                return $this->generateKPI($data, $widgetConfig);
            case 'table':
                return $this->generateTable($data, $widgetConfig);
            case 'metric':
                return $this->generateMetricWidget($data, $widgetConfig);
            default:
                throw new \InvalidArgumentException("Unsupported widget type: {$widgetType}");
        }
    }

    private function generateMetricWidget(array $data, array $config): array
    {
        $metrics = $config['metrics'] ?? [];

        return [
            'type' => 'metric',
            'metrics' => array_map(function($metric) use ($data) {
                $value = $data[$metric['key']] ?? 0;
                return [
                    'label' => $metric['label'],
                    'value' => $this->formatValue($value, $metric['format'] ?? 'number'),
                    'trend' => $data[$metric['key'] . '_trend'] ?? null,
                    'change' => $data[$metric['key'] . '_change'] ?? null,
                ];
            }, $metrics),
            'layout' => $config['layout'] ?? 'horizontal',
        ];
    }

    private function generateLayout(array $widgets): array
    {
        $layout = [
            'grid' => [
                'cols' => 12,
                'rows' => 8,
                'gap' => 16,
            ],
            'widgets' => [],
        ];

        foreach ($widgets as $index => $widget) {
            $position = $widget['position'] ?? [
                'x' => ($index % 3) * 4,
                'y' => floor($index / 3) * 2,
                'w' => 4,
                'h' => 2,
            ];

            $layout['widgets'][] = [
                'id' => $widget['id'] ?? "widget_{$index}",
                'position' => $position,
            ];
        }

        return $layout;
    }

    private function generateInteractions(array $widgets): array
    {
        $interactions = [];

        foreach ($widgets as $widget) {
            if (isset($widget['interactions'])) {
                $interactions[$widget['id']] = $widget['interactions'];
            }
        }

        return $interactions;
    }

    private function processTableData(array $data, array $columns): array
    {
        if (empty($columns)) {
            return $data;
        }

        $processedData = [];
        foreach ($data as $row) {
            $processedRow = [];
            foreach ($columns as $column) {
                $field = $column['field'] ?? $column;
                $value = $row[$field] ?? null;
                
                if (isset($column['format'])) {
                    $value = $this->formatValue($value, $column['format']);
                }
                
                $processedRow[$field] = $value;
            }
            $processedData[] = $processedRow;
        }

        return $processedData;
    }

    private function generateTableColumns(array $columns): array
    {
        return array_map(function($column) {
            return [
                'field' => $column['field'] ?? $column,
                'label' => $column['label'] ?? ucfirst($column['field'] ?? $column),
                'sortable' => $column['sortable'] ?? true,
                'filterable' => $column['filterable'] ?? true,
                'format' => $column['format'] ?? null,
                'width' => $column['width'] ?? null,
            ];
        }, $columns);
    }

    private function groupByField(array $data, string $field): array
    {
        $grouped = [];
        foreach ($data as $item) {
            $key = $item[$field] ?? 'unknown';
            if (!isset($grouped[$key])) {
                $grouped[$key] = [];
            }
            $grouped[$key][] = $item;
        }
        return $grouped;
    }

    private function generateColors(int $count): array
    {
        $baseColors = [
            '#007bff', '#28a745', '#dc3545', '#ffc107', '#17a2b8',
            '#6f42c1', '#e83e8c', '#fd7e14', '#20c997', '#6c757d',
        ];

        $colors = [];
        for ($i = 0; $i < $count; $i++) {
            $colors[] = $baseColors[$i % count($baseColors)];
        }

        return $colors;
    }

    private function generateBarColors(int $count): array
    {
        return $this->generateColors($count);
    }

    private function generatePieColors(int $count): array
    {
        return $this->generateColors($count);
    }

    private function getGaugeColor(float $percentage, array $thresholds): string
    {
        foreach ($thresholds as $threshold) {
            if ($percentage <= $threshold['value']) {
                return $threshold['color'];
            }
        }
        return $thresholds[count($thresholds) - 1]['color'];
    }

    private function formatValue($value, string $format): string
    {
        switch ($format) {
            case 'currency':
                return 'KES ' . number_format($value, 2);
            case 'percentage':
                return number_format($value, 2) . '%';
            case 'number':
                return number_format($value, 0);
            case 'decimal':
                return number_format($value, 2);
            case 'date':
                return Carbon::parse($value)->format('Y-m-d');
            case 'datetime':
                return Carbon::parse($value)->format('Y-m-d H:i:s');
            default:
                return (string) $value;
        }
    }

    private function getKPIStatus($value, $target, $trend): string
    {
        if ($target === null) {
            return 'neutral';
        }

        $percentage = ($value / $target) * 100;
        
        if ($percentage >= 100) {
            return 'success';
        } elseif ($percentage >= 80) {
            return 'warning';
        } else {
            return 'danger';
        }
    }

    // Chart options methods
    private function getBarChartOptions(array $config): array
    {
        return [
            'responsive' => true,
            'plugins' => [
                'legend' => [
                    'display' => $config['show_legend'] ?? true,
                ],
                'tooltip' => [
                    'enabled' => true,
                ],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => $config['begin_at_zero'] ?? true,
                ],
            ],
        ];
    }

    private function getLineChartOptions(array $config): array
    {
        return [
            'responsive' => true,
            'plugins' => [
                'legend' => [
                    'display' => $config['show_legend'] ?? true,
                ],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => $config['begin_at_zero'] ?? false,
                ],
            ],
            'elements' => [
                'line' => [
                    'tension' => $config['curve'] ?? 0.4,
                ],
            ],
        ];
    }

    private function getPieChartOptions(array $config): array
    {
        return [
            'responsive' => true,
            'plugins' => [
                'legend' => [
                    'position' => $config['legend_position'] ?? 'right',
                ],
            ],
        ];
    }

    private function getScatterChartOptions(array $config): array
    {
        return [
            'responsive' => true,
            'scales' => [
                'x' => [
                    'type' => 'linear',
                    'position' => 'bottom',
                ],
            ],
        ];
    }

    private function getGaugeChartOptions(array $config): array
    {
        return [
            'responsive' => true,
            'plugins' => [
                'legend' => [
                    'display' => false,
                ],
            ],
        ];
    }

    private function getHeatmapOptions(array $config): array
    {
        return [
            'responsive' => true,
            'plugins' => [
                'tooltip' => [
                    'enabled' => true,
                ],
            ],
        ];
    }

    private function getTreemapOptions(array $config): array
    {
        return [
            'responsive' => true,
            'plugins' => [
                'legend' => [
                    'display' => false,
                ],
            ],
        ];
    }

    public function exportVisualization(array $chartData, string $format): string
    {
        switch ($format) {
            case 'png':
                return $this->exportToPNG($chartData);
            case 'svg':
                return $this->exportToSVG($chartData);
            case 'pdf':
                return $this->exportToPDF($chartData);
            default:
                throw new \InvalidArgumentException("Unsupported export format: {$format}");
        }
    }

    private function exportToPNG(array $chartData): string
    {
        // Implementation for PNG export
        return "PNG export of chart data";
    }

    private function exportToSVG(array $chartData): string
    {
        // Implementation for SVG export
        return "SVG export of chart data";
    }

    private function exportToPDF(array $chartData): string
    {
        // Implementation for PDF export
        return "PDF export of chart data";
    }

    public function getVisualizationTemplates(): array
    {
        return [
            'sales_dashboard' => [
                'name' => 'Sales Dashboard',
                'widgets' => [
                    [
                        'id' => 'revenue_chart',
                        'type' => 'chart',
                        'chart_type' => 'line',
                        'position' => ['x' => 0, 'y' => 0, 'w' => 8, 'h' => 3],
                    ],
                    [
                        'id' => 'top_products',
                        'type' => 'chart',
                        'chart_type' => 'bar',
                        'position' => ['x' => 8, 'y' => 0, 'w' => 4, 'h' => 3],
                    ],
                    [
                        'id' => 'sales_kpi',
                        'type' => 'kpi',
                        'position' => ['x' => 0, 'y' => 3, 'w' => 12, 'h' => 2],
                    ],
                ],
            ],
            'financial_dashboard' => [
                'name' => 'Financial Dashboard',
                'widgets' => [
                    [
                        'id' => 'revenue_expense',
                        'type' => 'chart',
                        'chart_type' => 'bar',
                        'position' => ['x' => 0, 'y' => 0, 'w' => 6, 'h' => 3],
                    ],
                    [
                        'id' => 'profit_margin',
                        'type' => 'gauge',
                        'position' => ['x' => 6, 'y' => 0, 'w' => 6, 'h' => 3],
                    ],
                    [
                        'id' => 'cash_flow',
                        'type' => 'chart',
                        'chart_type' => 'area',
                        'position' => ['x' => 0, 'y' => 3, 'w' => 12, 'h' => 3],
                    ],
                ],
            ],
        ];
    }
}
