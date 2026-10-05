<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central: Vecna subscription plans.
 * features = {"modules": ["inventory", "pos", ...], "limits": {"max_users": 5, ...}}
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2)->default(0);
            $table->decimal('yearly_price', 12, 2)->nullable();
            $table->string('currency', 3)->default('KES');
            $table->string('billing_period')->default('monthly'); // monthly, yearly
            $table->json('features')->nullable();
            $table->json('highlights')->nullable(); // Marketing bullet points for the pricing page.
            $table->string('stripe_price_id')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_plans');
    }
};
