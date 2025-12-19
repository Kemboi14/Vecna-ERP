<?php

namespace Modules\POS\Http\Livewire;

use Livewire\Component;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Stock;
use Modules\POS\Models\Sale;
use Modules\POS\Models\SaleItem;
use Illuminate\Support\Facades\DB;

class PosTerminal extends Component
{
    public $search = '';
    public $cart = [];
    public $location_id;
    public $payment_method = 'cash';
    public $discount = 0;

    public function mount()
    {
        // Default to first shop location
        $this->location_id = Location::where('type', 'shop')->first()?->id;
    }

    public function addToCart($productId)
    {
        $product = Product::find($productId);

        if (!$product)
            return;

        $stock = Stock::where('product_id', $productId)
            ->where('location_id', $this->location_id)
            ->first();

        if (!$stock || $stock->quantity <= 0) {
            $this->dispatch('notify', ['type' => 'error', 'message' => "Out of stock at this location!"]);
            return;
        }

        if (isset($this->cart[$productId])) {
            if ($this->cart[$productId]['quantity'] + 1 > $stock->quantity) {
                $this->dispatch('notify', ['type' => 'error', 'message' => "Insufficient stock!"]);
                return;
            }
            $this->cart[$productId]['quantity']++;
        } else {
            $this->cart[$productId] = [
                'id' => $product->id,
                'name' => $product->name,
                'price' => $product->selling_price,
                'quantity' => 1,
            ];
        }
    }

    public function removeFromCart($productId)
    {
        unset($this->cart[$productId]);
    }

    public function updateQuantity($productId, $quantity)
    {
        if ($quantity <= 0) {
            $this->removeFromCart($productId);
            return;
        }

        $stock = Stock::where('product_id', $productId)
            ->where('location_id', $this->location_id)
            ->first();

        if ($stock && $quantity > $stock->quantity) {
            $this->dispatch('notify', ['type' => 'error', 'message' => "Insufficient stock!"]);
            $this->cart[$productId]['quantity'] = $stock->quantity;
            return;
        }

        $this->cart[$productId]['quantity'] = $quantity;
    }

    public function getTotalProperty()
    {
        $subtotal = collect($this->cart)->sum(fn($item) => $item['price'] * $item['quantity']);
        return $subtotal - $this->discount;
    }

    public function checkout()
    {
        if (empty($this->cart))
            return;

        DB::transaction(function () {
            $total = $this->total;

            $sale = Sale::create([
                'invoice_no' => 'INV-' . time(),
                'location_id' => $this->location_id,
                'total_amount' => collect($this->cart)->sum(fn($item) => $item['price'] * $item['quantity']),
                'discount_amount' => $this->discount,
                'payable_amount' => $total,
                'payment_method' => $this->payment_method,
                'user_id' => auth()->id(),
            ]);

            foreach ($this->cart as $item) {
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $item['id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['price'],
                    'subtotal' => $item['price'] * $item['quantity'],
                ]);

                // Deduct stock
                $stock = Stock::where('product_id', $item['id'])
                    ->where('location_id', $this->location_id)
                    ->first();

                if ($stock) {
                    $stock->decrement('quantity', $item['quantity']);
                }
            }
        });

        $this->cart = [];
        $this->discount = 0;
        $this->dispatch('notify', ['type' => 'success', 'message' => "Sale completed successfully!"]);
    }

    public function render()
    {
        $products = [];
        if (strlen($this->search) >= 2) {
            $products = Product::where('name', 'like', '%' . $this->search . '%')
                ->orWhere('sku', 'like', '%' . $this->search . '%')
                ->active()
                ->get();
        }

        $locations = Location::active()->get();

        return view('pos::livewire.pos-terminal', [
            'products' => $products,
            'locations' => $locations,
        ]);
    }
}
