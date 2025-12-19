<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            // Add hierarchy support
            $table->foreignId('parent_id')->nullable()->after('id')->constrained('accounts');
            
            // Add VAT support
            $table->boolean('vat_applicable')->default(false)->after('current_balance');
            $table->decimal('vat_rate', 5, 4)->default(0.0000)->after('vat_applicable'); // 0.1600 for 16%
            
            // Add account control fields
            $table->boolean('is_contra')->default(false)->after('vat_rate');
            $table->boolean('is_cash_account')->default(false)->after('is_contra');
            $table->boolean('is_system_account')->default(false)->after('is_cash_account');
            
            // Add enhanced balance tracking
            $table->decimal('opening_balance_fy', 15, 2)->default(0)->after('opening_balance');
            $table->date('fy_start_date')->nullable()->after('opening_balance_fy');
            $table->date('fy_end_date')->nullable()->after('fy_start_date');
            
            // Add audit fields
            $table->foreignId('created_by')->nullable()->after('description')->constrained('users');
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users');
            
            // Add indexes
            $table->index(['parent_id', 'is_active']);
            $table->index(['type', 'subtype', 'is_active']);
            $table->index('vat_applicable');
            $table->index('is_system_account');
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropForeign(['parent_id']);
            $table->dropForeign(['created_by']);
            $table->dropForeign(['updated_by']);
            
            $table->dropColumn([
                'parent_id',
                'vat_applicable',
                'vat_rate',
                'is_contra',
                'is_cash_account',
                'is_system_account',
                'opening_balance_fy',
                'fy_start_date',
                'fy_end_date',
                'created_by',
                'updated_by'
            ]);
        });
    }
};
