<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            // Add approval workflow fields
            $table->enum('approval_status', ['draft', 'pending_approval', 'approved', 'rejected', 'paid'])->default('draft');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users');
            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            
            // Add payment tracking
            $table->date('paid_date')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('payment_reference')->nullable();
            $table->string('bank_account')->nullable();
            
            // Add VAT and tax fields
            $table->decimal('vat_amount', 15, 2)->default(0);
            $table->decimal('vat_rate', 5, 4)->default(0.0000);
            $table->boolean('vat_applicable')->default(false);
            $table->decimal('net_amount', 15, 2); // Amount before VAT
            $table->decimal('gross_amount', 15, 2); // Amount including VAT
            
            // Add receipt attachment
            $table->json('attachments')->nullable(); // Store file paths
            $table->boolean('receipt_verified')->default(false);
            $table->foreignId('receipt_verified_by')->nullable()->constrained('users');
            $table->timestamp('receipt_verified_at')->nullable();
            
            // Add cost center and project tracking
            $table->string('cost_center')->nullable();
            $table->string('project_code')->nullable();
            $table->string('department')->nullable();
            
            // Add supplier/vendor information
            $table->string('supplier_name')->nullable();
            $table->string('supplier_tax_id')->nullable();
            $table->text('supplier_address')->nullable();
            
            // Add indexes
            $table->index(['approval_status', 'approved_at']);
            $table->index(['expense_category_id', 'approval_status']);
            $table->index(['date', 'approval_status']);
            $table->index(['payment_method', 'paid_date']);
            $table->index(['cost_center', 'project_code']);
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropForeign(['approved_by']);
            $table->dropForeign(['rejected_by']);
            $table->dropForeign(['receipt_verified_by']);
            
            $table->dropColumn([
                'approval_status',
                'approved_by',
                'approved_at',
                'rejected_by',
                'rejected_at',
                'rejection_reason',
                'paid_date',
                'payment_method',
                'payment_reference',
                'bank_account',
                'vat_amount',
                'vat_rate',
                'vat_applicable',
                'net_amount',
                'gross_amount',
                'attachments',
                'receipt_verified',
                'receipt_verified_by',
                'receipt_verified_at',
                'cost_center',
                'project_code',
                'department',
                'supplier_name',
                'supplier_tax_id',
                'supplier_address',
            ]);
        });
    }
};
