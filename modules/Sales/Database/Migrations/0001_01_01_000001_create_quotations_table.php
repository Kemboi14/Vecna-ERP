<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales quotations (proforma offers). Not fiscal documents: numbered on creation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();                          // QUO-2026-00001
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->date('issue_date');
            $table->date('valid_until')->nullable();
            $table->string('status')->default('draft');                 // draft, sent, accepted, declined, expired, converted
            $table->boolean('prices_include_vat')->default(true);
            $table->decimal('subtotal', 15, 2)->default(0);             // net of VAT, after discounts
            $table->decimal('discount_total', 15, 2)->default(0);
            $table->decimal('vat_total', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->string('customer_name')->nullable();                // snapshot captured when sent
            $table->string('customer_kra_pin', 20)->nullable();
            $table->string('customer_address')->nullable();
            $table->string('reference')->nullable();                    // customer's enquiry / RFQ reference
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            // Orders / invoices are created later in this module, so these are plain indexed ids.
            $table->unsignedBigInteger('converted_order_id')->nullable()->index();
            $table->unsignedBigInteger('converted_invoice_id')->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->string('decline_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'issue_date']);
            $table->index(['customer_id', 'issue_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotations');
    }
};
