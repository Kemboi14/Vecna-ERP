@extends('layouts.landing')

@section('title', 'Features - Vecna ERP')
@section('description', 'Comprehensive ERP features including inventory management, financial accounting, HR, POS, CRM, and analytics.')

@section('content')
<!-- Hero Section -->
<section class="py-20 bg-gradient-to-br from-indigo-50 to-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center">
            <h1 class="text-4xl md:text-5xl font-bold text-gray-900 mb-6">
                Powerful Features for Modern Business
            </h1>
            <p class="text-xl text-gray-600 max-w-3xl mx-auto">
                Everything you need to manage your entire business operation from a single platform.
            </p>
        </div>
    </div>
</section>

<!-- Core Features -->
<section class="py-20 bg-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-16 items-center">
            <div>
                <h2 class="text-3xl font-bold text-gray-900 mb-6">Inventory Management</h2>
                <p class="text-lg text-gray-600 mb-6">
                    Take complete control of your inventory with real-time tracking, automated reordering, and multi-location support.
                </p>
                <ul class="space-y-4 mb-8">
                    <li class="flex items-start">
                        <svg class="w-6 h-6 text-indigo-600 mr-3 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span class="text-gray-700">Real-time stock tracking across multiple warehouses</span>
                    </li>
                    <li class="flex items-start">
                        <svg class="w-6 h-6 text-indigo-600 mr-3 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span class="text-gray-700">Automated reordering and low-stock alerts</span>
                    </li>
                    <li class="flex items-start">
                        <svg class="w-6 h-6 text-indigo-600 mr-3 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span class="text-gray-700">Barcode scanning and mobile inventory management</span>
                    </li>
                    <li class="flex items-start">
                        <svg class="w-6 h-6 text-indigo-600 mr-3 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span class="text-gray-700">Supplier management and purchase order tracking</span>
                    </li>
                </ul>
            </div>
            <div class="bg-gray-100 rounded-2xl p-8">
                <div class="bg-white rounded-xl p-6 shadow-sm">
                    <div class="flex items-center mb-4">
                        <div class="w-12 h-12 bg-indigo-100 rounded-lg flex items-center justify-center mr-4">
                            <svg class="w-6 h-6 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                            </svg>
                        </div>
                        <div>
                            <h4 class="font-semibold text-gray-900">Stock Overview</h4>
                            <p class="text-sm text-gray-600">Real-time inventory status</p>
                        </div>
                    </div>
                    <div class="space-y-3">
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">Total Products</span>
                            <span class="font-semibold">1,247</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">Low Stock Items</span>
                            <span class="font-semibold text-orange-600">23</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">Out of Stock</span>
                            <span class="font-semibold text-red-600">5</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Financial Management -->
<section class="py-20 bg-gray-50">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-16 items-center">
            <div class="order-2 lg:order-1">
                <div class="bg-gray-100 rounded-2xl p-8">
                    <div class="bg-white rounded-xl p-6 shadow-sm">
                        <div class="flex items-center mb-4">
                            <div class="w-12 h-12 bg-green-100 rounded-lg flex items-center justify-center mr-4">
                                <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                            </div>
                            <div>
                                <h4 class="font-semibold text-gray-900">Financial Dashboard</h4>
                                <p class="text-sm text-gray-600">Complete financial overview</p>
                            </div>
                        </div>
                        <div class="space-y-3">
                            <div class="flex justify-between items-center">
                                <span class="text-gray-600">Monthly Revenue</span>
                                <span class="font-semibold text-green-600">$124,500</span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-gray-600">Expenses</span>
                                <span class="font-semibold text-red-600">$87,200</span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-gray-600">Net Profit</span>
                                <span class="font-semibold text-blue-600">$37,300</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="order-1 lg:order-2">
                <h2 class="text-3xl font-bold text-gray-900 mb-6">Financial Management</h2>
                <p class="text-lg text-gray-600 mb-6">
                    Complete accounting solution with automated bookkeeping, financial reporting, and compliance management.
                </p>
                <ul class="space-y-4 mb-8">
                    <li class="flex items-start">
                        <svg class="w-6 h-6 text-green-600 mr-3 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span class="text-gray-700">Automated invoicing and payment processing</span>
                    </li>
                    <li class="flex items-start">
                        <svg class="w-6 h-6 text-green-600 mr-3 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span class="text-gray-700">Real-time financial dashboards and reports</span>
                    </li>
                    <li class="flex items-start">
                        <svg class="w-6 h-6 text-green-600 mr-3 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span class="text-gray-700">Tax compliance and automated reporting</span>
                    </li>
                    <li class="flex items-start">
                        <svg class="w-6 h-6 text-green-600 mr-3 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span class="text-gray-700">Budget management and cash flow forecasting</span>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</section>

<!-- All Modules Grid -->
<section class="py-20 bg-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-16">
            <h2 class="text-3xl md:text-4xl font-bold text-gray-900 mb-4">
                Complete Business Management Suite
            </h2>
            <p class="text-xl text-gray-600 max-w-3xl mx-auto">
                All the tools you need to run your business efficiently
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
            <!-- Point of Sale -->
            <div class="bg-gray-50 p-6 rounded-xl hover:shadow-lg transition-shadow">
                <div class="w-12 h-12 bg-purple-100 rounded-lg flex items-center justify-center mb-4">
                    <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/>
                    </svg>
                </div>
                <h3 class="text-xl font-semibold text-gray-900 mb-2">Point of Sale</h3>
                <p class="text-gray-600 mb-4">Fast, reliable POS system with inventory integration and comprehensive sales analytics.</p>
                <ul class="space-y-2 text-sm text-gray-600">
                    <li>• Real-time sales tracking</li>
                    <li>• Integrated payment processing</li>
                    <li>• Customer management</li>
                    <li>• Sales analytics</li>
                </ul>
            </div>

            <!-- Human Resources -->
            <div class="bg-gray-50 p-6 rounded-xl hover:shadow-lg transition-shadow">
                <div class="w-12 h-12 bg-blue-100 rounded-lg flex items-center justify-center mb-4">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                    </svg>
                </div>
                <h3 class="text-xl font-semibold text-gray-900 mb-2">Human Resources</h3>
                <p class="text-gray-600 mb-4">Complete HR management from hiring to payroll and performance tracking.</p>
                <ul class="space-y-2 text-sm text-gray-600">
                    <li>• Employee database</li>
                    <li>• Payroll management</li>
                    <li>• Attendance tracking</li>
                    <li>• Performance reviews</li>
                </ul>
            </div>

            <!-- Sales & CRM -->
            <div class="bg-gray-50 p-6 rounded-xl hover:shadow-lg transition-shadow">
                <div class="w-12 h-12 bg-red-100 rounded-lg flex items-center justify-center mb-4">
                    <svg class="w-6 h-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 8v8m-4-5v5m-4-2v2m-2 4h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                </div>
                <h3 class="text-xl font-semibold text-gray-900 mb-2">Sales & CRM</h3>
                <p class="text-gray-600 mb-4">Manage customer relationships and optimize your sales pipeline effectively.</p>
                <ul class="space-y-2 text-sm text-gray-600">
                    <li>• Lead management</li>
                    <li>• Contact management</li>
                    <li>• Sales pipeline</li>
                    <li>• Customer analytics</li>
                </ul>
            </div>

            <!-- Purchasing -->
            <div class="bg-gray-50 p-6 rounded-xl hover:shadow-lg transition-shadow">
                <div class="w-12 h-12 bg-yellow-100 rounded-lg flex items-center justify-center mb-4">
                    <svg class="w-6 h-6 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/>
                    </svg>
                </div>
                <h3 class="text-xl font-semibold text-gray-900 mb-2">Purchasing</h3>
                <p class="text-gray-600 mb-4">Streamline procurement and supplier relationships with automated workflows.</p>
                <ul class="space-y-2 text-sm text-gray-600">
                    <li>• Purchase orders</li>
                    <li>• Supplier management</li>
                    <li>• Procurement workflows</li>
                    <li>• Cost tracking</li>
                </ul>
            </div>

            <!-- Analytics -->
            <div class="bg-gray-50 p-6 rounded-xl hover:shadow-lg transition-shadow">
                <div class="w-12 h-12 bg-indigo-100 rounded-lg flex items-center justify-center mb-4">
                    <svg class="w-6 h-6 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                    </svg>
                </div>
                <h3 class="text-xl font-semibold text-gray-900 mb-2">Analytics</h3>
                <p class="text-gray-600 mb-4">Real-time dashboards and customizable reports for data-driven decisions.</p>
                <ul class="space-y-2 text-sm text-gray-600">
                    <li>• Custom dashboards</li>
                    <li>• Business intelligence</li>
                    <li>• Performance metrics</li>
                    <li>• Data export</li>
                </ul>
            </div>

            <!-- System Management -->
            <div class="bg-gray-50 p-6 rounded-xl hover:shadow-lg transition-shadow">
                <div class="w-12 h-12 bg-gray-600 rounded-lg flex items-center justify-center mb-4">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                </div>
                <h3 class="text-xl font-semibold text-gray-900 mb-2">System Management</h3>
                <p class="text-gray-600 mb-4">Complete system administration with user management and security controls.</p>
                <ul class="space-y-2 text-sm text-gray-600">
                    <li>• User management</li>
                    <li>• Role-based permissions</li>
                    <li>• System configuration</li>
                    <li>• Audit logs</li>
                </ul>
            </div>
        </div>
    </div>
</section>

<!-- CTA Section -->
<section class="py-20 bg-indigo-600">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
        <h2 class="text-3xl md:text-4xl font-bold text-white mb-4">
            Ready to Transform Your Business?
        </h2>
        <p class="text-xl text-indigo-200 mb-8">
            Start your free trial today and see how Vecna ERP can streamline your operations.
        </p>
        <a href="{{ route('register') }}" class="bg-white text-indigo-600 px-8 py-3 rounded-lg text-lg font-semibold hover:bg-gray-100 transition-colors inline-block">
            Start Free Trial
        </a>
    </div>
</section>
@endsection
