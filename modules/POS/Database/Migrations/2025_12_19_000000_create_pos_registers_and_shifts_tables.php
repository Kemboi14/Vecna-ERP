<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * POS tills (registers) per location and cashier shifts on them.
 *
 * A shift is the unit of cash accountability: opening float + cash sales - cash refunds
 * = expected cash; the counted cash at close gives the variance, which is posted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_registers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->foreignId('location_id')->constrained('locations');
            $table->foreignId('branch_id')->nullable()->constrained('locations');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('pos_shifts', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('register_id')->constrained('pos_registers');
            $table->foreignId('user_id')->constrained('users'); // cashier
            $table->foreignId('location_id')->constrained('locations');
            $table->foreignId('branch_id')->nullable()->constrained('locations');
            $table->string('status')->default('open'); // open, closed
            $table->timestamp('opened_at');
            $table->decimal('opening_float', 15, 2)->default(0);
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->decimal('cash_sales', 15, 2)->nullable();
            $table->decimal('cash_refunds', 15, 2)->nullable();
            $table->decimal('expected_cash', 15, 2)->nullable();
            $table->decimal('counted_cash', 15, 2)->nullable();
            $table->decimal('variance', 15, 2)->nullable(); // counted - expected (+ over, - short)
            $table->foreignId('variance_journal_entry_id')->nullable()->constrained('journal_entries');
            $table->text('opening_notes')->nullable();
            $table->text('closing_notes')->nullable();
            $table->json('z_report')->nullable(); // snapshot taken at close
            $table->timestamps();

            $table->index(['register_id', 'status']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_shifts');
        Schema::dropIfExists('pos_registers');
    }
};
