<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('subscription_status')->default('active')->after('is_active');
            $table->timestamp('trial_ends_at')->nullable()->after('subscription_status');
            $table->timestamp('current_period_ends_at')->nullable()->after('trial_ends_at');
            $table->timestamp('grace_ends_at')->nullable()->after('current_period_ends_at');
            $table->timestamp('suspended_at')->nullable()->after('grace_ends_at');

            $table->string('billing_provider')->nullable()->after('suspended_at');
            $table->string('billing_provider_customer_id')->nullable()->after('billing_provider');
            $table->string('billing_provider_subscription_id')->nullable()->after('billing_provider_customer_id');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn([
                'subscription_status',
                'trial_ends_at',
                'current_period_ends_at',
                'grace_ends_at',
                'suspended_at',
                'billing_provider',
                'billing_provider_customer_id',
                'billing_provider_subscription_id',
            ]);
        });
    }
};
