<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->onDelete('cascade');
            $table->enum('payment_method', ['cash', 'card', 'mpesa', 'bank_transfer', 'cheque']);
            $table->decimal('amount', 15, 2);
            $table->string('reference')->nullable(); // M-Pesa code, card transaction ref, etc
            $table->string('phone_number')->nullable(); // For M-Pesa
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Add refund support to sales
        Schema::table('sales', function (Blueprint $table) {
            $table->enum('sale_type', ['sale', 'refund'])->default('sale')->after('payment_method');
            $table->foreignId('refund_for_sale_id')->nullable()->after('sale_type')->constrained('sales')->onDelete('set null');
            $table->text('refund_reason')->nullable()->after('refund_for_sale_id');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropForeign(['refund_for_sale_id']);
            $table->dropColumn(['sale_type', 'refund_for_sale_id', 'refund_reason']);
        });
        
        Schema::dropIfExists('sale_payments');
    }
};
