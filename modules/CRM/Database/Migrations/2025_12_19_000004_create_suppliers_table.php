<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('supplier_code')->unique();
            $table->string('company_name');
            $table->string('contact_person');
            $table->string('email');
            $table->string('phone');
            $table->string('mobile')->nullable();
            $table->text('address');
            $table->string('city');
            $table->string('postal_code')->nullable();
            $table->string('country')->default('Kenya');
            $table->enum('supplier_type', ['goods', 'services', 'raw_materials', 'equipment']);
            $table->enum('status', ['active', 'inactive', 'suspended', 'blacklisted']);
            $table->string('tax_pin')->nullable();
            $table->string('payment_terms')->nullable();
            $table->decimal('credit_limit', 12, 2)->nullable();
            $table->integer('delivery_lead_time_days')->default(7);
            $table->decimal('rating', 3, 1)->nullable();
            $table->text('notes')->nullable();
            $table->json('certifications')->nullable();
            $table->foreignId('created_by')->constrained('users')->onDelete('restrict');
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');
            $table->timestamps();
            
            $table->index(['tenant_id', 'supplier_code']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'supplier_type']);
            $table->index(['supplier_code', 'company_name', 'contact_person', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
