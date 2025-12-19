<div class="pos-container p-4 dark:bg-gray-900 min-h-screen">
    <div class="grid grid-cols-12 gap-4">
        <!-- Products Section -->
        <div class="col-span-12 lg:col-span-8 bg-white dark:bg-gray-800 rounded-xl shadow-sm p-4">
            <div class="mb-4 flex gap-4">
                <input type="text" wire:model.live="search" placeholder="Search products by name or SKU..."
                    class="w-full p-3 rounded-lg border dark:border-gray-700 dark:bg-gray-700 dark:text-white focus:ring-2 focus:ring-amber-500 outline-none">

                <select wire:model.live="location_id"
                    class="p-3 rounded-lg border dark:border-gray-700 dark:bg-gray-700 dark:text-white focus:ring-2 focus:ring-amber-500 outline-none">
                    @foreach($locations as $loc)
                        <option value="{{ $loc->id }}">{{ $loc->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-4 overflow-y-auto" style="max-height: 70vh;">
                @forelse($products as $product)
                    <div wire:click="addToCart({{ $product->id }})"
                        class="product-card cursor-pointer border dark:border-gray-700 rounded-xl p-3 hover:shadow-md transition-all active:scale-95 bg-gray-50 dark:bg-gray-700">
                        <div class="text-sm font-semibold text-gray-800 dark:text-gray-100 truncate">{{ $product->name }}
                        </div>
                        <div class="text-xs text-gray-500 dark:text-gray-400 mb-2">SKU: {{ $product->sku }}</div>
                        <div class="flex justify-between items-center">
                            <span class="text-amber-600 font-bold">KES
                                {{ number_format($product->selling_price, 2) }}</span>
                            <span
                                class="text-xs bg-gray-200 dark:bg-gray-600 px-2 py-1 rounded text-gray-700 dark:text-gray-300">
                                Stock: {{ $product->total_stock }}
                            </span>
                        </div>
                    </div>
                @empty
                    <div class="col-span-full text-center py-10 text-gray-500">
                        Search for products to start...
                    </div>
                @endforelse
            </div>
        </div>

        <!-- Cart Section -->
        <div class="col-span-12 lg:col-span-4 flex flex-col gap-4">
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-4 flex-grow">
                <h3 class="text-lg font-bold mb-4 flex items-center gap-2 dark:text-white">
                    Cart Items
                </h3>

                <div class="cart-items overflow-y-auto" style="max-height: 50vh;">
                    @forelse($cart as $id => $item)
                        <div class="flex items-center justify-between mb-3 pb-3 border-b dark:border-gray-700">
                            <div class="flex-grow">
                                <div class="text-sm font-medium dark:text-gray-200">{{ $item['name'] }}</div>
                                <div class="text-xs text-gray-500">@ KES {{ number_format($item['price'], 2) }}</div>
                            </div>
                            <div class="flex items-center gap-2">
                                <input type="number" value="{{ $item['quantity'] }}"
                                    wire:change="updateQuantity({{ $id }}, $event.target.value)"
                                    class="w-16 p-1 text-center rounded border dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                                <button wire:click="removeFromCart({{ $id }})"
                                    class="text-red-500 hover:bg-red-50 p-1 rounded">
                                    Remove
                                </button>
                            </div>
                        </div>
                    @empty
                        <div class="text-center py-12 text-gray-400">
                            Cart is empty
                        </div>
                    @endforelse
                </div>
            </div>

            <!-- Summary Section -->
            <div class="bg-amber-50 dark:bg-gray-800 border-2 border-amber-500 rounded-xl p-4 shadow-lg">
                <div class="flex justify-between mb-2 dark:text-gray-200">
                    <span>Subtotal</span>
                    <span>KES {{ number_format(collect($cart)->sum(fn($i) => $i['price'] * $i['quantity']), 2) }}</span>
                </div>
                <div class="flex justify-between mb-2 dark:text-gray-200">
                    <span>Discount</span>
                    <input type="number" wire:model.live="discount"
                        class="w-24 text-right p-1 rounded border dark:bg-gray-700">
                </div>
                <hr class="my-2 dark:border-gray-700">
                <div class="flex justify-between text-xl font-bold dark:text-white">
                    <span>Total</span>
                    <span>KES {{ number_format($this->total, 2) }}</span>
                </div>

                <div class="mt-4 grid grid-cols-2 gap-2">
                    <select wire:model="payment_method" class="p-2 rounded border dark:bg-gray-700 dark:text-white">
                        <option value="cash">Cash</option>
                        <option value="mpesa">M-Pesa</option>
                        <option value="card">Card</option>
                    </select>
                    <button wire:click="checkout"
                        class="bg-amber-600 hover:bg-amber-700 text-white font-bold py-2 rounded-lg transition-colors shadow-md active:scale-95">
                        Complete Sale
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>