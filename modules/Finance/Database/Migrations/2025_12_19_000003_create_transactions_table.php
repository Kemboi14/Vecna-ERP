<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('type'); // credit (income), debit (expense)
            $table->decimal('amount', 15, 2);
            $table->foreignId('branch_id')->nullable()->constrained('locations');
            $table->foreignId('location_id')->nullable()->constrained('locations');
            $table->string('reference_type')->nullable(); // Sale, Expense, etc.
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('description')->nullable();
            $table->foreignId('user_id')->constrained('users');
            $table->date('transaction_date');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
