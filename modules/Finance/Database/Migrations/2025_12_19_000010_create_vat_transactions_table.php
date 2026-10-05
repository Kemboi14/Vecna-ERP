<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * VAT register: one row per taxable document line group (sale, invoice, bill, expense, credit note).
 * Feeds the monthly KRA VAT3 return (sales and purchases schedules).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vat_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('direction', 6); // output (sales) | input (purchases)
            $table->string('period', 7);    // YYYY-MM — VAT returns are monthly
            $table->date('document_date');
            $table->string('document_number');
            $table->nullableMorphs('source');
            $table->string('counterparty_name')->nullable();
            $table->string('counterparty_pin', 20)->nullable();
            $table->string('tax_category');         // standard, zero_rated, exempt
            $table->decimal('rate', 6, 4)->default(0);
            $table->decimal('taxable_amount', 15, 2); // net (negative for credit notes / reversals)
            $table->decimal('vat_amount', 15, 2);
            $table->unsignedBigInteger('journal_entry_id')->nullable()->index();
            $table->string('status')->default('open'); // open, filed
            $table->string('filed_reference')->nullable();
            $table->timestamp('filed_at')->nullable();
            $table->timestamps();

            $table->index(['period', 'direction']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vat_transactions');
    }
};
