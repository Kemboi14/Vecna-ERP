<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('analytics_dashboards', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('category'); // executive, sales, financial, inventory, customer
            $table->json('layout'); // Dashboard layout configuration
            $table->json('widgets'); // Widget configurations
            $table->json('filters')->nullable(); // Available filters
            $table->string('refresh_interval')->default('5m'); // Auto-refresh interval
            $table->boolean('is_public')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('tenant_id')->nullable()->constrained();
            $table->timestamps();
            
            $table->index(['category', 'is_active']);
            $table->index(['is_public', 'is_active']);
            $table->index(['tenant_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_dashboards');
    }
};
