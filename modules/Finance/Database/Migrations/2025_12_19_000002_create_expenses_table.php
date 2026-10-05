<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expenses (petty cash and direct spends). Workflow: draft -> submitted -> approved -> paid,
 * or rejected / void. Approval books the cost; payment books the cash movement.
 * Ledger links are added in 2025_12_19_000017 once journal tables exist.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->date('expense_date');
            $table->foreignId('expense_category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->unsignedBigInteger('account_id')->nullable();   // expense account override
            $table->unsignedBigInteger('supplier_id')->nullable()->index();
            $table->string('payee_name')->nullable();
            $table->string('payee_kra_pin', 20)->nullable();
            $table->string('reference')->nullable(); // supplier receipt / invoice number (needed to claim input VAT)
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->string('description');
            $table->string('tax_category')->default('exempt'); // standard / zero_rated / exempt
            $table->boolean('amounts_include_vat')->default(true);
            $table->decimal('net_amount', 15, 2);
            $table->decimal('vat_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2);
            $table->string('status')->default('draft'); // draft, submitted, approved, rejected, paid, void
            $table->string('payment_method')->nullable();
            $table->unsignedBigInteger('paid_from_account_id')->nullable();
            $table->string('payment_reference')->nullable();
            $table->date('paid_date')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->json('attachments')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'expense_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
