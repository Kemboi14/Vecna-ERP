<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lipa na M-Pesa (STK Push) requests started from the POS terminal and their callback results.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_mpesa_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_id')->nullable()->constrained('pos_shifts');
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->uuid('client_uuid')->nullable()->index(); // cart the request was made for
            $table->string('checkout_request_id')->nullable()->unique();
            $table->string('merchant_request_id')->nullable();
            $table->string('phone', 20);
            $table->decimal('amount', 15, 2);
            $table->string('account_reference')->nullable();
            $table->string('status')->default('pending'); // pending, success, failed, cancelled
            $table->string('result_code')->nullable();
            $table->string('result_desc')->nullable();
            $table->string('mpesa_receipt')->nullable()->index();
            $table->timestamp('transaction_date')->nullable();
            $table->foreignId('mpesa_transaction_id')->nullable()->constrained('mpesa_transactions');
            $table->foreignId('sale_id')->nullable()->constrained('sales');
            $table->json('raw_callback')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_mpesa_requests');
    }
};
