<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number')->unique();
            $table->string('receipt_type'); // 'sale', 'payment', 'refund'
            
            // Customer details
            $table->string('customer_name')->nullable();
            $table->string('customer_phone')->nullable();
            $table->string('customer_email')->nullable();
            
            // Transaction details
            $table->date('receipt_date');
            $table->decimal('total_amount', 15, 2);
            $table->decimal('vat_amount', 15, 2)->default(0);
            $table->decimal('net_amount', 15, 2);
            $table->string('payment_method');
            $table->string('payment_reference')->nullable();
            
            // VAT details
            $table->boolean('vat_applicable')->default(false);
            $table->decimal('vat_rate', 5, 4)->default(0.0000);
            
            // References
            $table->foreignId('invoice_id')->nullable()->constrained();
            $table->foreignId('sale_id')->nullable()->constrained();
            $table->foreignId('location_id')->constrained();
            $table->foreignId('created_by')->constrained('users');
            
            // Additional details
            $table->text('notes')->nullable();
            $table->json('payment_details')->nullable(); // Store payment method specific details
            
            $table->timestamps();
            
            $table->index(['receipt_date', 'receipt_type']);
            $table->index(['receipt_number']);
            $table->index(['invoice_id']);
            $table->index(['sale_id']);
            $table->index(['payment_method']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipts');
    }
};
