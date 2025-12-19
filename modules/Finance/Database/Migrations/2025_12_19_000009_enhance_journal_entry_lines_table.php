<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('journal_entry_lines', function (Blueprint $table) {
            // Add VAT tracking
            $table->decimal('vat_amount', 15, 2)->default(0)->after('amount');
            $table->decimal('vat_rate', 5, 4)->default(0.0000)->after('vat_amount'); // 0.1600 for 16%
            $table->decimal('net_amount', 15, 2)->default(0)->after('vat_rate');
            $table->decimal('gross_amount', 15, 2)->default(0)->after('net_amount');
            
            // Add tax tracking
            $table->enum('tax_type', ['vat', 'withholding_tax', 'excise_duty', 'none'])->default('none')->after('gross_amount');
            $table->string('tax_code')->nullable()->after('tax_type'); // KRA tax codes
            
            // Add matching and reconciliation
            $table->string('reference_document')->nullable()->after('description'); // Invoice number, receipt number
            $table->date('reference_date')->nullable()->after('reference_document');
            $table->boolean('is_reconciled')->default(false)->after('reference_date');
            $table->timestamp('reconciled_at')->nullable()->after('is_reconciled');
            $table->foreignId('reconciled_by')->nullable()->after('reconciled_at')->constrained('users');
            
            // Add cost center tracking
            $table->string('cost_center')->nullable()->after('reconciled_by');
            $table->string('project_code')->nullable()->after('cost_center');
            
            // Add indexes
            $table->index(['journal_entry_id', 'type', 'tax_type']);
            $table->index(['account_id', 'tax_type']);
            $table->index(['is_reconciled', 'reconciled_at']);
            $table->index(['cost_center', 'project_code']);
        });
    }

    public function down(): void
    {
        Schema::table('journal_entry_lines', function (Blueprint $table) {
            $table->dropForeign(['reconciled_by']);
            
            $table->dropColumn([
                'vat_amount',
                'vat_rate',
                'net_amount',
                'gross_amount',
                'tax_type',
                'tax_code',
                'reference_document',
                'reference_date',
                'is_reconciled',
                'reconciled_at',
                'reconciled_by',
                'cost_center',
                'project_code'
            ]);
        });
    }
};
