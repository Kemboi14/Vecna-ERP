<?php

namespace Modules\POS\Services;

use Modules\POS\Models\Sale;
use Modules\POS\Models\SaleItem;
use Modules\POS\Models\SalePayment;
use Modules\POS\Models\PosShift;
use Modules\Inventory\Models\Stock;
use Modules\CRM\Services\LoyaltyPointsService;
use Modules\CRM\Models\Customer;
use Illuminate\Support\Facades\DB;

class SalesService
{
    protected $loyaltyService;

    public function __construct(LoyaltyPointsService $loyaltyService)
    {
        $this->loyaltyService = $loyaltyService;
    }

    /**
     * Create a new sale with support for split payments
     */
    public function createSale(array $data): Sale
    {
        return DB::transaction(function () use ($data) {
            // Generate invoice number
            $invoiceNo = $this->generateInvoiceNumber();

            // Create sale
            $sale = Sale::create([
                'invoice_no' => $invoiceNo,
                'location_id' => $data['location_id'],
                'customer_id' => $data['customer_id'] ?? null,
                'total_amount' => $data['total_amount'],
                'discount_amount' => $data['discount_amount'] ?? 0,
                'tax_amount' => $data['tax_amount'] ?? 0,
                'payable_amount' => $data['payable_amount'],
                'payment_status' => 'paid',
                'payment_method' => $data['payment_method'] ?? 'cash',
                'sale_type' => 'sale',
                'shift_id' => $data['shift_id'] ?? $this->getCurrentShift($data['location_id'])?->id,
                'user_id' => auth()->id(),
                'notes' => $data['notes'] ?? null,
            ]);

            // Add sale items
            foreach ($data['items'] as $item) {
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'subtotal' => $item['quantity'] * $item['unit_price'],
                ]);

                // Deduct stock
                $this->deductStock($item['product_id'], $data['location_id'], $item['quantity']);
            }

            // Record payment(s)
            if (isset($data['payments']) && is_array($data['payments'])) {
                // Split payment
                foreach ($data['payments'] as $payment) {
                    SalePayment::create([
                        'sale_id' => $sale->id,
                        'payment_method' => $payment['method'],
                        'amount' => $payment['amount'],
                        'reference' => $payment['reference'] ?? null,
                        'phone_number' => $payment['phone_number'] ?? null,
                    ]);
                }
            } else {
                // Single payment
                SalePayment::create([
                    'sale_id' => $sale->id,
                    'payment_method' => $data['payment_method'] ?? 'cash',
                    'amount' => $data['payable_amount'],
                    'reference' => $data['payment_reference'] ?? null,
                    'phone_number' => $data['phone_number'] ?? null,
                ]);
            }

            // Process loyalty points
            if ($data['customer_id']) {
                $customer = Customer::find($data['customer_id']);
                
                // Redeem points if used
                if (isset($data['loyalty_points_redeemed']) && $data['loyalty_points_redeemed'] > 0) {
                    $this->loyaltyService->redeemPoints($customer, $data['loyalty_points_redeemed']);
                }
                
                // Award points for purchase
                if ($customer->isLoyaltyEligible()) {
                    $this->loyaltyService->awardPoints($customer, $data['payable_amount'], $sale->id);
                }
            }

            return $sale->load(['items.product', 'payments', 'customer']);
        });
    }

    /**
     * Process a refund
     */
    public function processRefund(Sale $originalSale, array $items, string $reason): Sale
    {
        return DB::transaction(function () use ($originalSale, $items, $reason) {
            $refundAmount = collect($items)->sum(function ($item) {
                return $item['quantity'] * $item['unit_price'];
            });

            // Create refund sale
            $refund = Sale::create([
                'invoice_no' => $this->generateInvoiceNumber('REF'),
                'location_id' => $originalSale->location_id,
                'customer_id' => $originalSale->customer_id,
                'total_amount' => -$refundAmount,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'payable_amount' => -$refundAmount,
                'payment_status' => 'refunded',
                'payment_method' => $originalSale->payment_method,
                'sale_type' => 'refund',
                'refund_for_sale_id' => $originalSale->id,
                'refund_reason' => $reason,
                'user_id' => auth()->id(),
            ]);

            // Add refunded items and restore stock
            foreach ($items as $item) {
                SaleItem::create([
                    'sale_id' => $refund->id,
                    'product_id' => $item['product_id'],
                    'quantity' => -$item['quantity'], // Negative quantity
                    'unit_price' => $item['unit_price'],
                    'subtotal' => -($item['quantity'] * $item['unit_price']),
                ]);

                // Restore stock
                $this->restoreStock($item['product_id'], $originalSale->location_id, $item['quantity']);
            }

            // Reverse loyalty points if applicable
            if ($originalSale->customer_id) {
                $customer = Customer::find($originalSale->customer_id);
                $pointsToDeduct = $this->loyaltyService->calculatePointsEarned($refundAmount);
                
                if ($pointsToDeduct > 0) {
                    $customer->decrement('loyalty_points', $pointsToDeduct);
                }
            }

            return $refund->load(['items.product']);
        });
    }

    /**
     * Get current open shift for location
     */
    protected function getCurrentShift(int $locationId): ?PosShift
    {
        return PosShift::where('location_id', $locationId)
            ->where('status', 'open')
            ->where('user_id', auth()->id())
            ->first();
    }

    /**
     * Deduct stock from inventory
     */
    protected function deductStock(int $productId, int $locationId, int $quantity): void
    {
        $stock = Stock::where('product_id', $productId)
            ->where('location_id', $locationId)
            ->first();

        if ($stock) {
            $stock->decrement('quantity', $quantity);
        }
    }

    /**
     * Restore stock to inventory
     */
    protected function restoreStock(int $productId, int $locationId, int $quantity): void
    {
        $stock = Stock::where('product_id', $productId)
            ->where('location_id', $locationId)
            ->first();

        if ($stock) {
            $stock->increment('quantity', $quantity);
        }
    }

    /**
     * Generate invoice number
     */
    protected function generateInvoiceNumber(string $prefix = 'POS'): string
    {
        $date = now()->format('Ymd');
        $count = Sale::whereDate('created_at', today())->count() + 1;
        
        return $prefix . '-' . $date . '-' . str_pad($count, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Get sales report
     */
    public function getSalesReport(array $filters = []): array
    {
        $query = Sale::with(['items.product', 'customer', 'user', 'location'])
            ->where('sale_type', 'sale');

        if (isset($filters['start_date'])) {
            $query->whereDate('created_at', '>=', $filters['start_date']);
        }

        if (isset($filters['end_date'])) {
            $query->whereDate('created_at', '<=', $filters['end_date']);
        }

        if (isset($filters['location_id'])) {
            $query->where('location_id', $filters['location_id']);
        }

        if (isset($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        $sales = $query->get();

        return [
            'total_sales' => $sales->sum('payable_amount'),
            'total_transactions' => $sales->count(),
            'total_tax' => $sales->sum('tax_amount'),
            'total_discount' => $sales->sum('discount_amount'),
            'average_transaction' => $sales->avg('payable_amount'),
            'payment_methods' => $sales->groupBy('payment_method')->map(function ($group) {
                return [
                    'count' => $group->count(),
                    'total' => $group->sum('payable_amount'),
                ];
            }),
            'sales' => $sales,
        ];
    }
}
