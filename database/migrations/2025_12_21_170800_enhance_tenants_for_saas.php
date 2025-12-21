<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            // Business Information
            if (!Schema::hasColumn('tenants', 'business_name')) {
                $table->string('business_name')->nullable()->after('id');
            }
            if (!Schema::hasColumn('tenants', 'business_type')) {
                $table->enum('business_type', [
                    'supermarket',
                    'pharmacy',
                    'veterinary',
                    'wholesale',
                    'retail_store',
                    'hardware',
                    'electronics',
                    'clothing',
                    'restaurant',
                    'other'
                ])->nullable()->after('business_name');
            }
            if (!Schema::hasColumn('tenants', 'industry')) {
                $table->string('industry')->nullable()->after('business_type');
            }
            
            // Business Owner/Contact
            if (!Schema::hasColumn('tenants', 'owner_name')) {
                $table->string('owner_name')->nullable();
            }
            if (!Schema::hasColumn('tenants', 'owner_email')) {
                $table->string('owner_email')->nullable();
            }
            if (!Schema::hasColumn('tenants', 'owner_phone')) {
                $table->string('owner_phone')->nullable();
            }
            
            // Business Address
            if (!Schema::hasColumn('tenants', 'business_address')) {
                $table->text('business_address')->nullable();
            }
            if (!Schema::hasColumn('tenants', 'business_city')) {
                $table->string('business_city')->nullable();
            }
            if (!Schema::hasColumn('tenants', 'business_county')) {
                $table->string('business_county')->nullable();
            }
            if (!Schema::hasColumn('tenants', 'business_country')) {
                $table->string('business_country')->default('Kenya');
            }
            
            // Business Registration
            if (!Schema::hasColumn('tenants', 'business_registration_number')) {
                $table->string('business_registration_number')->nullable();
            }
            if (!Schema::hasColumn('tenants', 'kra_pin')) {
                $table->string('kra_pin')->nullable()->comment('Kenya Revenue Authority PIN');
            }
            
            // Loyalty Settings (configurable per tenant)
            if (!Schema::hasColumn('tenants', 'loyalty_enabled')) {
                $table->boolean('loyalty_enabled')->default(true)
                    ->comment('Allow this business to use loyalty points for their customers');
            }
            if (!Schema::hasColumn('tenants', 'loyalty_points_per_100_kes')) {
                $table->integer('loyalty_points_per_100_kes')->default(1)
                    ->comment('Points earned per KES 100 spent (default 1)');
            }
            if (!Schema::hasColumn('tenants', 'loyalty_point_value')) {
                $table->decimal('loyalty_point_value', 10, 2)->default(1.00)
                    ->comment('Value of 1 point in KES when redeeming');
            }
            if (!Schema::hasColumn('tenants', 'loyalty_expiry_months')) {
                $table->integer('loyalty_expiry_months')->default(12)
                    ->comment('How many months before points expire');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $columns = [
                'business_name',
                'business_type',
                'industry',
                'owner_name',
                'owner_email',
                'owner_phone',
                'business_address',
                'business_city',
                'business_county',
                'business_country',
                'business_registration_number',
                'kra_pin',
                'loyalty_enabled',
                'loyalty_points_per_100_kes',
                'loyalty_point_value',
                'loyalty_expiry_months',
            ];
            
            foreach ($columns as $column) {
                if (Schema::hasColumn('tenants', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
