<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'Dashboard' }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
        
        body {
            font-family: 'Inter', sans-serif;
            background: white;
            min-height: 100vh;
        }
        
        .glass-morphism {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 8px 32px 0 rgba(31, 38, 135, 0.15);
        }
        
        .metric-card {
            @apply glass-morphism rounded-xl p-6 transition-all duration-300 hover:scale-105 hover:shadow-2xl;
            animation: slideUp 0.6s ease-out;
        }
        
        .metric-value {
            @apply text-3xl font-bold bg-gradient-to-r from-blue-600 to-purple-600 bg-clip-text text-transparent;
        }
        
        .metric-label {
            @apply text-sm text-gray-600 mt-1 font-medium;
        }
        
        .activity-item {
            @apply border-l-2 border-blue-200 pl-4 py-2 transition-all duration-300 hover:border-blue-400;
        }
        
        .status-indicator {
            @apply w-3 h-3 rounded-full inline-block mr-2;
        }
        
        .status-indicator.healthy {
            @apply bg-green-500 animate-pulse;
        }
        
        .status-indicator.warning {
            @apply bg-yellow-500;
        }
        
        .status-indicator.error {
            @apply bg-red-500;
        }
        
        .chart-container {
            @apply glass-morphism rounded-xl p-6 transition-all duration-300 hover:shadow-2xl;
        }
        
        .quick-action-btn {
            @apply flex flex-col items-center p-6 glass-morphism rounded-xl transition-all duration-300 hover:scale-105 hover:shadow-2xl hover:bg-white/100;
            animation: fadeInUp 0.8s ease-out;
        }
        
        .nav-link {
            @apply text-gray-700 hover:text-blue-600 transition-all duration-300 hover:scale-105;
        }
        
        .nav-link.active {
            @apply text-blue-600 font-semibold;
        }
        
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        .animate-fade-in {
            animation: fadeIn 1s ease-out;
        }
        
        .gradient-text {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .premium-card {
            background: linear-gradient(135deg, rgba(255,255,255,0.9) 0%, rgba(255,255,255,0.7) 100%);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.3);
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body class="min-h-screen animate-fade-in">
    <div class="min-h-screen">
        <!-- Navigation -->
        <nav class="glass-morphism sticky top-0 z-50 border-b border-white/20">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex justify-between items-center h-16">
                    <div class="flex items-center">
                        <a href="/dashboard" class="text-3xl font-bold gradient-text mr-8 transition-all duration-300 hover:scale-105">
                            Vecna ERP
                        </a>
                        <div class="relative group">
                            <button class="nav-link flex items-center">
                                Modules <i class="fas fa-chevron-down ml-1 text-xs"></i>
                            </button>
                            <div class="absolute left-0 mt-2 w-64 glass-morphism rounded-xl opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-300 z-50">
                                <div class="py-1">
                                    <!-- Finance Module -->
                                    <div class="px-4 py-2 text-xs font-semibold text-blue-600 uppercase tracking-wider">Finance</div>
                                    <a href="/app" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-chart-line mr-2 text-blue-500"></i>Dashboard
                                    </a>
                                    <a href="/app/transactions" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-exchange-alt mr-2 text-green-500"></i>Transactions
                                    </a>
                                    <a href="/app/invoices" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-file-invoice mr-2 text-purple-500"></i>Invoices
                                    </a>
                                    <a href="/app/expenses" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-receipt mr-2 text-red-500"></i>Expenses
                                    </a>
                                    <a href="/app/expense-categories" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-tags mr-2 text-orange-500"></i>Expense Categories
                                    </a>
                                    
                                    <!-- Sales Module -->
                                    <div class="px-4 py-2 text-xs font-semibold text-blue-600 uppercase tracking-wider mt-2">Sales</div>
                                    <a href="/app" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-shopping-cart mr-2 text-orange-500"></i>Dashboard
                                    </a>
                                    <a href="/app/orders" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-clipboard-list mr-2 text-blue-500"></i>Orders
                                    </a>
                                    <a href="/app/quotations" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-file-contract mr-2 text-green-500"></i>Quotations
                                    </a>
                                    <a href="/app/receipts" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-file-invoice-dollar mr-2 text-purple-500"></i>Receipts
                                    </a>
                                    
                                    <!-- Inventory Module -->
                                    <div class="px-4 py-2 text-xs font-semibold text-blue-600 uppercase tracking-wider mt-2">Inventory</div>
                                    <a href="/app" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-boxes mr-2 text-purple-500"></i>Dashboard
                                    </a>
                                    <a href="/app/products" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-box mr-2 text-blue-500"></i>Products
                                    </a>
                                    <a href="/app/locations" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-warehouse mr-2 text-green-500"></i>Locations
                                    </a>
                                    <a href="/app/categories" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-tags mr-2 text-orange-500"></i>Categories
                                    </a>
                                    <a href="/app/units" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-ruler mr-2 text-red-500"></i>Units
                                    </a>
                                    <a href="/app/stock-adjustment" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-balance-scale mr-2 text-teal-500"></i>Stock Adjustment
                                    </a>
                                    <a href="/app/stock-transfer" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-exchange-alt mr-2 text-indigo-500"></i>Stock Transfer
                                    </a>
                                    
                                    <!-- POS Module -->
                                    <div class="px-4 py-2 text-xs font-semibold text-blue-600 uppercase tracking-wider mt-2">POS</div>
                                    <a href="/app/pos" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-cash-register mr-2 text-green-500"></i>Terminal
                                    </a>
                                    <a href="/app/receipts" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-receipt mr-2 text-blue-500"></i>Sales History
                                    </a>
                                    
                                    <!-- HR Module -->
                                    <div class="px-4 py-2 text-xs font-semibold text-blue-600 uppercase tracking-wider mt-2">HR</div>
                                    <a href="/app" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-users mr-2 text-teal-500"></i>Dashboard
                                    </a>
                                    <a href="/app/users" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-user-tie mr-2 text-blue-500"></i>Users
                                    </a>
                                    <a href="/app/roles" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-building mr-2 text-green-500"></i>Roles
                                    </a>
                                    
                                    <!-- CRM Module -->
                                    <div class="px-4 py-2 text-xs font-semibold text-blue-600 uppercase tracking-wider mt-2">CRM</div>
                                    <a href="/app" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-user-friends mr-2 text-red-500"></i>Dashboard
                                    </a>
                                    <a href="/app/users" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-users mr-2 text-blue-500"></i>Customers
                                    </a>
                                    
                                    <!-- Purchasing Module -->
                                    <div class="px-4 py-2 text-xs font-semibold text-blue-600 uppercase tracking-wider mt-2">Purchasing</div>
                                    <a href="/app" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-shopping-basket mr-2 text-indigo-500"></i>Dashboard
                                    </a>
                                    <a href="/app/purchase-orders" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-file-invoice mr-2 text-blue-500"></i>Purchase Orders
                                    </a>
                                    <a href="/app/bills" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-money-check mr-2 text-green-500"></i>Bills
                                    </a>
                                    <a href="/app/goods-receiveds" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-truck-loading mr-2 text-purple-500"></i>Goods Received
                                    </a>
                                    
                                    <!-- Analytics Module -->
                                    <div class="px-4 py-2 text-xs font-semibold text-blue-600 uppercase tracking-wider mt-2">Analytics</div>
                                    <a href="/app" class="block px-8 py-2 text-sm nav-link">
                                        <i class="fas fa-chart-pie mr-2 text-yellow-500"></i>Dashboard
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="hidden md:flex items-center space-x-8">
                        <a href="/dashboard" class="nav-link active">Dashboard</a>
                        <a href="/admin" class="nav-link">Admin Panel</a>
                        <a href="/reports" class="nav-link">Reports</a>
                    </div>
                    <div class="flex items-center space-x-4">
                        <div class="relative">
                            <button class="nav-link">
                                <i class="fas fa-bell"></i>
                                @if($system_health['pending_orders'] > 0)
                                <span class="absolute -top-1 -right-1 w-2 h-2 bg-red-500 rounded-full animate-pulse"></span>
                                @endif
                            </button>
                        </div>
                        <div class="relative group">
                            <button class="nav-link flex items-center">
                                <div class="w-8 h-8 bg-gradient-to-r from-blue-600 to-purple-600 rounded-full flex items-center justify-center text-white font-semibold">
                                    {{ strtoupper(substr($user->name ?? 'U', 0, 1)) }}
                                </div>
                                <span class="ml-2">{{ $user->name ?? 'User' }}</span>
                                <i class="fas fa-chevron-down ml-1 text-xs"></i>
                            </button>
                            <div class="absolute right-0 mt-2 w-48 glass-morphism rounded-xl opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-300 z-50">
                                <div class="py-1">
                                    <a href="/profile" class="block px-4 py-2 text-sm nav-link">Profile</a>
                                    <a href="/settings" class="block px-4 py-2 text-sm nav-link">Settings</a>
                                    <hr class="my-1 border-white/20">
                                    <form method="POST" action="{{ route('logout') }}" class="block">
                                        @csrf
                                        <button type="submit" class="w-full text-left px-4 py-2 text-sm nav-link">
                                            Logout
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </nav>

        <!-- Main Content -->
        <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
            <!-- Header -->
            <div class="flex justify-between items-center mb-8">
                <div class="animate-fade-in">
                    <h1 class="text-4xl font-bold gradient-text mb-2">{{ $title ?? 'Dashboard' }}</h1>
                    <p class="text-lg text-gray-600">{{ $message ?? 'Welcome to Vecna ERP' }}</p>
                    <p class="text-sm text-gray-500">{{ $date_range['start'] }} - {{ $date_range['end'] }}</p>
                </div>
                <div class="flex space-x-4">
                    <button class="px-6 py-3 bg-gradient-to-r from-blue-600 to-purple-600 text-white rounded-xl hover:shadow-lg transition-all duration-300 hover:scale-105">
                        <i class="fas fa-download mr-2"></i>Export Report
                    </button>
                    <button class="px-6 py-3 glass-morphism text-gray-700 rounded-xl hover:shadow-lg transition-all duration-300 hover:scale-105">
                        <i class="fas fa-calendar mr-2"></i>Date Range
                    </button>
                </div>
            </div>
            
            <!-- Financial Metrics -->
            <div class="mb-8">
                <h2 class="text-2xl font-bold text-gray-900 mb-6 animate-fade-in">Financial Overview</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                    <div class="metric-card" style="animation-delay: 0.1s;">
                        <div class="flex items-center justify-between">
                            <div>
                                <div class="metric-value">KSh {{ number_format($metrics['financial']['total_revenue'], 2) }}</div>
                                <div class="metric-label">Total Revenue</div>
                                <div class="text-xs text-gray-500 mt-1">Today: KSh {{ number_format($system_health['total_revenue_today'], 2) }}</div>
                            </div>
                            <div class="w-12 h-12 bg-gradient-to-r from-green-400 to-green-600 rounded-full flex items-center justify-center animate-pulse">
                                <i class="fas fa-dollar-sign text-white"></i>
                            </div>
                        </div>
                    </div>
                    
                    <div class="metric-card" style="animation-delay: 0.2s;">
                        <div class="flex items-center justify-between">
                            <div>
                                <div class="metric-value">KSh {{ number_format($metrics['financial']['total_expenses'], 2) }}</div>
                                <div class="metric-label">Total Expenses</div>
                            </div>
                            <div class="w-12 h-12 bg-gradient-to-r from-red-400 to-red-600 rounded-full flex items-center justify-center">
                                <i class="fas fa-receipt text-white"></i>
                            </div>
                        </div>
                    </div>
                    
                    <div class="metric-card" style="animation-delay: 0.3s;">
                        <div class="flex items-center justify-between">
                            <div>
                                <div class="metric-value {{ $metrics['financial']['net_profit'] >= 0 ? 'text-green-600' : 'text-red-600' }}">
                                    KSh {{ number_format($metrics['financial']['net_profit'], 2) }}
                                </div>
                                <div class="metric-label">Net Profit</div>
                            </div>
                            <div class="w-12 h-12 bg-gradient-to-r from-blue-400 to-blue-600 rounded-full flex items-center justify-center">
                                <i class="fas fa-chart-line text-white"></i>
                            </div>
                        </div>
                    </div>
                    
                    <div class="metric-card" style="animation-delay: 0.4s;">
                        <div class="flex items-center justify-between">
                            <div>
                                <div class="metric-value">{{ number_format($metrics['financial']['gross_profit_margin'], 1) }}%</div>
                                <div class="metric-label">Gross Profit Margin</div>
                            </div>
                            <div class="w-12 h-12 bg-gradient-to-r from-purple-400 to-purple-600 rounded-full flex items-center justify-center">
                                <i class="fas fa-percentage text-white"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Analytics Charts Section -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
                <!-- Revenue Chart -->
                <div class="chart-container" style="animation-delay: 0.5s;">
                    <h3 class="text-xl font-bold text-gray-900 mb-4">Revenue Trend</h3>
                    <canvas id="revenueChart" width="400" height="200"></canvas>
                </div>

                <!-- Sales Distribution Chart -->
                <div class="chart-container" style="animation-delay: 0.6s;">
                    <h3 class="text-xl font-bold text-gray-900 mb-4">Sales Distribution</h3>
                    <canvas id="salesChart" width="400" height="200"></canvas>
                </div>
            </div>

            <!-- Business Metrics Grid -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
                <!-- Sales -->
                <div class="premium-card rounded-xl p-6" style="animation-delay: 0.7s;">
                    <h3 class="text-xl font-bold text-gray-900 mb-4">Sales</h3>
                    <div class="space-y-4">
                        <div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Total Sales</span>
                                <span class="font-bold text-gray-900">{{ $metrics['sales']['total_sales'] }}</span>
                            </div>
                            <div class="text-xs text-gray-500">Today: {{ $system_health['total_sales_today'] }}</div>
                        </div>
                        <div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Sales Amount</span>
                                <span class="font-bold text-gray-900">KSh {{ number_format($metrics['sales']['total_sales_amount'], 2) }}</span>
                            </div>
                        </div>
                        <div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Avg Order Value</span>
                                <span class="font-bold text-gray-900">KSh {{ number_format($metrics['sales']['average_order_value'], 2) }}</span>
                            </div>
                        </div>
                        <div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Pending Orders</span>
                                <span class="font-bold {{ $metrics['sales']['pending_orders'] > 0 ? 'text-orange-600' : 'text-green-600' }}">
                                    {{ $metrics['sales']['pending_orders'] }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Inventory -->
                <div class="premium-card rounded-xl p-6" style="animation-delay: 0.8s;">
                    <h3 class="text-xl font-bold text-gray-900 mb-4">Inventory</h3>
                    <div class="space-y-4">
                        <div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Total Products</span>
                                <span class="font-bold text-gray-900">{{ $metrics['inventory']['total_products'] }}</span>
                            </div>
                            <div class="text-xs text-gray-500">Active: {{ $metrics['inventory']['active_products'] }}</div>
                        </div>
                        <div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Low Stock Alert</span>
                                <span class="font-bold {{ $metrics['inventory']['low_stock_products'] > 0 ? 'text-red-600' : 'text-green-600' }}">
                                    {{ $metrics['inventory']['low_stock_products'] }}
                                </span>
                            </div>
                        </div>
                        <div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Stock Value</span>
                                <span class="font-bold text-gray-900">KSh {{ number_format($metrics['inventory']['total_stock_value'], 2) }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- HR -->
                <div class="premium-card rounded-xl p-6" style="animation-delay: 0.9s;">
                    <h3 class="text-xl font-bold text-gray-900 mb-4">Human Resources</h3>
                    <div class="space-y-4">
                        <div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Total Employees</span>
                                <span class="font-bold text-gray-900">{{ $metrics['hr']['total_employees'] }}</span>
                            </div>
                            <div class="text-xs text-gray-500">Active: {{ $metrics['hr']['active_employees'] }}</div>
                        </div>
                        <div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">New This Month</span>
                                <span class="font-bold text-blue-600">{{ $metrics['hr']['new_employees_this_month'] }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Additional Analytics Charts -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
                <!-- Product Performance Chart -->
                <div class="chart-container">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Top Products</h3>
                    <canvas id="productChart" width="400" height="200"></canvas>
                </div>

                <!-- Customer Growth Chart -->
                <div class="chart-container">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Customer Growth</h3>
                    <canvas id="customerChart" width="400" height="200"></canvas>
                </div>

                <!-- Inventory Status Chart -->
                <div class="chart-container">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Inventory Status</h3>
                    <canvas id="inventoryChart" width="400" height="200"></canvas>
                </div>
            </div>

            <!-- Customers & Purchasing -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
                <!-- Customers -->
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Customers & Leads</h3>
                    <div class="space-y-4">
                        <div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Total Customers</span>
                                <span class="font-semibold">{{ $metrics['customers']['total_customers'] }}</span>
                            </div>
                            <div class="text-xs text-gray-500">New This Month: {{ $metrics['customers']['new_customers_this_month'] }}</div>
                        </div>
                        <div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Total Leads</span>
                                <span class="font-semibold">{{ $metrics['customers']['total_leads'] }}</span>
                            </div>
                            <div class="text-xs text-gray-500">New This Month: {{ $metrics['customers']['new_leads_this_month'] }}</div>
                        </div>
                    </div>
                </div>

                <!-- Purchasing -->
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Purchasing</h3>
                    <div class="space-y-4">
                        <div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Total Purchase Orders</span>
                                <span class="font-semibold">{{ $metrics['purchasing']['total_purchase_orders'] }}</span>
                            </div>
                        </div>
                        <div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">Pending POs</span>
                                <span class="font-semibold {{ $metrics['purchasing']['pending_purchase_orders'] > 0 ? 'text-orange-600' : 'text-green-600' }}">
                                    {{ $metrics['purchasing']['pending_purchase_orders'] }}
                                </span>
                            </div>
                        </div>
                        <div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm text-gray-600">This Month Purchases</span>
                                <span class="font-semibold">${{ number_format($metrics['purchasing']['this_month_purchases'], 2) }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- System Health -->
            <div class="bg-white rounded-lg shadow p-6 mb-8">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">System Health</h3>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                    <div>
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-gray-600">Database</span>
                            <div>
                                <span class="status-indicator {{ $system_health['database_status']['status'] }}"></span>
                                <span class="text-sm">{{ $system_health['database_status']['message'] }}</span>
                            </div>
                        </div>
                    </div>
                    <div>
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-gray-600">Storage Usage</span>
                            <span class="text-sm font-medium">{{ $system_health['storage_usage']['percentage'] }}%</span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2 mt-1">
                            <div class="bg-blue-600 h-2 rounded-full" style="width: {{ $system_health['storage_usage']['percentage'] }}%"></div>
                        </div>
                    </div>
                    <div>
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-gray-600">Active Users</span>
                            <span class="text-sm font-medium">{{ $system_health['active_users'] }}</span>
                        </div>
                    </div>
                    <div>
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-gray-600">Server Status</span>
                            <span class="status-indicator healthy"></span>
                            <span class="text-sm">Online</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent Activities -->
            <div class="grid grid-cols-1 lg:grid-cols-5 gap-8 mb-8">
                <!-- Recent Transactions -->
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Recent Transactions</h3>
                    <div class="space-y-3">
                        @forelse ($recent_activities['transactions'] as $transaction)
                            <div class="activity-item">
                                <div class="flex justify-between items-start">
                                    <div>
                                        <p class="text-sm font-medium text-gray-900">{{ $transaction->description ?? 'Transaction' }}</p>
                                        <p class="text-xs text-gray-500">{{ $transaction->user->name ?? 'System' }}</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-sm font-semibold">${{ number_format($transaction->amount, 2) }}</p>
                                        <p class="text-xs text-gray-500">{{ $transaction->created_at->diffForHumans() }}</p>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <p class="text-sm text-gray-500">No recent transactions</p>
                        @endforelse
                    </div>
                </div>

                <!-- Recent Sales -->
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Recent Sales</h3>
                    <div class="space-y-3">
                        @forelse ($recent_activities['sales'] as $sale)
                            <div class="activity-item">
                                <div class="flex justify-between items-start">
                                    <div>
                                        <p class="text-sm font-medium text-gray-900">Sale #{{ $sale->invoice_no }}</p>
                                        <p class="text-xs text-gray-500">{{ $sale->customer->name ?? 'Guest' }}</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-sm font-semibold">${{ number_format($sale->total_amount, 2) }}</p>
                                        <p class="text-xs text-gray-500">{{ $sale->created_at->diffForHumans() }}</p>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <p class="text-sm text-gray-500">No recent sales</p>
                        @endforelse
                    </div>
                </div>

                <!-- Recent Orders -->
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Recent Orders</h3>
                    <div class="space-y-3">
                        @forelse ($recent_activities['orders'] as $order)
                            <div class="activity-item">
                                <div class="flex justify-between items-start">
                                    <div>
                                        <p class="text-sm font-medium text-gray-900">Order #{{ $order->number }}</p>
                                        <p class="text-xs text-gray-500">{{ $order->customer_name }}</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-sm font-medium">{{ $order->status }}</p>
                                        <p class="text-xs text-gray-500">{{ $order->created_at->diffForHumans() }}</p>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <p class="text-sm text-gray-500">No recent orders</p>
                        @endforelse
                    </div>
                </div>

                <!-- Recent Purchase Orders -->
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Recent POs</h3>
                    <div class="space-y-3">
                        @forelse ($recent_activities['purchase_orders'] as $po)
                            <div class="activity-item">
                                <div class="flex justify-between items-start">
                                    <div>
                                        <p class="text-sm font-medium text-gray-900">PO #{{ $po->number }}</p>
                                        <p class="text-xs text-gray-500">{{ $po->supplier_name }}</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-sm font-medium">{{ $po->status }}</p>
                                        <p class="text-xs text-gray-500">{{ $po->order_date->diffForHumans() }}</p>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <p class="text-sm text-gray-500">No recent POs</p>
                        @endforelse
                    </div>
                </div>

                <!-- Recent Employees -->
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Recent Hires</h3>
                    <div class="space-y-3">
                        @forelse ($recent_activities['employees'] as $employee)
                            <div class="activity-item">
                                <div class="flex justify-between items-start">
                                    <div>
                                        <p class="text-sm font-medium text-gray-900">{{ $employee->first_name }} {{ $employee->last_name }}</p>
                                        <p class="text-xs text-gray-500">{{ $employee->department->name ?? 'No Department' }}</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-sm font-medium text-green-600">New Hire</p>
                                        <p class="text-xs text-gray-500">{{ $employee->hire_date->diffForHumans() }}</p>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <p class="text-sm text-gray-500">No recent hires</p>
                        @endforelse
                    </div>
                </div>
            </div>

            <!-- Available Modules -->
            <div class="bg-white rounded-lg shadow p-6 mb-8">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">Available ERP Modules</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    @foreach($modules ?? [] as $moduleName => $features)
                        <div class="bg-gray-50 rounded-lg p-4">
                            <h4 class="font-semibold text-gray-900 mb-3">{{ $moduleName }}</h4>
                            <div class="grid grid-cols-2 gap-2">
                                @foreach($features as $feature)
                                    <div class="flex items-center text-sm text-gray-600">
                                        <i class="fas fa-check-circle text-green-500 mr-2 text-xs"></i>
                                        {{ ucfirst($feature) }}
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- Enhanced Quick Actions -->
            <div class="premium-card rounded-xl p-6">
                <h3 class="text-2xl font-bold text-gray-900 mb-6">Quick Actions</h3>
                <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-8 gap-4">
                    <a href="/app/pos" class="quick-action-btn" style="animation-delay: 1.0s;">
                        <i class="fas fa-cash-register text-3xl text-green-500 mb-3"></i>
                        <span class="text-sm text-gray-700 font-medium">POS Terminal</span>
                    </a>
                    <a href="/app/orders/create" class="quick-action-btn" style="animation-delay: 1.1s;">
                        <i class="fas fa-plus-circle text-3xl text-orange-500 mb-3"></i>
                        <span class="text-sm text-gray-700 font-medium">New Order</span>
                    </a>
                    <a href="/app/quotations/create" class="quick-action-btn" style="animation-delay: 1.2s;">
                        <i class="fas fa-file-contract text-3xl text-blue-500 mb-3"></i>
                        <span class="text-sm text-gray-700 font-medium">New Quote</span>
                    </a>
                    <a href="/app/products/create" class="quick-action-btn" style="animation-delay: 1.3s;">
                        <i class="fas fa-box text-3xl text-purple-500 mb-3"></i>
                        <span class="text-sm text-gray-700 font-medium">Add Product</span>
                    </a>
                    <a href="/app/invoices/create" class="quick-action-btn" style="animation-delay: 1.4s;">
                        <i class="fas fa-file-invoice text-3xl text-green-500 mb-3"></i>
                        <span class="text-sm text-gray-700 font-medium">New Invoice</span>
                    </a>
                    <a href="/app/users/create" class="quick-action-btn" style="animation-delay: 1.5s;">
                        <i class="fas fa-users text-3xl text-teal-500 mb-3"></i>
                        <span class="text-sm text-gray-700 font-medium">Add Employee</span>
                    </a>
                    <a href="/app/purchase-orders/create" class="quick-action-btn" style="animation-delay: 1.6s;">
                        <i class="fas fa-shopping-cart text-3xl text-indigo-500 mb-3"></i>
                        <span class="text-sm text-gray-700 font-medium">New PO</span>
                    </a>
                    <a href="/app/bills/create" class="quick-action-btn" style="animation-delay: 1.7s;">
                        <i class="fas fa-money-check text-3xl text-yellow-500 mb-3"></i>
                        <span class="text-sm text-gray-700 font-medium">New Bill</span>
                    </a>
                </div>
            </div>
        </main>
    </div>

    <!-- Chart JavaScript -->
    <script>
        // Revenue Chart
        const revenueCtx = document.getElementById('revenueChart').getContext('2d');
        new Chart(revenueCtx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
                datasets: [{
                    label: 'Revenue',
                    data: [1200000, 1900000, 1500000, 2500000, 2200000, 3000000],
                    borderColor: 'rgb(59, 130, 246)',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    tension: 0.4,
                    borderWidth: 3
                }, {
                    label: 'Expenses',
                    data: [800000, 1100000, 900000, 1400000, 1300000, 1700000],
                    borderColor: 'rgb(168, 85, 247)',
                    backgroundColor: 'rgba(168, 85, 247, 0.1)',
                    tension: 0.4,
                    borderWidth: 3
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            color: 'gray',
                            font: {
                                size: 12
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        ticks: {
                            color: 'gray',
                            callback: function(value) {
                                return 'KSh ' + value.toLocaleString();
                            }
                        },
                        grid: {
                            color: 'rgba(0, 0, 0, 0.1)'
                        }
                    },
                    x: {
                        ticks: {
                            color: 'gray'
                        },
                        grid: {
                            color: 'rgba(0, 0, 0, 0.1)'
                        }
                    }
                }
            }
        });

        // Sales Distribution Chart
        const salesCtx = document.getElementById('salesChart').getContext('2d');
        new Chart(salesCtx, {
            type: 'doughnut',
            data: {
                labels: ['Online', 'In-Store', 'Phone', 'Wholesale'],
                datasets: [{
                    data: [30, 45, 15, 10],
                    backgroundColor: [
                        'rgba(59, 130, 246, 0.8)',
                        'rgba(147, 51, 234, 0.8)',
                        'rgba(236, 72, 153, 0.8)',
                        'rgba(34, 197, 94, 0.8)'
                    ],
                    borderColor: [
                        'rgb(59, 130, 246)',
                        'rgb(147, 51, 234)',
                        'rgb(236, 72, 153)',
                        'rgb(34, 197, 94)'
                    ],
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'right',
                        labels: {
                            color: 'gray',
                            font: {
                                size: 12
                            }
                        }
                    }
                }
            }
        });

        // Product Performance Chart
        const productCtx = document.getElementById('productChart').getContext('2d');
        new Chart(productCtx, {
            type: 'bar',
            data: {
                labels: ['Product A', 'Product B', 'Product C', 'Product D', 'Product E'],
                datasets: [{
                    label: 'Sales',
                    data: [65, 59, 80, 81, 56],
                    backgroundColor: 'rgba(59, 130, 246, 0.8)',
                    borderColor: 'rgb(59, 130, 246)',
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                indexAxis: 'y',
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    x: {
                        ticks: {
                            color: 'gray'
                        },
                        grid: {
                            color: 'rgba(0, 0, 0, 0.1)'
                        }
                    },
                    y: {
                        ticks: {
                            color: 'gray'
                        },
                        grid: {
                            color: 'rgba(0, 0, 0, 0.1)'
                        }
                    }
                }
            }
        });

        // Customer Growth Chart
        const customerCtx = document.getElementById('customerChart').getContext('2d');
        new Chart(customerCtx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
                datasets: [{
                    label: 'New Customers',
                    data: [20, 35, 40, 30, 45, 50],
                    borderColor: 'rgb(34, 197, 94)',
                    backgroundColor: 'rgba(34, 197, 94, 0.1)',
                    tension: 0.4,
                    borderWidth: 3
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        ticks: {
                            color: 'gray'
                        },
                        grid: {
                            color: 'rgba(0, 0, 0, 0.1)'
                        }
                    },
                    x: {
                        ticks: {
                            color: 'gray'
                        },
                        grid: {
                            color: 'rgba(0, 0, 0, 0.1)'
                        }
                    }
                }
            }
        });

        // Inventory Status Chart
        const inventoryCtx = document.getElementById('inventoryChart').getContext('2d');
        new Chart(inventoryCtx, {
            type: 'pie',
            data: {
                labels: ['In Stock', 'Low Stock', 'Out of Stock'],
                datasets: [{
                    data: [70, 20, 10],
                    backgroundColor: [
                        'rgba(34, 197, 94, 0.8)',
                        'rgba(251, 191, 36, 0.8)',
                        'rgba(239, 68, 68, 0.8)'
                    ],
                    borderColor: [
                        'rgb(34, 197, 94)',
                        'rgb(251, 191, 36)',
                        'rgb(239, 68, 68)'
                    ],
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: 'gray',
                            font: {
                                size: 12
                            }
                        }
                    }
                }
            }
        });
    </script>
</body>
</html>
