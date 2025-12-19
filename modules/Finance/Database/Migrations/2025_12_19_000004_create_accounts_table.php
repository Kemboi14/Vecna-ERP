<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique(); // Chart of accounts code
            $table->string('name');
            $table->enum('type', ['asset', 'liability', 'equity', 'revenue', 'expense']);
            $table->enum('subtype', [
                // Asset subtypes
                'current_asset', 'fixed_asset', 'inventory', 'accounts_receivable', 'cash',
                // Liability subtypes  
                'current_liability', 'long_term_liability', 'accounts_payable',
                // Equity subtypes
                'share_capital', 'retained_earnings',
                // Revenue subtypes
                'sales_revenue', 'service_revenue', 'other_revenue',
                // Expense subtypes
                'cost_of_goods_sold', 'operating_expense', 'other_expense'
            ]);
            $table->decimal('opening_balance', 15, 2)->default(0);
            $table->decimal('current_balance', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['type', 'subtype']);
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
