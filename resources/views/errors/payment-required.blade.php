<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Required</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
    <div class="min-h-screen flex items-center justify-center">
        <div class="max-w-md w-full bg-white shadow-lg rounded-lg p-8">
            <div class="text-center">
                <svg class="mx-auto h-16 w-16 text-yellow-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <h1 class="mt-4 text-2xl font-bold text-gray-900">Payment Required</h1>
                <p class="mt-2 text-gray-600">
                    Your payment is past due. Please make a payment to continue using the service.
                </p>
                
                @if(isset($days_left) && $days_left > 0)
                <div class="mt-4 p-4 bg-yellow-50 rounded-lg border-2 border-yellow-200">
                    <p class="text-lg font-semibold text-yellow-800">
                        {{ $days_left }} {{ $days_left == 1 ? 'day' : 'days' }} remaining
                    </p>
                    <p class="mt-1 text-sm text-yellow-700">
                        Your service will be suspended if payment is not received within the grace period.
                    </p>
                </div>
                @else
                <div class="mt-4 p-4 bg-red-50 rounded-lg border-2 border-red-200">
                    <p class="text-sm font-semibold text-red-800">
                        Grace period expired
                    </p>
                    <p class="mt-1 text-sm text-red-700">
                        Your service will be suspended shortly.
                    </p>
                </div>
                @endif
                
                <div class="mt-6 p-4 bg-gray-50 rounded-lg">
                    <p class="text-sm text-gray-700">
                        <strong>Current Plan:</strong> {{ $status['plan_name'] ?? 'None' }}
                    </p>
                    @if(isset($status['current_period_ends_at']))
                    <p class="mt-2 text-sm text-gray-700">
                        <strong>Period Ended:</strong> {{ $status['current_period_ends_at']->format('F j, Y') }}
                    </p>
                    @endif
                </div>
                
                <div class="mt-6 space-y-3">
                    <a href="/admin/subscription/payment" class="block w-full bg-green-600 text-white px-4 py-2 rounded-md hover:bg-green-700 transition">
                        Make Payment Now
                    </a>
                    <a href="/admin/subscription/manage" class="block w-full bg-gray-200 text-gray-700 px-4 py-2 rounded-md hover:bg-gray-300 transition">
                        View Subscription Details
                    </a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
