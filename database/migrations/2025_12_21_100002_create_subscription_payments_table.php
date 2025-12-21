<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->onDelete('cascade');
            $table->decimal('amount', 10, 2);
            $table->enum('payment_method', ['cash', 'mpesa', 'card', 'bank_transfer']);
            $table->enum('payment_status', ['pending', 'paid', 'failed', 'refunded']);
            $table->string('transaction_reference')->nullable();
            $table->date('payment_date')->nullable();
            $table->date('due_date');
            $table->date('period_start');
            $table->date('period_end');
            $table->enum('subscription_plan', ['bronze', 'silver', 'gold']);
            $table->text('notes')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
            
            $table->index('customer_id');
            $table->index('payment_status');
            $table->index('due_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
    }
};
