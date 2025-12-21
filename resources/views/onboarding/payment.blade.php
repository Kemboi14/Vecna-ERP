<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Complete Payment - Vecna ERP</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <meta name="csrf-token" content="{{ csrf_token() }}">
</head>
<body class="bg-gray-50">
    <div class="min-h-screen flex flex-col justify-center py-12 sm:px-6 lg:px-8">
        <div class="sm:mx-auto sm:w-full sm:max-w-md">
            <h2 class="text-center text-3xl font-extrabold text-gray-900">
                Complete Payment
            </h2>
            <p class="mt-2 text-center text-sm text-gray-600">
                Welcome {{ $tenant->business_name }}!
            </p>
        </div>

        <div class="mt-8 sm:mx-auto sm:w-full sm:max-w-md">
            <div class="bg-white py-8 px-4 shadow sm:rounded-lg sm:px-10">
                @if(session('success'))
                    <div class="mb-4 bg-green-50 border border-green-200 text-green-600 px-4 py-3 rounded">
                        {{ session('success') }}
                    </div>
                @endif

                @if($invoice)
                    <!-- Invoice Details -->
                    <div class="bg-gray-50 p-4 rounded-lg mb-6">
                        <h3 class="text-lg font-medium text-gray-900 mb-3">Invoice Details</h3>
                        <dl class="space-y-2">
                            <div class="flex justify-between">
                                <dt class="text-sm text-gray-600">Invoice Number:</dt>
                                <dd class="text-sm font-medium text-gray-900">{{ $invoice->invoice_number }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-sm text-gray-600">Plan:</dt>
                                <dd class="text-sm font-medium text-gray-900">{{ ucfirst($invoice->subscription_plan) }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-sm text-gray-600">Billing Period:</dt>
                                <dd class="text-sm font-medium text-gray-900">{{ $invoice->period_start->format('M d, Y') }} - {{ $invoice->period_end->format('M d, Y') }}</dd>
                            </div>
                            <div class="flex justify-between pt-2 border-t border-gray-200">
                                <dt class="text-base font-medium text-gray-900">Total Amount:</dt>
                                <dd class="text-base font-bold text-gray-900">KES {{ number_format($invoice->amount, 2) }}</dd>
                            </div>
                        </dl>
                    </div>

                    <!-- Payment Form -->
                    <form id="paymentForm" class="space-y-6">
                        <input type="hidden" name="invoice_id" value="{{ $invoice->id }}">

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Payment Method</label>
                            <div class="space-y-2">
                                <label class="flex items-center p-3 border border-gray-300 rounded-md cursor-pointer hover:bg-gray-50">
                                    <input type="radio" name="payment_method" value="mpesa" checked class="h-4 w-4 text-blue-600 focus:ring-blue-500">
                                    <span class="ml-3 text-sm font-medium text-gray-900">M-Pesa</span>
                                </label>
                            </div>
                        </div>

                        <div id="mpesaFields">
                            <label class="block text-sm font-medium text-gray-700">M-Pesa Phone Number</label>
                            <input type="tel" name="phone_number" placeholder="0712345678" required
                                class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm py-2 px-3 focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                            <p class="mt-1 text-sm text-gray-500">Enter the phone number to receive the STK push</p>
                        </div>

                        <div id="messageBox" class="hidden"></div>

                        <div>
                            <button type="submit" id="payButton" class="w-full flex justify-center py-3 px-4 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                                <svg id="paySpinner" class="hidden animate-spin -ml-1 mr-3 h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <span id="payButtonText">Pay KES {{ number_format($invoice->amount, 2) }}</span>
                            </button>
                        </div>

                        @if($tenant->subscription_plan === 'trial')
                        <div class="text-center">
                            <a href="{{ route('onboarding.complete') }}" class="text-sm text-blue-600 hover:text-blue-500">
                                Skip payment and start free trial →
                            </a>
                        </div>
                        @endif
                    </form>
                @else
                    <div class="text-center">
                        <p class="text-gray-600 mb-4">No pending invoice found.</p>
                        <a href="{{ route('onboarding.complete') }}" class="text-blue-600 hover:text-blue-500">
                            Continue to Dashboard →
                        </a>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <script>
        document.getElementById('paymentForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const button = document.getElementById('payButton');
            const spinner = document.getElementById('paySpinner');
            const buttonText = document.getElementById('payButtonText');
            const messageBox = document.getElementById('messageBox');
            
            // Disable button
            button.disabled = true;
            spinner.classList.remove('hidden');
            buttonText.textContent = 'Processing...';
            messageBox.classList.add('hidden');
            
            const formData = new FormData(this);
            const data = Object.fromEntries(formData);
            
            try {
                const response = await fetch('{{ route("onboarding.payment.process") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify(data)
                });
                
                const result = await response.json();
                
                if (result.success) {
                    messageBox.className = 'bg-green-50 border border-green-200 text-green-600 px-4 py-3 rounded mb-4';
                    messageBox.textContent = result.message;
                    messageBox.classList.remove('hidden');
                    
                    // Check payment status after 5 seconds
                    setTimeout(() => {
                        window.location.href = '{{ route("onboarding.complete") }}';
                    }, 10000);
                } else {
                    messageBox.className = 'bg-red-50 border border-red-200 text-red-600 px-4 py-3 rounded mb-4';
                    messageBox.textContent = result.message;
                    messageBox.classList.remove('hidden');
                    
                    button.disabled = false;
                    spinner.classList.add('hidden');
                    buttonText.textContent = 'Pay KES {{ number_format($invoice->amount ?? 0, 2) }}';
                }
            } catch (error) {
                messageBox.className = 'bg-red-50 border border-red-200 text-red-600 px-4 py-3 rounded mb-4';
                messageBox.textContent = 'Payment failed. Please try again.';
                messageBox.classList.remove('hidden');
                
                button.disabled = false;
                spinner.classList.add('hidden');
                buttonText.textContent = 'Pay KES {{ number_format($invoice->amount ?? 0, 2) }}';
            }
        });
    </script>
</body>
</html>
