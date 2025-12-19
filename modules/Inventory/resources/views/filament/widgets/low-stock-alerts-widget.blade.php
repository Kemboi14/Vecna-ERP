<x-filament-widgets::widget>
    <div class="space-y-4">
        <div class="text-lg font-semibold">Low Stock Alerts</div>
        @if($lowStock->isEmpty())
            <div class="text-sm text-gray-500">No products are below alert quantity.</div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b">
                            <th class="text-left p-2">Product</th>
                            <th class="text-left p-2">Category</th>
                            <th class="text-left p-2">Unit</th>
                            <th class="text-right p-2">Current Stock</th>
                            <th class="text-right p-2">Alert At</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($lowStock as $product)
                            <tr class="border-b">
                                <td class="p-2">{{ $product->name }}</td>
                                <td class="p-2">{{ $product->category->name }}</td>
                                <td class="p-2">{{ $product->unit->name }}</td>
                                <td class="text-right p-2 font-medium text-red-600">
                                    {{ number_format($product->total_stock, 2) }}
                                </td>
                                <td class="text-right p-2">{{ $product->alert_quantity }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-filament-widgets::widget>
