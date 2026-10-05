<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Subscription lifecycle columns on tenants plus the plan foreign key.
 * Runs after subscription_plans (modules/Core, 2025_12_19_000001) has been created.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('subscription_status')->default('trialing')->index();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_ends_at')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('billing_provider')->nullable();
            $table->string('billing_provider_customer_id')->nullable()->index();
            $table->string('billing_provider_subscription_id')->nullable();
        });

        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            Schema::table('tenants', function (Blueprint $table) {
                $table->foreign('plan_id')->references('id')->on('subscription_plans')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            Schema::table('tenants', fn (Blueprint $table) => $table->dropForeign(['plan_id']));
        }

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn([
                'subscription_status', 'trial_ends_at', 'current_period_ends_at', 'grace_ends_at',
                'suspended_at', 'billing_provider', 'billing_provider_customer_id', 'billing_provider_subscription_id',
            ]);
        });
    }
};
