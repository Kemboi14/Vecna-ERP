<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('alert_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('alert_id');
            $table->timestamp('triggered_at');
            $table->json('evaluation_data')->nullable();
            $table->boolean('notification_sent')->default(false);
            $table->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('alert_logs');
    }
};
