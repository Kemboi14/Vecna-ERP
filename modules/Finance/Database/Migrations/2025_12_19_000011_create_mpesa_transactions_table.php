<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer M-Pesa payments received on the tenant's paybill / till (C2B confirmations,
 * STK Push results or manual entries). Each is matched to a POS sale or an invoice receipt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mpesa_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('trans_id')->unique();      // M-Pesa receipt code, e.g. SGR7AB12CD
            $table->string('transaction_type')->nullable(); // Pay Bill, Buy Goods, STK
            $table->decimal('amount', 15, 2);
            $table->string('shortcode')->nullable();
            $table->string('bill_ref_number')->nullable(); // account number entered by the customer
            $table->string('msisdn')->nullable();          // may be masked/hashed by Safaricom
            $table->string('payer_name')->nullable();
            $table->timestamp('transaction_time');
            $table->string('source')->default('c2b');      // c2b, stk, manual
            $table->string('status')->default('unmatched'); // unmatched, matched, ignored
            $table->nullableMorphs('matched');            // Sale / CustomerPayment it settles
            $table->timestamp('matched_at')->nullable();
            $table->unsignedBigInteger('matched_by')->nullable();
            $table->text('notes')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->index(['status', 'transaction_time']);
            $table->index('bill_ref_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mpesa_transactions');
    }
};
