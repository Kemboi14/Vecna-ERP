<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Filed monthly VAT returns (KRA VAT3). A snapshot of the figures declared on iTax, so the
 * credit carried forward into the next period is exactly what was filed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vat_returns', function (Blueprint $table) {
            $table->id();
            $table->string('period', 7)->unique(); // YYYY-MM
            $table->decimal('output_vat', 15, 2)->default(0);
            $table->decimal('input_vat', 15, 2)->default(0);
            $table->decimal('credit_brought_forward', 15, 2)->default(0);
            $table->decimal('net_payable', 15, 2)->default(0);
            $table->decimal('credit_carried_forward', 15, 2)->default(0);
            $table->json('figures')->nullable(); // full summary as filed
            $table->string('status')->default('filed');
            $table->string('filed_reference');   // iTax acknowledgement number
            $table->date('filed_on');
            $table->foreignId('filed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vat_returns');
    }
};
