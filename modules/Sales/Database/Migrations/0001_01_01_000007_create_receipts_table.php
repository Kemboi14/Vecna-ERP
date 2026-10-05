<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer payments. The whole receipt is credited to Accounts Receivable (customer party);
 * any unallocated part is customer credit, applied to invoices later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();                          // RCT-2026-00001
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->date('receipt_date');
            $table->decimal('amount', 15, 2);
            $table->string('method');                                   // cash, mpesa, bank, card, cheque
            $table->string('reference')->nullable();                    // M-Pesa code, cheque no, bank ref
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete(); // money account debited
            $table->decimal('amount_allocated', 15, 2)->default(0);
            $table->decimal('amount_unallocated', 15, 2)->default(0);
            $table->string('status')->default('posted');                // posted, void
            $table->nullableMorphs('source');                           // e.g. mpesa_transaction
            $table->text('notes')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'receipt_date']);
            $table->index(['method', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipts');
    }
};
