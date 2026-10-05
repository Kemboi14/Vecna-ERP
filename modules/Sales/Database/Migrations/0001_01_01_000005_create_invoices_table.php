<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tax invoices. Drafts have no number; the gapless INV number is assigned when issued.
 * Issued invoices are immutable: corrections are made by credit note or void (reversal).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number')->nullable()->unique();             // INV-2026-00001, null while draft
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('quotation_id')->nullable()->constrained('quotations')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete(); // stock issued from
            $table->date('issue_date');
            $table->date('due_date')->nullable();
            $table->string('status')->default('draft');                 // draft, issued, partially_paid, paid, overdue, credited, void
            $table->boolean('prices_include_vat')->default(true);
            $table->decimal('subtotal', 15, 2)->default(0);             // net of VAT, after discounts
            $table->decimal('discount_total', 15, 2)->default(0);
            $table->decimal('vat_total', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);                // gross
            $table->decimal('amount_paid', 15, 2)->default(0);
            $table->decimal('amount_credited', 15, 2)->default(0);
            $table->decimal('balance_due', 15, 2)->default(0);
            $table->decimal('cost_total', 15, 2)->default(0);           // cost of goods sold at issue
            $table->string('customer_name')->nullable();                // snapshot captured at issue
            $table->string('customer_kra_pin', 20)->nullable();
            $table->string('customer_address')->nullable();
            $table->string('customer_email')->nullable();
            $table->string('customer_phone', 30)->nullable();
            $table->string('reference')->nullable();                    // customer LPO / reference
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            // KRA eTIMS (fields only; filled by an eTIMS integration when enabled).
            $table->string('etims_invoice_number')->nullable();
            $table->string('etims_cu_serial')->nullable();
            $table->string('etims_qr_url', 512)->nullable();
            $table->timestamp('etims_signed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'due_date']);
            $table->index(['customer_id', 'issue_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
