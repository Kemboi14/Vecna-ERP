<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Credit notes against issued invoices (returns, price corrections). Issued on creation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();                          // CN-2026-00001
            $table->foreignId('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('restock_location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->date('credit_date');
            $table->string('status')->default('issued');                // issued, void
            $table->string('reason');
            $table->boolean('prices_include_vat')->default(true);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('vat_total', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('amount_applied', 15, 2)->default(0);       // part that reduced the invoice balance
            $table->decimal('cost_total', 15, 2)->default(0);           // value of goods restocked
            $table->string('customer_name')->nullable();
            $table->string('customer_kra_pin', 20)->nullable();
            $table->string('customer_address')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->string('etims_invoice_number')->nullable();
            $table->string('etims_cu_serial')->nullable();
            $table->string('etims_qr_url', 512)->nullable();
            $table->timestamp('etims_signed_at')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'credit_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_notes');
    }
};
