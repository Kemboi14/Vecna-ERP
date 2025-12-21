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
        Schema::table('tenants', function (Blueprint $table) {
            // Check if columns exist before adding
            if (!Schema::hasColumn('tenants', 'subscription_plan')) {
                $table->enum('subscription_plan', ['bronze', 'silver', 'gold', 'trial'])
                    ->default('trial')
                    ->after('id')
                    ->comment('Determines which features tenant can access');
            }
            
            // subscription_status already exists from previous migration, update it
            // We'll modify it via raw SQL instead
            
            if (!Schema::hasColumn('tenants', 'subscription_amount')) {
                $table->decimal('subscription_amount', 10, 2)->nullable();
            }
            
            if (!Schema::hasColumn('tenants', 'subscription_frequency')) {
                $table->enum('subscription_frequency', ['monthly', 'quarterly', 'annually'])
                    ->default('monthly');
            }
            
            if (!Schema::hasColumn('tenants', 'subscription_start_date')) {
                $table->date('subscription_start_date')->nullable();
            }
            
            if (!Schema::hasColumn('tenants', 'subscription_end_date')) {
                $table->date('subscription_end_date')->nullable();
            }
            
            if (!Schema::hasColumn('tenants', 'next_payment_due')) {
                $table->date('next_payment_due')->nullable();
            }
            
            if (!Schema::hasColumn('tenants', 'payment_grace_days')) {
                $table->integer('payment_grace_days')->default(7)
                    ->comment('Days after due date before suspension');
            }
            
            if (!Schema::hasColumn('tenants', 'suspended_at')) {
                $table->timestamp('suspended_at')->nullable();
            }
            
            if (!Schema::hasColumn('tenants', 'suspension_reason')) {
                $table->text('suspension_reason')->nullable();
            }
            
            if (!Schema::hasColumn('tenants', 'max_users')) {
                $table->integer('max_users')->default(1)
                    ->comment('Max users allowed based on plan');
            }
            
            if (!Schema::hasColumn('tenants', 'max_locations')) {
                $table->integer('max_locations')->default(1);
            }
            
            if (!Schema::hasColumn('tenants', 'access_to_analytics')) {
                $table->boolean('access_to_analytics')->default(false);
            }
            
            if (!Schema::hasColumn('tenants', 'access_to_api')) {
                $table->boolean('access_to_api')->default(false);
            }
            
            if (!Schema::hasColumn('tenants', 'access_to_mobile_app')) {
                $table->boolean('access_to_mobile_app')->default(false);
            }
        });
        
        // Add indexes
        try {
            Schema::table('tenants', function (Blueprint $table) {
                if (!Schema::hasColumn('tenants', 'subscription_plan')) {
                    $table->index('subscription_plan');
                }
                if (!Schema::hasColumn('tenants', 'next_payment_due')) {
                    $table->index('next_payment_due');
                }
            });
        } catch (\Exception $e) {
            // Indexes may already exist
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropIndex(['subscription_plan']);
            $table->dropIndex(['subscription_status']);
            $table->dropIndex(['next_payment_due']);
            
            $table->dropColumn([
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
                'max_users',
                'max_locations',
                'access_to_analytics',
                'access_to_api',
                'access_to_mobile_app',
            ]);
        });
    }
};
