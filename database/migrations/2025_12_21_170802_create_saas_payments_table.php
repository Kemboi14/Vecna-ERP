<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saas_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('saas_invoice_id')->constrained()->onDelete('cascade');
            $table->string('tenant_id');
            $table->decimal('amount', 10, 2);
            $table->enum('payment_method', ['mpesa', 'card', 'bank_transfer', 'cash', 'cheque']);
            $table->string('transaction_reference')->nullable();
            $table->string('mpesa_receipt_number')->nullable();
            $table->string('phone_number')->nullable()->comment('M-Pesa phone number');
            $table->enum('status', ['pending', 'completed', 'failed', 'refunded'])->default('pending');
            $table->timestamp('payment_date')->nullable();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable()->comment('Additional payment data');
            $table->timestamps();
            
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            $table->index(['tenant_id', 'status']);
            $table->index('transaction_reference');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saas_payments');
    }
};
