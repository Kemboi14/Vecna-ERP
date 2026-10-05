<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GRN lines. quantity_billed / value_billed track how much of the receipt has been matched to bills.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_received_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_received_id')->constrained('goods_received')->cascadeOnDelete();
            $table->unsignedInteger('line_no')->default(1);
            $table->foreignId('purchase_order_item_id')->nullable()->constrained('purchase_order_items')->nullOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('description')->nullable();
            $table->decimal('quantity', 15, 3);
            $table->decimal('quantity_billed', 15, 3)->default(0);
            $table->decimal('unit_cost', 15, 4);
            $table->decimal('line_total', 15, 2)->default(0);
            $table->decimal('value_billed', 15, 2)->default(0);
            $table->string('tax_category', 20)->default('standard');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_received_items');
    }
};
