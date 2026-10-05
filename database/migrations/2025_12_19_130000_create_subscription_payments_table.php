<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central: every subscription charge attempt (M-Pesa STK push, Stripe invoice, manual).
 * Webhooks are matched to tenants through this table, never through client-supplied ids.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->index();
            $table->unsignedBigInteger('plan_id')->nullable();
            $table->string('provider'); // mpesa, stripe, manual
            $table->string('reference')->nullable()->unique(); // CheckoutRequestID / Stripe invoice id
            $table->string('merchant_request_id')->nullable();
            $table->string('receipt_number')->nullable(); // M-Pesa receipt, e.g. QGR7XXXXXX
            $table->string('phone_number')->nullable();
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3)->default('KES');
            $table->string('status')->default('pending'); // pending, succeeded, failed, cancelled
            $table->string('failure_reason')->nullable();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnUpdate()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
    }
};
