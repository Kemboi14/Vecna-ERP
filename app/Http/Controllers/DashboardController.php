<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Carbon\Carbon;

class DashboardController extends Controller
{
    /**
     * Display the comprehensive admin dashboard.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $tenant = tenant();
        
        // Date ranges for analytics
        $startDate = Carbon::now()->startOfMonth();
        $endDate = Carbon::now()->endOfMonth();
        
        // Initialize metrics with default values
        $metrics = [
            'financial' => [
                'total_revenue' => 0,
                'total_expenses' => 0,
                'net_profit' => 0,
                'gross_profit_margin' => 0,
            ],
            'sales' => [
                'total_sales' => 0,
                'total_sales_amount' => 0,
                'average_order_value' => 0,
                'pending_orders' => 0,
            ],
            'inventory' => [
                'total_products' => 0,
                'active_products' => 0,
                'low_stock_products' => 0,
                'total_stock_value' => 0,
            ],
            'hr' => [
                'total_employees' => 0,
                'active_employees' => 0,
                'new_employees_this_month' => 0,
            ],
            'customers' => [
                'total_customers' => 0,
                'new_customers_this_month' => 0,
                'total_leads' => 0,
                'new_leads_this_month' => 0,
            ],
            'purchasing' => [
                'total_purchase_orders' => 0,
                'pending_purchase_orders' => 0,
                'this_month_purchases' => 0,
            ],
        ];
        
        // Try to get real data from modules (with error handling)
        try {
            // Financial Metrics
            if (class_exists('Modules\Finance\Models\Transaction')) {
                $totalRevenue = \Modules\Finance\Models\Transaction::where('type', 'credit')
                    ->whereBetween('transaction_date', [$startDate, $endDate])
                    ->sum('amount');
                $totalExpenses = \Modules\Finance\Models\Transaction::where('type', 'debit')
                    ->whereBetween('transaction_date', [$startDate, $endDate])
                    ->sum('amount');
                $netProfit = $totalRevenue - $totalExpenses;
                $grossProfitMargin = $totalRevenue > 0 ? ($netProfit / $totalRevenue) * 100 : 0;
                
                $metrics['financial'] = [
                    'total_revenue' => $totalRevenue,
                    'total_expenses' => $totalExpenses,
                    'net_profit' => $netProfit,
                    'gross_profit_margin' => $grossProfitMargin,
                ];
            }
            
            // Sales Metrics
            if (class_exists('Modules\POS\Models\Sale')) {
                $totalSales = \Modules\POS\Models\Sale::whereBetween('created_at', [$startDate, $endDate])->count();
                $totalSalesAmount = \Modules\POS\Models\Sale::whereBetween('created_at', [$startDate, $endDate])->sum('total_amount');
                $averageOrderValue = $totalSales > 0 ? $totalSalesAmount / $totalSales : 0;
                
                $metrics['sales'] = [
                    'total_sales' => $totalSales,
                    'total_sales_amount' => $totalSalesAmount,
                    'average_order_value' => $averageOrderValue,
                    'pending_orders' => 0, // Will be updated below
                ];
            }
            
            if (class_exists('Modules\Sales\Models\Order')) {
                $pendingOrders = \Modules\Sales\Models\Order::where('status', 'pending')->count();
                $metrics['sales']['pending_orders'] = $pendingOrders;
            }
            
            // Inventory Metrics
            if (class_exists('Modules\Inventory\Models\Product')) {
                $totalProducts = \Modules\Inventory\Models\Product::count();
                $activeProducts = \Modules\Inventory\Models\Product::where('is_active', true)->count();
                
                $metrics['inventory'] = [
                    'total_products' => $totalProducts,
                    'active_products' => $activeProducts,
                    'low_stock_products' => 0, // Will be updated below
                    'total_stock_value' => 0, // Will be updated below
                ];
                
                if (class_exists('Modules\Inventory\Models\Stock')) {
                    $lowStockProducts = \Modules\Inventory\Models\Product::where('alert_quantity', '>', 0)
                        ->whereHas('stocks', function($query) {
                            $query->where('quantity', '<=', \DB::raw('products.alert_quantity'));
                        })->count();
                    $metrics['inventory']['low_stock_products'] = $lowStockProducts;
                    
                    $totalStockValue = \Modules\Inventory\Models\Stock::with('product')
                        ->get()
                        ->sum(fn($stock) => $stock->quantity * ($stock->product->selling_price ?? 0));
                    $metrics['inventory']['total_stock_value'] = $totalStockValue;
                }
            }
            
            // HR Metrics
            if (class_exists('Modules\HR\Models\Employee')) {
                $totalEmployees = \Modules\HR\Models\Employee::count();
                $activeEmployees = \Modules\HR\Models\Employee::where('status', 'active')->count();
                $newEmployeesThisMonth = \Modules\HR\Models\Employee::where('hire_date', '>=', $startDate)->count();
                
                $metrics['hr'] = [
                    'total_employees' => $totalEmployees,
                    'active_employees' => $activeEmployees,
                    'new_employees_this_month' => $newEmployeesThisMonth,
                ];
            }
            
            // Customer Metrics
            if (class_exists('Modules\CRM\Models\Customer')) {
                $totalCustomers = \Modules\CRM\Models\Customer::count();
                $newCustomersThisMonth = \Modules\CRM\Models\Customer::where('created_at', '>=', $startDate)->count();
                
                $metrics['customers']['total_customers'] = $totalCustomers;
                $metrics['customers']['new_customers_this_month'] = $newCustomersThisMonth;
                
                if (class_exists('Modules\CRM\Models\Lead')) {
                    $totalLeads = \Modules\CRM\Models\Lead::count();
                    $newLeadsThisMonth = \Modules\CRM\Models\Lead::where('created_at', '>=', $startDate)->count();
                    
                    $metrics['customers']['total_leads'] = $totalLeads;
                    $metrics['customers']['new_leads_this_month'] = $newLeadsThisMonth;
                }
            }
            
            // Purchasing Metrics
            if (class_exists('Modules\Purchasing\Models\PurchaseOrder')) {
                $totalPurchaseOrders = \Modules\Purchasing\Models\PurchaseOrder::count();
                $pendingPurchaseOrders = \Modules\Purchasing\Models\PurchaseOrder::where('status', 'pending')->count();
                
                $metrics['purchasing'] = [
                    'total_purchase_orders' => $totalPurchaseOrders,
                    'pending_purchase_orders' => $pendingPurchaseOrders,
                    'this_month_purchases' => 0, // Will be updated below
                ];
                
                $thisMonthPurchases = \Modules\Purchasing\Models\PurchaseOrder::whereBetween('order_date', [$startDate, $endDate])
                    ->with('items')
                    ->get()
                    ->sum(fn($po) => $po->items->sum(fn($item) => ($item->quantity ?? 0) * ($item->unit_price ?? 0)));
                $metrics['purchasing']['this_month_purchases'] = $thisMonthPurchases;
            }
            
        } catch (\Exception $e) {
            // Log error but continue with default values
            \Log::error('Dashboard data fetch error: ' . $e->getMessage());
        }
        
        // System Health
        $systemHealth = [
            'database_status' => $this->checkDatabaseHealth(),
            'storage_usage' => $this->getStorageUsage(),
            'active_users' => $this->getActiveUsersCount(),
            'total_sales_today' => 0,
            'total_revenue_today' => 0,
            'pending_orders' => 0,
        ];
        
        // Try to get today's metrics
        try {
            if (class_exists('Modules\POS\Models\Sale')) {
                $systemHealth['total_sales_today'] = \Modules\POS\Models\Sale::whereDate('created_at', today())->count();
            }
            if (class_exists('Modules\Finance\Models\Transaction')) {
                $systemHealth['total_revenue_today'] = \Modules\Finance\Models\Transaction::where('type', 'credit')->whereDate('transaction_date', today())->sum('amount');
            }
            if (class_exists('Modules\Sales\Models\Order')) {
                $systemHealth['pending_orders'] = \Modules\Sales\Models\Order::where('status', 'pending')->count();
            }
        } catch (\Exception $e) {
            \Log::error('Today metrics error: ' . $e->getMessage());
        }
        
        // Recent Activities (with error handling)
        $recentActivities = [
            'transactions' => collect([]),
            'sales' => collect([]),
            'employees' => collect([]),
            'orders' => collect([]),
            'purchase_orders' => collect([]),
        ];
        
        try {
            if (class_exists('Modules\Finance\Models\Transaction')) {
                $recentActivities['transactions'] = \Modules\Finance\Models\Transaction::with(['user', 'branch'])
                    ->orderBy('created_at', 'desc')
                    ->limit(5)
                    ->get();
            }
            
            if (class_exists('Modules\POS\Models\Sale')) {
                $recentActivities['sales'] = \Modules\POS\Models\Sale::with(['customer', 'user', 'location'])
                    ->orderBy('created_at', 'desc')
                    ->limit(5)
                    ->get();
            }
            
            if (class_exists('Modules\HR\Models\Employee')) {
                $recentActivities['employees'] = \Modules\HR\Models\Employee::orderBy('hire_date', 'desc')
                    ->limit(5)
                    ->get();
            }
            
            if (class_exists('Modules\Sales\Models\Order')) {
                $recentActivities['orders'] = \Modules\Sales\Models\Order::with(['invoice'])
                    ->orderBy('created_at', 'desc')
                    ->limit(5)
                    ->get();
            }
            
            if (class_exists('Modules\Purchasing\Models\PurchaseOrder')) {
                $recentActivities['purchase_orders'] = \Modules\Purchasing\Models\PurchaseOrder::orderBy('order_date', 'desc')
                    ->limit(5)
                    ->get();
            }
        } catch (\Exception $e) {
            \Log::error('Recent activities error: ' . $e->getMessage());
        }
        
        // Available modules and features
        $modules = [
            'Finance' => ['transactions', 'expenses', 'invoices', 'payments', 'reports'],
            'Sales' => ['orders', 'quotations', 'receipts', 'invoices', 'customers'],
            'Inventory' => ['products', 'stocks', 'categories', 'units', 'locations', 'alerts'],
            'POS' => ['terminal', 'sales', 'reports', 'shifts'],
            'HR' => ['employees', 'departments', 'payroll', 'leaves', 'payslips'],
            'CRM' => ['customers', 'leads', 'sales pipelines', 'suppliers', 'delivery tracking'],
            'Purchasing' => ['purchase orders', 'bills', 'goods received', 'supplier catalogs'],
            'Analytics' => ['reports', 'dashboards', 'metrics', 'alerts', 'ETL services'],
            'System' => ['monitoring', 'backup', 'performance', 'queue services', 'logs'],
        ];
        
        return view('dashboard', [
            'user' => $user,
            'tenant' => $tenant,
            'metrics' => $metrics,
            'recent_activities' => $recentActivities,
            'system_health' => $systemHealth,
            'date_range' => [
                'start' => $startDate->format('M j, Y'),
                'end' => $endDate->format('M j, Y'),
            ],
            'modules' => $modules,
            'title' => 'Vecna ERP Dashboard',
            'message' => 'Welcome to your comprehensive ERP dashboard',
            'timestamp' => Carbon::now()->format('Y-m-d H:i:s'),
        ]);
    }
    
    private function checkDatabaseHealth(): array
    {
        try {
            \DB::select('SELECT 1');
            return ['status' => 'healthy', 'message' => 'Database connection is working'];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => 'Database connection failed'];
        }
    }
    
    private function getStorageUsage(): array
    {
        $totalSpace = disk_total_space('/');
        $freeSpace = disk_free_space('/');
        $usedSpace = $totalSpace - $freeSpace;
        
        return [
            'total' => $this->formatBytes($totalSpace),
            'used' => $this->formatBytes($usedSpace),
            'free' => $this->formatBytes($freeSpace),
            'percentage' => round(($usedSpace / $totalSpace) * 100, 2),
        ];
    }
    
    private function getActiveUsersCount(): int
    {
        try {
            return \DB::table('sessions')
                ->where('last_activity', '>=', now()->subMinutes(5)->timestamp)
                ->count();
        } catch (\Exception $e) {
            return 0;
        }
    }
    
    private function formatBytes($bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        
        $bytes /= pow(1024, $pow);
        
        return round($bytes, 2) . ' ' . $units[$pow];
    }
}
