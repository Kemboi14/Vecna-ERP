<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('sku')->unique();
            $table->string('barcode')->nullable()->unique();
            $table->text('description')->nullable();
            // Deleting a category/unit must never delete products.
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->string('type')->default('stock'); // stock | service
            $table->decimal('cost_price', 15, 4)->default(0);     // Moving average cost (excl. VAT).
            $table->decimal('selling_price', 15, 2)->default(0);  // Price shown to customers.
            $table->string('tax_category')->default('standard'); // standard | zero_rated | exempt
            $table->decimal('reorder_level', 15, 3)->default(0);
            $table->decimal('reorder_quantity', 15, 3)->default(0);
            $table->boolean('is_active')->default(true);
            $table->string('image_path')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
