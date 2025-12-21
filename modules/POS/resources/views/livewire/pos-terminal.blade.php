<div class="pos-container bg-gray-100 dark:bg-gray-900 min-h-screen p-4" x-data="{ showQuickPay: false, showHeldCarts: false }">
    <!-- Top Bar -->
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm p-3 mb-4 flex items-center justify-between">
        <div class="flex items-center gap-4">
            <h2 class="text-2xl font-bold text-gray-800 dark:text-white flex items-center gap-2">
                <svg class="w-8 h-8 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/>
                </svg>
                Point of Sale
            </h2>
            <div class="text-sm text-gray-600 dark:text-gray-400">
                <span class="font-semibold">{{ auth()->user()->name }}</span> | {{ now()->format('D, M d, Y H:i') }}
            </div>
        </div>
        
        <div class="flex items-center gap-2">
            <button @click="showHeldCarts = true" class="px-4 py-2 bg-blue-500 text-white rounded-lg hover:bg-blue-600 flex items-center gap-2">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/>
                </svg>
                Held ({{ count($held_carts) }})
            </button>
            <button wire:click="clearCart" class="px-4 py-2 bg-red-500 text-white rounded-lg hover:bg-red-600">
                Clear Cart
            </button>
        </div>
    </div>

    <div class="grid grid-cols-12 gap-4">
        <!-- Products Section (Left) -->
        <div class="col-span-12 lg:col-span-8">
            <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm p-4">
                <!-- Search & Filters -->
                <div class="mb-4 grid grid-cols-12 gap-3">
                    <div class="col-span-12 md:col-span-7">
                        <input 
                            type="text" 
                            wire:model.live.debounce.300ms="search" 
                            placeholder="🔍 Search by product name, SKU, or barcode (F2)" 
                            class="w-full p-3 rounded-lg border dark:border-gray-700 dark:bg-gray-700 dark:text-white focus:ring-2 focus:ring-green-500 outline-none text-lg"
                            autofocus
                            x-on:keydown.f2.prevent="$el.focus()"
                        >
                    </div>
                    <div class="col-span-12 md:col-span-3">
                        <select wire:model.live="location_id" class="w-full p-3 rounded-lg border dark:border-gray-700 dark:bg-gray-700 dark:text-white focus:ring-2 focus:ring-green-500 outline-none">
                            @foreach($locations as $loc)
                                <option value="{{ $loc->id }}">📍 {{ $loc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-span-12 md:col-span-2">
                        <select wire:model.live="customer_id" class="w-full p-3 rounded-lg border dark:border-gray-700 dark:bg-gray-700 dark:text-white focus:ring-2 focus:ring-green-500 outline-none">
                            <option value="">Walk-in</option>
                            @foreach($customers as $customer)
                                <option value="{{ $customer->id }}">{{ $customer->company_name ?? $customer->contact_person }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <!-- Products Grid -->
                <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-3 overflow-y-auto" style="max-height: calc(100vh - 280px);">
                    @forelse($products as $product)
                        <div 
                            wire:click="addToCart({{ $product->id }})"
                            class="product-card cursor-pointer border-2 border-gray-200 dark:border-gray-700 rounded-lg p-3 hover:border-green-500 hover:shadow-lg transition-all active:scale-95 bg-gradient-to-br from-white to-gray-50 dark:from-gray-700 dark:to-gray-800"
                        >
                            <div class="text-sm font-bold text-gray-800 dark:text-gray-100 truncate mb-1">{{ $product->name }}</div>
                            <div class="text-xs text-gray-500 dark:text-gray-400 mb-2">SKU: {{ $product->sku }}</div>
                            <div class="flex justify-between items-center">
                                <span class="text-lg text-green-600 dark:text-green-400 font-bold">KES {{ number_format($product->selling_price, 2) }}</span>
                                @php
                                    $stock = $product->stocks->where('location_id', $location_id)->first();
                                    $stockQty = $stock ? $stock->quantity : 0;
                                @endphp
                                <span class="text-xs px-2 py-1 rounded {{ $stockQty > 10 ? 'bg-green-100 text-green-700' : ($stockQty > 0 ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700') }}">
                                    {{ $stockQty }}
                                </span>
                            </div>
                        </div>
                    @empty
                        <div class="col-span-full text-center py-20">
                            <svg class="w-20 h-20 mx-auto text-gray-300 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                            <p class="text-gray-500 text-lg">
                                @if(strlen($search) < 2)
                                    Type at least 2 characters to search products...
                                @else
                                    No products found for "{{ $search }}"
                                @endif
                            </p>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- Cart Section (Right) -->
        <div class="col-span-12 lg:col-span-4 space-y-4">
            <!-- Cart Items -->
            <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm p-4">
                <h3 class="text-lg font-bold mb-3 flex items-center gap-2 dark:text-white border-b pb-2">
                    🛒 Cart Items ({{ count($cart) }})
                </h3>

                <div class="cart-items overflow-y-auto space-y-2" style="max-height: 300px;">
                    @forelse($cart as $id => $item)
                        <div class="flex items-center gap-2 p-2 bg-gray-50 dark:bg-gray-700 rounded-lg">
                            <div class="flex-grow">
                                <div class="text-sm font-semibold dark:text-gray-200 truncate">{{ $item['name'] }}</div>
                                <div class="text-xs text-gray-500">{{ $item['sku'] }} • KES {{ number_format($item['price'], 2) }}</div>
                            </div>
                            <div class="flex items-center gap-1">
                                <button wire:click="decrementQuantity({{ $id }})" class="w-7 h-7 bg-red-500 text-white rounded hover:bg-red-600">−</button>
                                <input 
                                    type="number" 
                                    value="{{ $item['quantity'] }}"
                                    wire:change="updateQuantity({{ $id }}, $event.target.value)"
                                    class="w-14 p-1 text-center rounded border dark:border-gray-600 dark:bg-gray-600 dark:text-white"
                                    min="1"
                                    max="{{ $item['stock_available'] }}"
                                >
                                <button wire:click="incrementQuantity({{ $id }})" class="w-7 h-7 bg-green-500 text-white rounded hover:bg-green-600">+</button>
                            </div>
                            <div class="text-sm font-bold dark:text-white w-20 text-right">
                                {{ number_format($item['price'] * $item['quantity'], 2) }}
                            </div>
                            <button wire:click="removeFromCart({{ $id }})" class="text-red-500 hover:bg-red-50 p-1 rounded">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                </svg>
                            </button>
                        </div>
                    @empty
                        <div class="text-center py-12 text-gray-400">
                            <svg class="w-16 h-16 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/>
                            </svg>
                            <p>Cart is empty</p>
                            <p class="text-xs mt-1">Click products to add</p>
                        </div>
                    @endforelse
                </div>

                @if(!empty($cart))
                    <div class="mt-3 pt-3 border-t">
                        <button wire:click="holdCart" class="w-full p-2 bg-yellow-500 text-white rounded hover:bg-yellow-600 flex items-center justify-center gap-2">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/>
                            </svg>
                            Hold Cart (F3)
                        </button>
                    </div>
                @endif
            </div>

            <!-- Payment Summary -->
            <div class="bg-gradient-to-br from-green-50 to-green-100 dark:from-gray-800 dark:to-gray-900 border-2 border-green-500 rounded-lg p-4 shadow-lg">
                <div class="space-y-2 mb-3">
                    <div class="flex justify-between text-sm dark:text-gray-300">
                        <span>Subtotal:</span>
                        <span class="font-semibold">KES {{ number_format($this->subtotal, 2) }}</span>
                    </div>
                    
                    <div class="flex justify-between items-center text-sm">
                        <span class="dark:text-gray-300">Discount:</span>
                        <div class="flex items-center gap-2">
                            <select wire:model.live="discount_type" class="p-1 text-xs rounded border dark:bg-gray-700 dark:text-white">
                                <option value="fixed">KES</option>
                                <option value="percentage">%</option>
                            </select>
                            <input 
                                type="number" 
                                wire:model.live="discount" 
                                class="w-20 text-right p-1 rounded border dark:bg-gray-700 dark:text-white"
                                min="0"
                                step="0.01"
                            >
                        </div>
                    </div>
                    
                    <div class="flex justify-between text-sm dark:text-gray-300">
                        <span>Discount Amount:</span>
                        <span class="font-semibold text-red-600">- KES {{ number_format($this->discount_amount, 2) }}</span>
                    </div>
                    
                    <div class="flex justify-between text-sm dark:text-gray-300">
                        <span>Tax ({{ $tax_rate }}%):</span>
                        <span class="font-semibold">KES {{ number_format($this->tax_amount, 2) }}</span>
                    </div>
                    
                    <hr class="border-green-300 dark:border-gray-700">
                    
                    <div class="flex justify-between text-2xl font-bold dark:text-white">
                        <span>Total:</span>
                        <span class="text-green-600 dark:text-green-400">KES {{ number_format($this->total, 2) }}</span>
                    </div>
                </div>

                <div class="space-y-2">
                    <div>
                        <label class="text-xs text-gray-600 dark:text-gray-400">Payment Method</label>
                        <div class="grid grid-cols-3 gap-2 mt-1">
                            <button 
                                wire:click="$set('payment_method', 'cash')"
                                class="p-2 rounded border-2 {{ $payment_method === 'cash' ? 'border-green-500 bg-green-100 dark:bg-green-900' : 'border-gray-300' }}"
                            >
                                💵 Cash
                            </button>
                            <button 
                                wire:click="$set('payment_method', 'mpesa')"
                                class="p-2 rounded border-2 {{ $payment_method === 'mpesa' ? 'border-green-500 bg-green-100 dark:bg-green-900' : 'border-gray-300' }}"
                            >
                                📱 M-Pesa
                            </button>
                            <button 
                                wire:click="$set('payment_method', 'card')"
                                class="p-2 rounded border-2 {{ $payment_method === 'card' ? 'border-green-500 bg-green-100 dark:bg-green-900' : 'border-gray-300' }}"
                            >
                                💳 Card
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="text-xs text-gray-600 dark:text-gray-400">Amount Paid</label>
                        <input 
                            type="number" 
                            wire:model.live="customer_paid" 
                            class="w-full p-3 rounded border-2 border-gray-300 dark:bg-gray-700 dark:text-white text-lg font-bold"
                            placeholder="0.00"
                            min="0"
                            step="0.01"
                        >
                    </div>

                    @if($customer_paid > 0)
                        <div class="p-2 bg-blue-100 dark:bg-blue-900 rounded text-center">
                            <div class="text-xs text-gray-600 dark:text-gray-400">Change</div>
                            <div class="text-xl font-bold text-blue-600 dark:text-blue-400">KES {{ number_format($this->change, 2) }}</div>
                        </div>
                    @endif

                    <div class="grid grid-cols-2 gap-2 pt-2">
                        <button 
                            @click="showQuickPay = true" 
                            class="p-3 bg-blue-500 text-white rounded-lg hover:bg-blue-600 font-bold {{ empty($cart) ? 'opacity-50 cursor-not-allowed' : '' }}"
                            @if(empty($cart)) disabled @endif
                        >
                            💰 Quick Pay
                        </button>
                        <button 
                            wire:click="checkout" 
                            class="p-3 bg-green-600 hover:bg-green-700 text-white font-bold rounded-lg transition-all shadow-lg active:scale-95 text-lg {{ empty($cart) ? 'opacity-50 cursor-not-allowed' : '' }}"
                            @if(empty($cart)) disabled @endif
                        >
                            ✓ Checkout (F4)
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Held Carts Modal -->
    <div x-show="showHeldCarts" x-cloak class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white dark:bg-gray-800 rounded-lg p-6 w-full max-w-2xl max-h-[80vh] overflow-auto">
            <h3 class="text-xl font-bold mb-4 dark:text-white">Held Carts</h3>
            @forelse($held_carts as $name => $held)
                <div class="flex items-center justify-between p-3 bg-gray-50 dark:bg-gray-700 rounded mb-2">
                    <div>
                        <div class="font-semibold dark:text-white">{{ $name }}</div>
                        <div class="text-sm text-gray-600 dark:text-gray-400">{{ count($held['cart']) }} items • {{ $held['timestamp'] }}</div>
                    </div>
                    <div class="flex gap-2">
                        <button wire:click="retrieveCart('{{ $name }}')" @click="showHeldCarts = false" class="px-4 py-2 bg-green-500 text-white rounded hover:bg-green-600">
                            Retrieve
                        </button>
                        <button wire:click="deleteHeldCart('{{ $name }}')" class="px-4 py-2 bg-red-500 text-white rounded hover:bg-red-600">
                            Delete
                        </button>
                    </div>
                </div>
            @empty
                <p class="text-center text-gray-500 py-8">No held carts</p>
            @endforelse
            <button @click="showHeldCarts = false" class="w-full mt-4 p-2 bg-gray-300 dark:bg-gray-600 text-gray-800 dark:text-white rounded hover:bg-gray-400">
                Close
            </button>
        </div>
    </div>

    <!-- Quick Pay Modal -->
    <div x-show="showQuickPay" x-cloak class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white dark:bg-gray-800 rounded-lg p-6 w-full max-w-md">
            <h3 class="text-xl font-bold mb-4 dark:text-white">Quick Payment</h3>
            <div class="text-3xl font-bold text-center mb-4 text-green-600">KES {{ number_format($this->total, 2) }}</div>
            <div class="grid grid-cols-3 gap-2 mb-4">
                @foreach([100, 200, 500, 1000, 2000, 5000] as $amount)
                    <button 
                        @click="$wire.customer_paid = {{ $amount }}; showQuickPay = false" 
                        class="p-3 bg-gray-200 dark:bg-gray-700 rounded hover:bg-gray-300 font-bold"
                    >
                        {{ $amount }}
                    </button>
                @endforeach
            </div>
            <button 
                @click="$wire.customer_paid = {{ $this->total }}; showQuickPay = false" 
                class="w-full p-3 bg-green-500 text-white rounded hover:bg-green-600 font-bold mb-2"
            >
                Exact Amount
            </button>
            <button @click="showQuickPay = false" class="w-full p-2 bg-gray-300 dark:bg-gray-600 text-gray-800 dark:text-white rounded hover:bg-gray-400">
                Cancel
            </button>
        </div>
    </div>

    <!-- Receipt Modal -->
    @if($show_receipt && $recent_sale)
        <div class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
            <div class="bg-white rounded-lg p-6 w-full max-w-md">
                <div id="receipt-content" class="font-mono text-sm">
                    <div class="text-center mb-4 border-b-2 border-dashed pb-4">
                        <h2 class="text-xl font-bold">{{ config('app.name') }}</h2>
                        <p class="text-xs">{{ $recent_sale->location->name }}</p>
                        <p class="text-xs">Tel: +254 700 000 000</p>
                        <p class="text-xs">PIN: P051234567X</p>
                    </div>

                    <div class="mb-4 text-xs">
                        <div class="flex justify-between"><span>Invoice:</span> <span class="font-bold">{{ $recent_sale->invoice_no }}</span></div>
                        <div class="flex justify-between"><span>Date:</span> <span>{{ $recent_sale->created_at->format('d/m/Y H:i') }}</span></div>
                        <div class="flex justify-between"><span>Cashier:</span> <span>{{ $recent_sale->user->name }}</span></div>
                        @if($recent_sale->customer)
                            <div class="flex justify-between"><span>Customer:</span> <span>{{ $recent_sale->customer->company_name ?? $recent_sale->customer->contact_person }}</span></div>
                        @endif
                    </div>

                    <table class="w-full text-xs mb-4">
                        <thead class="border-t-2 border-b-2 border-dashed">
                            <tr>
                                <th class="text-left py-1">Item</th>
                                <th class="text-right">Qty</th>
                                <th class="text-right">Price</th>
                                <th class="text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($recent_sale->items as $item)
                                <tr class="border-b border-dashed">
                                    <td class="py-1">{{ $item->product->name }}</td>
                                    <td class="text-right">{{ $item->quantity }}</td>
                                    <td class="text-right">{{ number_format($item->unit_price, 2) }}</td>
                                    <td class="text-right">{{ number_format($item->subtotal, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    <div class="border-t-2 border-dashed pt-2 text-xs">
                        <div class="flex justify-between"><span>Subtotal:</span> <span>KES {{ number_format($recent_sale->total_amount, 2) }}</span></div>
                        <div class="flex justify-between"><span>Discount:</span> <span>KES {{ number_format($recent_sale->discount_amount, 2) }}</span></div>
                        <div class="flex justify-between"><span>Tax (16%):</span> <span>KES {{ number_format($recent_sale->tax_amount, 2) }}</span></div>
                        <div class="flex justify-between font-bold text-base mt-2"><span>TOTAL:</span> <span>KES {{ number_format($recent_sale->payable_amount, 2) }}</span></div>
                        <div class="flex justify-between mt-1"><span>Payment:</span> <span>{{ strtoupper($recent_sale->payment_method) }}</span></div>
                    </div>

                    <div class="text-center mt-4 pt-4 border-t-2 border-dashed text-xs">
                        <p>Thank you for your business!</p>
                        <p class="mt-1">Goods once sold cannot be returned</p>
                    </div>
                </div>

                <div class="flex gap-2 mt-4">
                    <button onclick="printReceipt()" class="flex-1 p-3 bg-green-500 text-white rounded hover:bg-green-600 font-bold">
                        🖨️ Print Receipt
                    </button>
                    <button wire:click="closeReceipt" class="flex-1 p-3 bg-gray-300 text-gray-800 rounded hover:bg-gray-400 font-bold">
                        Close
                    </button>
                </div>
            </div>
        </div>
    @endif

    <!-- Keyboard Shortcuts -->
    <div class="fixed bottom-4 right-4 bg-white dark:bg-gray-800 rounded-lg shadow-lg p-3 text-xs">
        <div class="font-bold mb-2 dark:text-white">Keyboard Shortcuts</div>
        <div class="space-y-1 text-gray-600 dark:text-gray-400">
            <div><kbd class="bg-gray-200 dark:bg-gray-700 px-2 py-1 rounded">F2</kbd> Focus Search</div>
            <div><kbd class="bg-gray-200 dark:bg-gray-700 px-2 py-1 rounded">F3</kbd> Hold Cart</div>
            <div><kbd class="bg-gray-200 dark:bg-gray-700 px-2 py-1 rounded">F4</kbd> Checkout</div>
        </div>
    </div>
</div>

<script>
function printReceipt() {
    const content = document.getElementById('receipt-content').innerHTML;
    const printWindow = window.open('', '', 'width=300,height=600');
    printWindow.document.write('<html><head><title>Receipt</title>');
    printWindow.document.write('<style>body{font-family:monospace;font-size:12px;} table{width:100%;} th,td{padding:2px;}</style>');
    printWindow.document.write('</head><body>');
    printWindow.document.write(content);
    printWindow.document.write('</body></html>');
    printWindow.document.close();
    printWindow.print();
}

// Keyboard shortcuts
document.addEventListener('keydown', function(e) {
    if (e.key === 'F2') {
        e.preventDefault();
        document.querySelector('input[wire\\:model\\.live\\.debounce\\.300ms="search"]')?.focus();
    }
    if (e.key === 'F3') {
        e.preventDefault();
        @this.holdCart();
    }
    if (e.key === 'F4') {
        e.preventDefault();
        @this.checkout();
    }
});
</script>

<style>
[x-cloak] { display: none !important; }
</style>
