<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gap-free, concurrency-safe document numbering (INV-2026-00001, PO-..., GRN-...).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('type');          // INV, QUO, SO, RCT, PO, GRN, BILL, PAY, EXP, JE, POS, PR
            $table->string('period', 10);    // e.g. "2026" (yearly reset)
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['type', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
    }
};
