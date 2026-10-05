<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Returns against POS sales (partial or full), with the goods restocked and money paid back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_refunds', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique(); // PRF-2026-00001
            $table->foreignId('sale_id')->constrained('sales');
            $table->foreignId('shift_id')->nullable()->constrained('pos_shifts');
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->timestamp('refunded_at');
            $table->string('method'); // cash, mpesa, card, bank
            $table->string('reference')->nullable();
            $table->decimal('subtotal', 15, 2)->default(0); // net
            $table->decimal('vat_total', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('cost_total', 15, 2)->default(0);
            $table->string('reason');
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries');
            $table->timestamps();
        });

        Schema::create('pos_refund_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('refund_id')->constrained('pos_refunds')->cascadeOnDelete();
            $table->foreignId('sale_item_id')->constrained('sale_items');
            $table->foreignId('product_id')->constrained('products');
            $table->decimal('quantity', 15, 3);
            $table->string('tax_category')->default('standard');
            $table->decimal('net', 15, 2)->default(0);
            $table->decimal('vat', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('unit_cost', 15, 4)->default(0);
            $table->decimal('cost_total', 15, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_refund_items');
        Schema::dropIfExists('pos_refunds');
    }
};
