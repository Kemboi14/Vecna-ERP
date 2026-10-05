<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tenders on a POS sale (split payments). amount = value applied to the sale; for cash,
 * tendered is what the customer handed over (change = tendered - amount).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->string('method'); // cash, mpesa, card, bank
            $table->decimal('amount', 15, 2);
            $table->decimal('tendered', 15, 2)->nullable();
            $table->string('reference')->nullable(); // M-Pesa receipt code, card approval code
            $table->string('phone', 20)->nullable();
            $table->foreignId('account_id')->nullable()->constrained('accounts');
            $table->foreignId('mpesa_transaction_id')->nullable()->constrained('mpesa_transactions');
            $table->foreignId('mpesa_request_id')->nullable()->constrained('pos_mpesa_requests');
            $table->string('status')->default('completed'); // completed, reversed
            $table->timestamps();

            $table->index(['method', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_payments');
    }
};
