<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            // Add enhanced tracking fields
            $table->string('reference_number')->unique()->after('id'); // Auto-generated unique reference
            $table->enum('approval_status', ['draft', 'pending_approval', 'approved', 'posted', 'void'])->default('draft')->after('status');
            $table->foreignId('approved_by')->nullable()->after('user_id')->constrained('users');
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            
            // Add financial period tracking
            $table->date('period_start_date')->after('transaction_date');
            $table->date('period_end_date')->after('period_start_date');
            $table->string('fiscal_year')->after('period_end_date'); // e.g., "2025"
            
            // Add VAT tracking
            $table->decimal('total_vat_amount', 15, 2)->default(0)->after('total_credit');
            $table->decimal('total_net_amount', 15, 2)->default(0)->after('total_vat_amount');
            $table->decimal('total_gross_amount', 15, 2)->default(0)->after('total_net_amount');
            
            // Add attachment support
            $table->json('attachments')->nullable()->after('description'); // Store file paths
            
            // Add audit fields
            $table->text('void_reason')->nullable()->after('attachments');
            $table->foreignId('voided_by')->nullable()->after('void_reason')->constrained('users');
            $table->timestamp('voided_at')->nullable()->after('voided_by');
            
            // Add indexes
            $table->index(['reference_number', 'approval_status']);
            $table->index(['fiscal_year', 'approval_status']);
            $table->index(['transaction_date', 'approval_status']);
            $table->index(['approved_by', 'approved_at']);
        });
    }

    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropForeign(['approved_by']);
            $table->dropForeign(['voided_by']);
            
            $table->dropColumn([
                'reference_number',
                'approval_status',
                'approved_by',
                'approved_at',
                'period_start_date',
                'period_end_date',
                'fiscal_year',
                'total_vat_amount',
                'total_net_amount',
                'total_gross_amount',
                'attachments',
                'void_reason',
                'voided_by',
                'voided_at'
            ]);
        });
    }
};
