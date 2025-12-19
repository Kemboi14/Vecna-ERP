<?php

namespace Modules\Sales\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Sales\Models\Quotation;
use Modules\Sales\Models\QuotationItem;
use Modules\Sales\Models\Order;
use Modules\Sales\Models\OrderItem;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\InvoiceItem;
use Modules\Sales\Models\Receipt;
use Modules\Inventory\Models\Product;

class SalesSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedQuotations();
        $this->seedOrders();
        $this->seedInvoices();
        $this->seedReceipts();
    }

    protected function seedQuotations(): void
    {
        $soda = Product::where('sku', 'SKU001')->first();
        $milk = Product::where('sku', 'SKU002')->first();

        $q = Quotation::create([
            'number' => 'Q-2025-0001',
            'customer_name' => 'John Doe',
            'customer_email' => 'john@example.com',
            'customer_phone' => '+254712345678',
            'billing_address' => '123 Main St, Nairobi',
            'shipping_address' => '123 Main St, Nairobi',
            'status' => 'sent',
            'issued_at' => now()->subDays(5),
            'valid_until' => now()->addDays(25),
            'notes' => 'Sample quotation for testing.',
        ]);

        QuotationItem::create([
            'quotation_id' => $q->id,
            'product_id' => $soda->id,
            'description' => 'Soda 500ml',
            'quantity' => 24,
            'unit_price' => $soda->selling_price,
            'discount' => 5,
            'tax_rate' => 16,
        ]);

        QuotationItem::create([
            'quotation_id' => $q->id,
            'product_id' => $milk->id,
            'description' => 'Fresh Milk 1L',
            'quantity' => 12,
            'unit_price' => $milk->selling_price,
            'discount' => 0,
            'tax_rate' => 16,
        ]);
    }

    protected function seedOrders(): void
    {
        $soda = Product::where('sku', 'SKU001')->first();

        $order = Order::create([
            'number' => 'ORD-2025-0001',
            'customer_name' => 'Jane Smith',
            'customer_email' => 'jane@example.com',
            'customer_phone' => '+254798765432',
            'billing_address' => '456 Oak Ave, Kisumu',
            'shipping_address' => '456 Oak Ave, Kisumu',
            'status' => 'confirmed',
            'order_date' => now()->subDays(2),
            'delivery_date' => now()->addDays(3),
            'notes' => 'Urgent delivery.',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $soda->id,
            'description' => 'Soda 500ml',
            'quantity' => 48,
            'unit_price' => $soda->selling_price,
            'discount' => 10,
            'tax_rate' => 16,
        ]);
    }

    protected function seedInvoices(): void
    {
        $order = Order::first();
        $milk = Product::where('sku', 'SKU002')->first();

        $inv = Invoice::create([
            'number' => 'INV-2025-0001',
            'order_id' => $order->id,
            'customer_name' => 'Jane Smith',
            'customer_email' => 'jane@example.com',
            'customer_phone' => '+254798765432',
            'billing_address' => '456 Oak Ave, Kisumu',
            'status' => 'sent',
            'issued_at' => now()->subDay(),
            'due_at' => now()->addDays(29),
            'notes' => 'Payment due within 30 days.',
        ]);

        InvoiceItem::create([
            'invoice_id' => $inv->id,
            'product_id' => $milk->id,
            'description' => 'Fresh Milk 1L',
            'quantity' => 30,
            'unit_price' => $milk->selling_price,
            'discount' => 0,
            'tax_rate' => 16,
        ]);
    }

    protected function seedReceipts(): void
    {
        $invoice = Invoice::first();

        Receipt::create([
            'number' => 'R-2025-0001',
            'invoice_id' => $invoice->id,
            'customer_name' => 'Jane Smith',
            'customer_email' => 'jane@example.com',
            'customer_phone' => '+254798765432',
            'payment_method' => 'mpesa',
            'amount' => 5000.00,
            'received_at' => now(),
            'notes' => 'Partial payment via M-Pesa.',
        ]);
    }
}
