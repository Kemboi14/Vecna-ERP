<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            // Customer categorization for loyalty eligibility
            $table->enum('customer_category', ['retail', 'wholesale', 'b2b'])
                ->default('retail')
                ->after('customer_type')
                ->comment('Retail customers earn loyalty points, wholesale/b2b do not');
            
            // Loyalty points system
            $table->decimal('loyalty_points', 10, 2)->default(0)->after('customer_category');
            $table->decimal('lifetime_points', 10, 2)->default(0)->after('loyalty_points')
                ->comment('Total points earned ever (for tier calculation)');
            $table->enum('loyalty_tier', ['bronze', 'silver', 'gold', 'platinum'])
                ->nullable()
                ->after('lifetime_points')
                ->comment('Tier based on lifetime spending/points');
            
            // Tier benefits tracking
            $table->decimal('tier_discount_percentage', 5, 2)->default(0)->after('loyalty_tier')
                ->comment('Automatic discount based on tier');
            $table->timestamp('tier_achieved_at')->nullable()->after('tier_discount_percentage');
            $table->timestamp('last_points_earned_at')->nullable()->after('tier_achieved_at');
            
            // Subscription management (for B2B/wholesale customers)
            $table->enum('subscription_plan', ['bronze', 'silver', 'gold'])->nullable()->after('last_points_earned_at');
            $table->enum('subscription_status', ['active', 'suspended', 'cancelled', 'trial'])
                ->default('active')
                ->after('subscription_plan');
            $table->decimal('subscription_amount', 10, 2)->nullable()->after('subscription_status');
            $table->enum('subscription_frequency', ['monthly', 'quarterly', 'annually'])->nullable()->after('subscription_amount');
            $table->date('subscription_start_date')->nullable()->after('subscription_frequency');
            $table->date('subscription_end_date')->nullable()->after('subscription_start_date');
            $table->date('next_payment_due')->nullable()->after('subscription_end_date');
            $table->integer('payment_grace_days')->default(7)->after('next_payment_due');
            $table->timestamp('suspended_at')->nullable()->after('payment_grace_days');
            $table->text('suspension_reason')->nullable()->after('suspended_at');
            
            // Indexes for performance
            $table->index('customer_category');
            $table->index('loyalty_tier');
            $table->index('subscription_status');
            $table->index('next_payment_due');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['customer_category']);
            $table->dropIndex(['loyalty_tier']);
            $table->dropIndex(['subscription_status']);
            $table->dropIndex(['next_payment_due']);
            
            $table->dropColumn([
                'customer_category',
                'loyalty_points',
                'lifetime_points',
                'loyalty_tier',
                'tier_discount_percentage',
                'tier_achieved_at',
                'last_points_earned_at',
                'subscription_plan',
                'subscription_status',
                'subscription_amount',
                'subscription_frequency',
                'subscription_start_date',
                'subscription_end_date',
                'next_payment_due',
                'payment_grace_days',
                'suspended_at',
                'suspension_reason',
            ]);
        });
    }
};
