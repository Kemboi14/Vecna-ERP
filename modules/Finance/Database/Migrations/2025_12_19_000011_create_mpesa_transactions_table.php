<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mpesa_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->unique(); // M-Pesa transaction ID
            $table->string('originator_conversation_id')->nullable();
            $table->string('conversation_id')->nullable();
            $table->string('third_party_trans_id')->nullable();
            $table->string('transaction_type'); // C2B, B2C, B2B, etc.
            $table->string('phone_number');
            $table->string('full_name')->nullable();
            $table->decimal('amount', 15, 2);
            $table->decimal('transaction_fee', 8, 2)->default(0);
            $table->decimal('net_amount', 15, 2); // Amount after fees
            $table->string('business_shortcode');
            $table->string('account_reference')->nullable(); // Our reference
            $table->string('transaction_reference')->nullable(); // Customer reference
            $table->dateTime('transaction_date');
            $table->enum('status', ['pending', 'completed', 'failed', 'reversed'])->default('pending');
            $table->enum('reconciliation_status', ['unmatched', 'matched', 'partially_matched', 'reconciled'])->default('unmatched');
            
            // Link to our system records
            $table->string('reference_type')->nullable(); // Sale, Expense, etc.
            $table->unsignedBigInteger('reference_id')->nullable();
            
            // Additional metadata
            $table->json('metadata')->nullable(); // Store additional M-Pesa response data
            $table->text('notes')->nullable();
            $table->foreignId('reconciled_by')->nullable()->constrained('users');
            $table->timestamp('reconciled_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index(['transaction_date', 'status']);
            $table->index(['business_shortcode', 'status']);
            $table->index(['reconciliation_status', 'reconciled_at']);
            $table->index(['reference_type', 'reference_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mpesa_transactions');
    }
};
