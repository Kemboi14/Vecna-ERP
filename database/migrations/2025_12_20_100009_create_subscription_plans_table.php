<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Duplicate subscription_plans table migration, already exists. No action needed.
    }
    public function down(): void
    {
        Schema::dropIfExists('subscription_plans');
    }
};
