<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('vat_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_line_id')->constrained()->onDelete('cascade');
            $table->enum('vat_type', ['input', 'output']); // Input VAT from purchases, Output VAT from sales
            $table->decimal('vat_amount', 15, 2);
            $table->decimal('vat_rate', 5, 4); // 0.1600 for 16%
            $table->decimal('net_amount', 15, 2); // Amount before VAT
            $table->decimal('gross_amount', 15, 2); // Amount including VAT
            $table->string('tax_period'); // e.g., "2025-Q1", "2025-01"
            $table->date('tax_date');
            $table->string('reference_document')->nullable(); // Invoice number, receipt number
            $table->enum('status', ['pending', 'claimed', 'reversed'])->default('pending');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index(['vat_type', 'tax_period']);
            $table->index(['tax_date', 'status']);
            $table->index(['journal_entry_line_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vat_transactions');
    }
};
