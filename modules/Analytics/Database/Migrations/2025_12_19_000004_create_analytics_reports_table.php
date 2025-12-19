<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('analytics_reports', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('category'); // financial, sales, inventory, customer, custom
            $table->json('report_config'); // Report configuration
            $table->json('data_sources'); // Data source definitions
            $table->json('filters')->nullable(); // Available filters
            $table->json('export_options'); // Export format options
            $table->string('schedule_type')->nullable(); // daily, weekly, monthly
            $table->json('schedule_config')->nullable(); // Schedule details
            $table->json('recipients')->nullable(); // Email recipients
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
        Schema::dropIfExists('analytics_reports');
    }
};
