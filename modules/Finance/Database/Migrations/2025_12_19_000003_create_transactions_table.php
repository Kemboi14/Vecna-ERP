<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bank / cash statement lines used for reconciliation. Each line from the bank
 * statement is matched to the ledger line that recorded the same money movement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('account_id')->index(); // the bank / M-Pesa ledger account
            $table->date('transaction_date');
            $table->string('description');
            $table->string('reference')->nullable();
            $table->decimal('money_in', 15, 2)->default(0);
            $table->decimal('money_out', 15, 2)->default(0);
            $table->decimal('running_balance', 15, 2)->nullable();
            $table->unsignedBigInteger('journal_entry_line_id')->nullable()->index();
            $table->string('status')->default('unreconciled'); // unreconciled, reconciled, ignored
            $table->timestamp('reconciled_at')->nullable();
            $table->unsignedBigInteger('reconciled_by')->nullable();
            $table->string('source')->default('manual'); // manual, import
            $table->timestamps();

            $table->index(['account_id', 'transaction_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
