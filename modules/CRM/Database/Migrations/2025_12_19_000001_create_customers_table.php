<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('customer_code')->unique();
            $table->string('company_name');
            $table->string('contact_person');
            $table->string('email');
            $table->string('phone');
            $table->string('mobile')->nullable();
            $table->text('address');
            $table->string('city');
            $table->string('postal_code')->nullable();
            $table->string('country')->default('Kenya');
            $table->string('industry')->nullable();
            $table->enum('customer_type', ['individual', 'business', 'government', 'ngo']);
            $table->enum('status', ['lead', 'prospect', 'active', 'inactive', 'suspended']);
            $table->decimal('credit_limit', 12, 2)->nullable();
            $table->date('last_contact_date')->nullable();
            $table->text('notes')->nullable();
            $table->json('social_media')->nullable();
            $table->json('custom_fields')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('created_by')->constrained('users')->onDelete('restrict');
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');
            $table->timestamps();
            $table->softDeletes();
            
            $table->index(['tenant_id', 'customer_code']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'customer_type']);
            $table->index(['customer_code', 'company_name', 'contact_person', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
