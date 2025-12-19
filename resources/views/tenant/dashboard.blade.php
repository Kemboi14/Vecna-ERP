<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - {{ $tenant->name }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50">
    <!-- Navigation -->
    <nav class="bg-white shadow-sm border-b border-gray-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-16">
                <div class="flex items-center">
                    <h1 class="text-xl font-semibold text-gray-900">{{ $tenant->name }}</h1>
                </div>
                <div class="flex items-center space-x-4">
                    <span class="text-sm text-gray-600">{{ Auth::user()->name }}</span>
                    <a href="{{ route('logout') }}" class="text-sm text-gray-500 hover:text-gray-700">Sign Out</a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <main class="max-w-7xl mx-auto py-6 sm:px-6 lg:px-8">
        <div class="px-4 py-6 sm:px-0">
            <div class="border-4 border-dashed border-gray-200 rounded-lg h-96 flex items-center justify-center">
                <div class="text-center">
                    <h2 class="text-2xl font-bold text-gray-900 mb-4">Welcome to Vecna ERP</h2>
                    <p class="text-gray-600 mb-8">Your tenant dashboard is ready. The full ERP interface will be implemented here.</p>
                    
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                        <div class="bg-white p-4 rounded-lg shadow">
                            <div class="text-2xl font-bold text-indigo-600">Inventory</div>
                            <p class="text-sm text-gray-600">Manage stock</p>
                        </div>
                        <div class="bg-white p-4 rounded-lg shadow">
                            <div class="text-2xl font-bold text-green-600">Finance</div>
                            <p class="text-sm text-gray-600">Track finances</p>
                        </div>
                        <div class="bg-white p-4 rounded-lg shadow">
                            <div class="text-2xl font-bold text-purple-600">Sales</div>
                            <p class="text-sm text-gray-600">Manage sales</p>
                        </div>
                        <div class="bg-white p-4 rounded-lg shadow">
                            <div class="text-2xl font-bold text-blue-600">HR</div>
                            <p class="text-sm text-gray-600">Manage staff</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
