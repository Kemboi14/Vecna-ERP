<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->onDelete('cascade');
            $table->foreignId('product_id')->nullable()->constrained();
            $table->string('description');
            $table->text('notes')->nullable();
            
            // Quantities and pricing
            $table->decimal('quantity', 10, 2);
            $table->string('unit');
            $table->decimal('unit_price', 15, 2);
            $table->decimal('discount_percentage', 5, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('net_amount', 15, 2);
            
            // VAT details
            $table->boolean('vat_applicable')->default(true);
            $table->decimal('vat_rate', 5, 4)->default(0.1600);
            $table->decimal('vat_amount', 15, 2)->default(0);
            $table->decimal('gross_amount', 15, 2);
            
            // Account mapping
            $table->foreignId('revenue_account_id')->constrained('accounts');
            $table->foreignId('vat_account_id')->nullable()->constrained('accounts');
            
            $table->timestamps();
            
            $table->index(['invoice_id', 'product_id']);
            $table->index(['revenue_account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
    }
};
