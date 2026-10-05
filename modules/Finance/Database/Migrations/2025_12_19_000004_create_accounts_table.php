<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chart of accounts. Balances are always derived from journal_entry_lines; there is no
 * stored running balance that could drift out of sync.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('type');    // asset, liability, equity, revenue, expense
            $table->string('subtype'); // current_asset, cash, fixed_asset, current_liability, ..., cost_of_sales, operating_expense
            $table->string('normal_balance', 6); // debit | credit
            $table->foreignId('parent_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('system_key')->nullable()->unique(); // e.g. "cash_on_hand", "vat_output" — used by automatic postings
            $table->boolean('is_postable')->default(true);      // false for header (grouping) accounts
            $table->boolean('is_cash_account')->default(false); // selectable as a payment/receipt account
            $table->boolean('is_system')->default(false);       // protected from deletion
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['type', 'is_active']);
        });

        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            Schema::table('expense_categories', function (Blueprint $table) {
                $table->foreign('account_id')->references('id')->on('accounts')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            Schema::table('expense_categories', fn (Blueprint $table) => $table->dropForeign(['account_id']));
        }

        Schema::dropIfExists('accounts');
    }
};
