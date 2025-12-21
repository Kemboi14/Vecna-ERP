<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Access Denied</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
    <div class="min-h-screen flex items-center justify-center">
        <div class="max-w-md w-full bg-white shadow-lg rounded-lg p-8">
            <div class="text-center">
                <svg class="mx-auto h-16 w-16 text-orange-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                </svg>
                <h1 class="mt-4 text-2xl font-bold text-gray-900">Module Access Denied</h1>
                <p class="mt-2 text-gray-600">
                    The <strong>{{ $module }}</strong> module is not available in your current plan.
                </p>
                
                <div class="mt-6 p-4 bg-orange-50 rounded-lg">
                    <p class="text-sm text-gray-700">
                        <strong>Your Current Plan:</strong> {{ $current_plan }}
                    </p>
                    <p class="mt-3 text-sm text-gray-600">
                        Upgrade your plan to access this module and unlock more features.
                    </p>
                </div>
                
                <div class="mt-6 space-y-3">
                    <a href="/admin/subscription/upgrade" class="block w-full bg-blue-600 text-white px-4 py-2 rounded-md hover:bg-blue-700 transition">
                        Upgrade Plan
                    </a>
                    <a href="/admin" class="block w-full bg-gray-200 text-gray-700 px-4 py-2 rounded-md hover:bg-gray-300 transition">
                        Go to Dashboard
                    </a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
