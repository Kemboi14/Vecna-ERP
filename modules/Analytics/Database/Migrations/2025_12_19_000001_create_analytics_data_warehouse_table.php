<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('analytics_data_warehouse', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type'); // sales, inventory, financial, customer
            $table->unsignedBigInteger('entity_id');
            $table->string('metric_name');
            $table->decimal('metric_value', 15, 2);
            $table->json('dimensions')->nullable(); // Additional dimensions for analysis
            $table->string('period_type'); // daily, weekly, monthly, quarterly, yearly
            $table->date('period_date');
            $table->json('raw_data')->nullable(); // Original data for audit
            $table->timestamp('calculated_at');
            $table->foreignId('tenant_id')->nullable()->constrained();
            
            $table->index(['entity_type', 'entity_id']);
            $table->index(['metric_name', 'period_date']);
            $table->index(['period_type', 'period_date']);
            $table->index(['tenant_id', 'period_date']);
            $table->index(['calculated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_data_warehouse');
    }
};
