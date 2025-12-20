<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('analytics_data_warehouse', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type');
            $table->unsignedBigInteger('entity_id');
            $table->string('metric_name');
            $table->float('metric_value');
            $table->json('dimensions')->nullable();
            $table->string('period_type')->default('daily');
            $table->date('period_date');
            $table->timestamp('calculated_at')->nullable();
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_data_warehouse');
    }
};
