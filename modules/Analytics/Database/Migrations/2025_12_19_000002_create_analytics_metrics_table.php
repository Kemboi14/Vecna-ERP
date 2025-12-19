<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('analytics_metrics', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('display_name');
            $table->text('description')->nullable();
            $table->string('category'); // financial, sales, inventory, customer, operational
            $table->string('data_type'); // numeric, percentage, currency, count
            $table->string('aggregation'); // sum, avg, count, min, max
            $table->json('calculation_formula')->nullable(); // For complex calculations
            $table->string('frequency'); // real-time, hourly, daily, weekly, monthly
            $table->boolean('is_kpi')->default(false);
            $table->json('target_values')->nullable(); // Target ranges for KPIs
            $table->json('dimensions')->nullable(); // Available dimensions
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            
            $table->index(['category', 'is_active']);
            $table->index(['is_kpi', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_metrics');
    }
};
