<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_catalogs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->onDelete('cascade');
            $table->string('product_code');
            $table->string('product_name');
            $table->text('description')->nullable();
            $table->string('category')->nullable();
            $table->string('unit_of_measure');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('minimum_order_quantity', 10, 2)->default(1);
            $table->integer('lead_time_days')->default(7);
            $table->boolean('is_available')->default(true);
            $table->text('specifications')->nullable();
            $table->json('images')->nullable();
            $table->foreignId('created_by')->constrained('users')->onDelete('restrict');
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');
            $table->timestamps();
            
            $table->index(['tenant_id', 'supplier_id']);
            $table->index(['tenant_id', 'product_code']);
            $table->index(['tenant_id', 'category']);
            $table->index(['product_code', 'product_name', 'description']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_catalogs');
    }
};
