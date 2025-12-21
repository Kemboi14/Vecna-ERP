<?php

namespace Modules\POS\Http\Livewire;

use Livewire\Component;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Stock;
use Modules\POS\Models\Sale;
use Modules\POS\Models\SaleItem;
use Modules\CRM\Models\Customer;
use Modules\CRM\Services\LoyaltyPointsService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;

class PosTerminal extends Component
{
    public $search = '';
    public $cart = [];
    public $location_id;
    public $payment_method = 'cash';
    public $discount = 0;
    public $discount_type = 'fixed'; // fixed or percentage
    public $tax_rate = 16; // 16% VAT
    public $customer_id = null;
    public $customer_paid = 0;
    public $notes = '';
    
    // Loyalty points
    public $use_loyalty_points = false;
    public $loyalty_points_to_redeem = 0;
    
    // Hold cart feature
    public $held_carts = [];
    public $current_cart_name = '';
    
    // Recent sale for receipt
    public $recent_sale_id = null;
    public $show_receipt = false;

    protected $listeners = ['printReceipt' => 'printLastReceipt'];

    public function mount()
    {
        // Default to first shop location
        $this->location_id = Location::where('type', 'shop')->first()?->id ?? Location::first()?->id;
    }


    public function addToCart($productId)
    {
        $product = Product::find($productId);

        if (!$product) {
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Product not found!']);
            return;
        }

        $stock = Stock::where('product_id', $productId)
            ->where('location_id', $this->location_id)
            ->first();

        if (!$stock || $stock->quantity <= 0) {
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Out of stock at this location!']);
            return;
        }

        if (isset($this->cart[$productId])) {
            if ($this->cart[$productId]['quantity'] + 1 > $stock->quantity) {
                $this->dispatch('notify', ['type' => 'error', 'message' => 'Insufficient stock!']);
                return;
            }
            $this->cart[$productId]['quantity']++;
        } else {
            $this->cart[$productId] = [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'price' => $product->selling_price,
                'quantity' => 1,
                'stock_available' => $stock->quantity,
            ];
        }
        
        $this->search = ''; // Clear search after adding
        $this->dispatch('notify', ['type' => 'success', 'message' => $product->name . ' added to cart']);
    }

    public function addByBarcode($barcode)
    {
        $product = Product::where('barcode', $barcode)
            ->orWhere('sku', $barcode)
            ->first();

        if ($product) {
            $this->addToCart($product->id);
        } else {
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Product not found with barcode: ' . $barcode]);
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
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Insufficient stock! Available: ' . $stock->quantity]);
            $this->cart[$productId]['quantity'] = $stock->quantity;
            return;
        }

        $this->cart[$productId]['quantity'] = $quantity;
    }

    public function incrementQuantity($productId)
    {
        if (isset($this->cart[$productId])) {
            $this->updateQuantity($productId, $this->cart[$productId]['quantity'] + 1);
        }
    }

    public function decrementQuantity($productId)
    {
        if (isset($this->cart[$productId])) {
            $this->updateQuantity($productId, $this->cart[$productId]['quantity'] - 1);
        }
    }

    public function getSubtotalProperty()
    {
        return collect($this->cart)->sum(fn($item) => $item['price'] * $item['quantity']);
    }

    public function getDiscountAmountProperty()
    {
        $regularDiscount = 0;
        
        if ($this->discount_type === 'percentage') {
            $regularDiscount = ($this->subtotal * $this->discount) / 100;
        } else {
            $regularDiscount = $this->discount;
        }
        
        // Add tier discount if customer is selected
        $tierDiscount = 0;
        if ($this->customer_id) {
            $customer = Customer::find($this->customer_id);
            if ($customer && $customer->tier_discount_percentage > 0) {
                $tierDiscount = ($this->subtotal * $customer->tier_discount_percentage) / 100;
            }
        }
        
        // Add loyalty points redemption as discount (1 point = KES 1 discount value)
        // Note: Points are earned at KES 100 = 1 point, but redeemed at 1 point = KES 1
        $loyaltyDiscount = 0;
        if ($this->use_loyalty_points && $this->loyalty_points_to_redeem > 0) {
            $loyaltyDiscount = $this->loyalty_points_to_redeem;
        }
        
        return $regularDiscount + $tierDiscount + $loyaltyDiscount;
    }

    public function getTaxAmountProperty()
    {
        return (($this->subtotal - $this->discount_amount) * $this->tax_rate) / 100;
    }

    public function getTotalProperty()
    {
        return max(0, $this->subtotal - $this->discount_amount + $this->tax_amount);
    }

    public function getChangeProperty()
    {
        return max(0, $this->customer_paid - $this->total);
    }

    public function getCustomerLoyaltyInfoProperty()
    {
        if (!$this->customer_id) {
            return null;
        }
        
        $customer = Customer::find($this->customer_id);
        if (!$customer || !$customer->isLoyaltyEligible()) {
            return null;
        }
        
        $loyaltyService = app(LoyaltyPointsService::class);
        $summary = $loyaltyService->getLoyaltySummary($customer);
        // KES 100 = 1 point (Kenyan standard)
        $summary['points_to_earn'] = $loyaltyService->calculatePointsEarned($this->total);
        
        return $summary;
    }

    public function updatedCustomerId($value)
    {
        // Reset loyalty when customer changes
        $this->use_loyalty_points = false;
        $this->loyalty_points_to_redeem = 0;
    }

    public function redeemLoyaltyPoints()
    {
        if (!$this->customer_id) {
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Please select a customer first']);
            return;
        }
        
        $customer = Customer::find($this->customer_id);
        if (!$customer || !$customer->isLoyaltyEligible()) {
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Customer is not eligible for loyalty points']);
            return;
        }
        
        if ($this->loyalty_points_to_redeem > $customer->loyalty_points) {
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Insufficient loyalty points. Available: ' . $customer->loyalty_points]);
            $this->loyalty_points_to_redeem = 0;
            return;
        }
        
        if ($this->loyalty_points_to_redeem > $this->subtotal) {
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Points exceed cart total']);
            $this->loyalty_points_to_redeem = $this->subtotal;
            return;
        }
        
        $this->use_loyalty_points = true;
    }

    public function checkout()
    {
        if (empty($this->cart)) {
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Cart is empty!']);
            return;
        }

        if ($this->customer_paid < $this->total) {
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Insufficient payment! Required: KES ' . number_format($this->total, 2)]);
            return;
        }

        try {
            DB::transaction(function () {
                $invoiceNo = 'POS-' . now()->format('Ymd') . '-' . str_pad(Sale::whereDate('created_at', today())->count() + 1, 4, '0', STR_PAD_LEFT);

                $sale = Sale::create([
                    'invoice_no' => $invoiceNo,
                    'location_id' => $this->location_id,
                    'customer_id' => $this->customer_id,
                    'total_amount' => $this->subtotal,
                    'discount_amount' => $this->discount_amount,
                    'tax_amount' => $this->tax_amount,
                    'payable_amount' => $this->total,
                    'payment_status' => 'paid',
                    'payment_method' => $this->payment_method,
                    'user_id' => auth()->id(),
                    'notes' => $this->notes,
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

                // Process loyalty points
                $loyaltyService = app(LoyaltyPointsService::class);
                
                // Redeem points if customer used them
                if ($this->use_loyalty_points && $this->loyalty_points_to_redeem > 0 && $this->customer_id) {
                    try {
                        $customer = Customer::find($this->customer_id);
                        $loyaltyService->redeemPoints($customer, $this->loyalty_points_to_redeem);
                    } catch (\Exception $e) {
                        // Log error but don't fail transaction
                        logger()->error('Loyalty redemption failed: ' . $e->getMessage());
                    }
                }
                
                // Award points for this purchase (if customer is eligible)
                if ($this->customer_id) {
                    try {
                        $customer = Customer::find($this->customer_id);
                        if ($customer && $customer->isLoyaltyEligible()) {
                            $pointsAwarded = $loyaltyService->awardPoints($customer, $this->total, $sale->id);
                            if ($pointsAwarded) {
                                $this->notes .= " | Loyalty points earned: " . number_format($pointsAwarded->points, 0);
                            }
                        }
                    } catch (\Exception $e) {
                        // Log error but don't fail transaction
                        logger()->error('Loyalty award failed: ' . $e->getMessage());
                    }
                }

                $this->recent_sale_id = $sale->id;
            });

            $this->dispatch('notify', ['type' => 'success', 'message' => 'Sale completed successfully! Change: KES ' . number_format($this->change, 2)]);
            $this->show_receipt = true;
            $this->resetCart();
            
        } catch (\Exception $e) {
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Transaction failed: ' . $e->getMessage()]);
        }
    }

    public function holdCart()
    {
        if (empty($this->cart)) {
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Cart is empty!']);
            return;
        }

        $name = $this->current_cart_name ?: 'Cart ' . (count($this->held_carts) + 1);
        $this->held_carts[$name] = [
            'cart' => $this->cart,
            'discount' => $this->discount,
            'discount_type' => $this->discount_type,
            'customer_id' => $this->customer_id,
            'notes' => $this->notes,
            'timestamp' => now()->format('H:i'),
        ];

        $this->resetCart();
        $this->current_cart_name = '';
        $this->dispatch('notify', ['type' => 'success', 'message' => 'Cart held as: ' . $name]);
    }

    public function retrieveCart($name)
    {
        if (isset($this->held_carts[$name])) {
            $held = $this->held_carts[$name];
            $this->cart = $held['cart'];
            $this->discount = $held['discount'];
            $this->discount_type = $held['discount_type'];
            $this->customer_id = $held['customer_id'];
            $this->notes = $held['notes'];
            
            unset($this->held_carts[$name]);
            $this->dispatch('notify', ['type' => 'success', 'message' => 'Cart retrieved: ' . $name]);
        }
    }

    public function deleteHeldCart($name)
    {
        unset($this->held_carts[$name]);
        $this->dispatch('notify', ['type' => 'success', 'message' => 'Held cart deleted']);
    }

    public function resetCart()
    {
        $this->cart = [];
        $this->discount = 0;
        $this->discount_type = 'fixed';
        $this->customer_id = null;
        $this->customer_paid = 0;
        $this->notes = '';
        $this->search = '';
        $this->use_loyalty_points = false;
        $this->loyalty_points_to_redeem = 0;
    }

    public function clearCart()
    {
        $this->resetCart();
        $this->dispatch('notify', ['type' => 'success', 'message' => 'Cart cleared']);
    }

    public function printLastReceipt()
    {
        if ($this->recent_sale_id) {
            $this->show_receipt = true;
            $this->dispatch('print-receipt');
        }
    }

    public function closeReceipt()
    {
        $this->show_receipt = false;
    }

    public function render()
    {
        $products = [];
        if (strlen($this->search) >= 2) {
            $products = Product::where('name', 'like', '%' . $this->search . '%')
                ->orWhere('sku', 'like', '%' . $this->search . '%')
                ->orWhere('barcode', 'like', '%' . $this->search . '%')
                ->where('is_active', true)
                ->with('stocks')
                ->limit(20)
                ->get();
        }

        $locations = Location::where('is_active', true)->get();
        $customers = Customer::where('status', 'active')->orderBy('company_name')->get();
        
        $recent_sale = $this->recent_sale_id ? Sale::with(['items.product', 'customer', 'user', 'location'])->find($this->recent_sale_id) : null;

        return view('pos::livewire.pos-terminal', [
            'products' => $products,
            'locations' => $locations,
            'customers' => $customers,
            'recent_sale' => $recent_sale,
        ]);
    }
}
