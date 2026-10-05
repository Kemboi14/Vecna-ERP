<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->string('description');
            $table->string('product_type')->default('stock'); // stock, service (revenue account)
            $table->decimal('quantity', 15, 3);
            $table->decimal('unit_price', 15, 2);     // as charged; incl. VAT when sale.prices_include_vat
            $table->decimal('list_price', 15, 2)->nullable(); // product selling price at the time
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->string('tax_category')->default('standard');
            $table->decimal('vat_rate', 6, 4)->default(0);
            $table->decimal('net', 15, 2)->default(0);
            $table->decimal('vat', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('unit_cost', 15, 4)->default(0);
            $table->decimal('cost_total', 15, 2)->default(0);
            $table->decimal('qty_refunded', 15, 3)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_items');
    }
};
