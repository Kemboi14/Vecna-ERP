<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->decimal('days_per_year', 6, 2)->default(0);
            $table->string('basis', 20)->default('working'); // working | calendar
            $table->boolean('is_paid')->default(true);
            $table->boolean('accrues_monthly')->default(false);
            $table->decimal('monthly_accrual', 6, 2)->nullable();
            $table->boolean('allow_carry_forward')->default(false);
            $table->string('gender', 10)->nullable(); // restrict to female / male
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_types');
    }
};
