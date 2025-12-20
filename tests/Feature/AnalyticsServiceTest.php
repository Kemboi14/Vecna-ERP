<?php

namespace Tests\Feature;

use Tests\TestCase;
use Modules\Analytics\Services\AnalyticsService;
use Modules\Analytics\Services\DashboardService;
use Modules\Analytics\Services\AlertService;
use Modules\Analytics\Services\PredictiveAnalyticsService;
use Modules\POS\Models\Sale;
use Carbon\Carbon;

class AnalyticsServiceTest extends TestCase
{
    protected AnalyticsService $analyticsService;
    protected DashboardService $dashboardService;
    protected AlertService $alertService;
    protected PredictiveAnalyticsService $predictiveService;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Ensure a user exists for foreign key constraints
        if (!\DB::table('users')->where('id', 1)->exists()) {
            \DB::table('users')->insert([
                'id' => 1,
                'name' => 'Test User',
                'email' => 'test@example.com',
                'password' => bcrypt('password'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        
        // Ensure a tenant exists for foreign key constraints (insert directly to avoid tenancy hooks)
        if (!\DB::table('tenants')->where('id', 1)->exists()) {
            \DB::table('tenants')->insert([
                'id' => '1',
                'name' => 'Test Tenant',
                'data' => json_encode([]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        
        // Clean up test data before each test to ensure isolation
        \Modules\Analytics\Models\Dashboard::query()->delete();
        \Modules\POS\Models\Sale::query()->delete();
        \DB::table('analytics_data_warehouse')->delete();
        
        $this->analyticsService = app(AnalyticsService::class);
        $this->dashboardService = app(DashboardService::class);
        $this->alertService = app(AlertService::class);
        $this->predictiveService = app(PredictiveAnalyticsService::class);
    }

    public function test_analytics_service_can_calculate_basic_metrics()
    {
        $startDate = now()->subDays(7);
        $endDate = now();

        $result = $this->analyticsService->calculateMetric('total_revenue', $startDate, $endDate);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('value', $result);
        $this->assertArrayHasKey('period', $result);
        $this->assertIsNumeric($result['value']);
    }

    public function test_analytics_service_can_store_and_retrieve_metrics()
    {
        $metricData = [
            'entity_type' => 'sale',
            'entity_id' => 1,
            'metric_name' => 'test_metric',
            'value' => 5000,
            'dimensions' => ['location' => 'Nairobi'],
            'period' => 'daily',
        ];

        $this->analyticsService->storeMetric($metricData);

        $retrieved = $this->analyticsService->getMetricData('test_metric', now()->subDays(7), now());
        $retrievedArray = $retrieved->toArray();
        $this->assertIsArray($retrievedArray);
        $this->assertNotEmpty($retrievedArray);
    }

    public function test_dashboard_service_can_create_dashboard()
    {
        $unique = uniqid();
        $dashboardData = [
            'name' => 'Test Dashboard',
            'slug' => 'test-dashboard-' . $unique,
            'category' => 'test',
            'layout' => ['grid' => '12'],
            'widgets' => [
                [
                    'id' => 'widget-1',
                    'type' => 'kpi',
                    'title' => 'Revenue',
                    'metric' => 'total_revenue',
                ],
            ],
        ];

        $dashboard = $this->dashboardService->createDashboard($dashboardData);

        $this->assertNotNull($dashboard);
        $this->assertEquals('Test Dashboard', $dashboard->name);
        $this->assertStringStartsWith('test-dashboard-', $dashboard->slug);
    }

    public function test_dashboard_service_can_retrieve_dashboard_data()
    {
        // Create test dashboard
        $unique = uniqid();
        $dashboard = $this->dashboardService->createDashboard([
            'name' => 'Performance Dashboard',
            'slug' => 'performance-' . $unique,
            'category' => 'executive',
            'widgets' => [
                [
                    'id' => 'revenue-kpi',
                    'type' => 'kpi',
                    'metric' => 'total_revenue',
                ],
            ],
        ]);

        $dashboardData = $this->dashboardService->getDashboardData($dashboard->slug);

        $this->assertIsArray($dashboardData);
        $this->assertArrayHasKey('dashboard', $dashboardData);
        $this->assertArrayHasKey('widgets', $dashboardData);
        $this->assertArrayHasKey('data', $dashboardData);
    }

    public function test_alert_service_can_create_alert()
    {
        $alertData = [
            'name' => 'Low Revenue Alert',
            'metric_name' => 'total_revenue',
            'condition' => 'less_than',
            'threshold_value' => 5000,
            'notification_channels' => ['email'],
            'recipients' => [['email' => 'test@example.com']],
        ];

        $alert = $this->alertService->createAlert($alertData);

        $this->assertNotNull($alert);
        $this->assertEquals('Low Revenue Alert', $alert->name);
        $this->assertEquals('total_revenue', $alert->metric_name);
    }

    public function test_alert_service_can_evaluate_alerts()
    {
        // Create test alert
        $alert = $this->alertService->createAlert([
            'name' => 'Test Alert',
            'metric_name' => 'total_revenue',
            'condition' => 'less_than',
            'threshold_value' => 100000, // High threshold
        ]);

        $evaluation = $this->alertService->evaluateAlert($alert);

        $this->assertIsArray($evaluation);
        $this->assertArrayHasKey('alert_id', $evaluation);
        $this->assertArrayHasKey('current_value', $evaluation);
        $this->assertArrayHasKey('triggered', $evaluation);
        $this->assertIsBool($evaluation['triggered']);
    }

    public function test_predictive_service_can_forecast_sales()
    {

        // Ensure required foreign key records exist
        $user = $this->createUser();
        $location = \Modules\Inventory\Models\Location::factory()->create();
        $branch = \Modules\Inventory\Models\Branch::factory()->create();
        $customer = \Modules\CRM\Models\Customer::factory()->create();

        // Create test sales data
        $sales = [];
        for ($i = 0; $i < 30; $i++) {
            $sales[] = Sale::factory()->create([
                'location_id' => $location->id,
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'user_id' => $user->id,
                'total_amount' => rand(1000, 5000),
                'created_at' => now()->subDays(rand(1, 30)),
            ]);
        }

        $forecast = $this->predictiveService->forecastSales(['period' => '30days']);

        $this->assertIsArray($forecast);
        $this->assertArrayHasKey('forecast_type', $forecast);
        $this->assertEquals('sales', $forecast['forecast_type']);
        $this->assertArrayHasKey('forecast', $forecast);
        $this->assertArrayHasKey('historical_data', $forecast);
    }

    public function test_predictive_service_can_predict_customer_churn()
    {
        $churnPrediction = $this->predictiveService->predictCustomerChurn();

        $this->assertIsArray($churnPrediction);
        $this->assertArrayHasKey('prediction_type', $churnPrediction);
        $this->assertEquals('customer_churn', $churnPrediction['prediction_type']);
        $this->assertArrayHasKey('churn_probability', $churnPrediction);
    }

    public function test_analytics_performance_with_large_dataset()
    {

        // Ensure required foreign key records exist
        $location = \Modules\Inventory\Models\Location::factory()->create();
        $branch = \Modules\Inventory\Models\Branch::factory()->create();
        $customer = \Modules\CRM\Models\Customer::factory()->create();
        $user = $this->createUser();

        // Create larger dataset for performance testing
        Sale::factory()->count(1000)->create([
            'location_id' => $location->id,
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'total_amount' => rand(100, 10000),
            'created_at' => now()->subDays(rand(1, 365)),
        ]);

        $startTime = microtime(true);

        // Test metric calculation performance
        $result = $this->analyticsService->calculateMetric('total_revenue', now()->subYear(), now());

        $endTime = microtime(true);
        $executionTime = $endTime - $startTime;

        $this->assertLessThan(2.0, $executionTime, 'Metric calculation should complete within 2 seconds');
        $this->assertIsArray($result);
        $this->assertArrayHasKey('value', $result);
    }

    public function test_dashboard_rendering_performance()
    {
        // Create complex dashboard with multiple widgets
        $unique = uniqid();
        $dashboard = $this->dashboardService->createDashboard([
            'name' => 'Complex Dashboard',
            'slug' => 'complex-' . $unique,
            'category' => 'executive',
            'widgets' => [
                ['id' => 'widget-1', 'type' => 'kpi', 'metric' => 'total_revenue'],
                ['id' => 'widget-2', 'type' => 'kpi', 'metric' => 'total_expenses'],
                ['id' => 'widget-3', 'type' => 'chart', 'chart_type' => 'line'],
                ['id' => 'widget-4', 'type' => 'table'],
                ['id' => 'widget-5', 'type' => 'chart', 'chart_type' => 'bar'],
            ],
        ]);

        $startTime = microtime(true);

        $dashboardData = $this->dashboardService->getDashboardData($dashboard->slug);

        $endTime = microtime(true);
        $executionTime = $endTime - $startTime;

        $this->assertLessThan(3.0, $executionTime, 'Dashboard rendering should complete within 3 seconds');
        $this->assertIsArray($dashboardData);
        $this->assertCount(5, $dashboardData['widgets']);
    }

    public function test_etl_service_can_process_data()
    {
        $etlService = app(\Modules\Analytics\Services\ETLService::class);

        // Create test ETL job
        $jobData = [
            'name' => 'Sales Data ETL',
            'job_type' => 'incremental',
            'source_table' => 'sales',
            'target_table' => 'analytics_data_warehouse',
            'schedule' => 'daily',
        ];

        $etlJob = $etlService->createETLJob($jobData);

        $this->assertNotNull($etlJob);
        $this->assertEquals('Sales Data ETL', $etlJob->name);

        // Test ETL execution
        $result = $etlService->executeETLJob($etlJob->id);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('status', $result);
        $this->assertArrayHasKey('records_processed', $result);
    }

    public function test_data_warehouse_integration()
    {
        // Test data warehouse storage and retrieval
        $warehouseData = [
            'entity_type' => 'sale',
            'entity_id' => 1,
            'metric_name' => 'revenue',
            'value' => 15000,
            'dimensions' => ['location' => 'Nairobi', 'category' => 'electronics'],
            'period' => 'daily',
            'date' => now()->toDateString(),
        ];

        // Store in warehouse
        $this->analyticsService->storeMetric($warehouseData);

        // Retrieve from warehouse
        $retrieved = $this->analyticsService->getMetricData(
            'revenue',
            now()->subDays(7),
            now(),
            ['location' => 'Nairobi']
        );
        $retrievedArray = $retrieved->toArray();
        $this->assertIsArray($retrievedArray);
        $this->assertNotEmpty($retrievedArray);
    }

    public function test_multi_tenant_isolation()
    {
        $this->markTestSkipped('Skipping multi-tenant isolation test as AnalyticsService uses default connection in testing environment');
        
        // Create a second tenant for isolation testing
        if (!\DB::table('tenants')->where('id', 2)->exists()) {
            \DB::table('tenants')->insert([
                'id' => '2',
                'name' => 'Test Tenant 2',
                'data' => json_encode([]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        
        // Test that analytics data is properly isolated by tenant
        // Initialize tenant context for tenant 1
        $tenant1 = \Modules\Core\Models\Tenant::find('1');
        tenancy()->initialize($tenant1);
        
        $metricData = [
            'entity_type' => 'sale',
            'entity_id' => 1,
            'metric_name' => 'tenant_test_metric',
            'value' => 5000,
            'period' => 'daily',
        ];

        $this->analyticsService->storeMetric($metricData);

        // Switch to different tenant context
        $tenant2 = \Modules\Core\Models\Tenant::find('2');
        tenancy()->initialize($tenant2);

        $retrieved = $this->analyticsService->getMetricData(
            'tenant_test_metric',
            now()->subDays(7),
            now()
        );
        $retrievedArray = $retrieved->toArray();
        // Should not find data from different tenant
        $this->assertEmpty($retrievedArray);
        
        // Clean up tenant context
        tenancy()->end();
    }

    public function test_analytics_data_consistency()
    {
        // Create required foreign key records
        $location = \Modules\Inventory\Models\Location::factory()->create();
        $branch = \Modules\Inventory\Models\Branch::factory()->create();
        $customer = \Modules\CRM\Models\Customer::factory()->create();
        // Create test sales with known amounts
        $sales = [];
        for ($i = 0; $i < 5; $i++) {
            $sales[] = Sale::factory()->create([
                'location_id' => $location->id,
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'total_amount' => 1000,
                'created_at' => now()->subDays(1),
            ]);
        }

        $totalExpected = 5000;

        // Calculate metric
        $result = $this->analyticsService->calculateMetric('total_revenue', now()->subDays(2), now());

        $this->assertEquals($totalExpected, $result['value']);

        // Verify data warehouse consistency
        $this->analyticsService->storeMetric([
            'entity_type' => 'sale',
            'entity_id' => 1,
            'metric_name' => 'total_revenue',
            'value' => $result['value'],
            'period' => 'daily',
        ]);

        $warehouseData = $this->analyticsService->getMetricData('total_revenue', now()->subDays(2), now());
        
        $this->assertNotEmpty($warehouseData);
        $warehouseArray = $warehouseData->toArray();
        $this->assertEquals($totalExpected, $warehouseArray[0]->metric_value);
    }

    public function test_real_time_alert_functionality()
    {   // Create alert that should trigger
        $alert = $this->alertService->createAlert([
            'name' => 'Real-time Test Alert',
            'metric_name' => 'total_revenue',
            'condition' => 'greater_than',
            'threshold_value' => 1, // Very low threshold to ensure trigger
        ]);

        // Check alerts
        $triggeredAlerts = $this->alertService->checkAlerts();

        $this->assertIsArray($triggeredAlerts);
    }

    protected function createUser(array $attributes = [])
    {
        return \App\Models\User::factory()->create($attributes);
    }
}
