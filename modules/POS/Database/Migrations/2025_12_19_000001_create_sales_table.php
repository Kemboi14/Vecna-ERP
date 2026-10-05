<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * POS sales (cash sales / tax receipts). Immutable once completed: corrections are
 * voids (same shift) or refunds.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();             // POS-2026-00001
            $table->uuid('client_uuid')->nullable()->unique(); // idempotency key from the terminal
            $table->foreignId('shift_id')->constrained('pos_shifts');
            $table->foreignId('register_id')->constrained('pos_registers');
            $table->foreignId('location_id')->constrained('locations');
            $table->foreignId('branch_id')->nullable()->constrained('locations');
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users'); // cashier
            $table->timestamp('sold_at');
            $table->string('status')->default('completed'); // completed, voided, partially_refunded, refunded
            $table->boolean('prices_include_vat')->default(true);

            $table->decimal('subtotal', 15, 2)->default(0);       // net of VAT, after discounts
            $table->decimal('discount_total', 15, 2)->default(0); // discounts given (as priced)
            $table->decimal('vat_total', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);          // amount payable
            $table->decimal('cost_total', 15, 2)->default(0);
            $table->decimal('amount_tendered', 15, 2)->default(0);
            $table->decimal('change_due', 15, 2)->default(0);
            $table->decimal('refunded_total', 15, 2)->default(0);

            // Snapshot for the tax receipt.
            $table->string('customer_name')->nullable();
            $table->string('customer_kra_pin', 20)->nullable();
            $table->string('customer_phone', 30)->nullable();

            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries');

            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->string('void_reason')->nullable();
            $table->timestamp('last_refunded_at')->nullable();

            // KRA eTIMS (filled by the eTIMS integration when enabled).
            $table->string('etims_status')->nullable();
            $table->string('etims_invoice_number')->nullable();
            $table->string('etims_receipt_signature')->nullable();
            $table->string('etims_qr_url')->nullable();
            $table->timestamp('etims_submitted_at')->nullable();

            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'sold_at']);
            $table->index('sold_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
