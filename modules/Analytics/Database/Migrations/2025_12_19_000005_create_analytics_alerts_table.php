<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('analytics_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('metric_name');
            $table->string('condition'); // greater_than, less_than, equals, percentage_change
            $table->decimal('threshold_value', 15, 2);
            $table->string('comparison_period')->nullable(); // previous_period, same_day_last_week
            $table->json('notification_channels'); // email, sms, webhook, in_app
            $table->json('recipients'); // Alert recipients
            $table->string('severity'); // low, medium, high, critical
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_triggered_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('tenant_id')->nullable()->constrained();
            $table->timestamps();
            
            $table->index(['metric_name', 'is_active']);
            $table->index(['severity', 'is_active']);
            $table->index(['tenant_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_alerts');
    }
};
