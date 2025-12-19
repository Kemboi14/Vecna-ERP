<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('employee_number')->unique();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('middle_name')->nullable();
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->date('date_of_birth');
            $table->enum('gender', ['male', 'female', 'other']);
            $table->string('national_id')->unique();
            $table->string('tax_pin')->nullable()->unique();
            $table->string('nhif_number')->nullable()->unique();
            $table->string('nssf_number')->nullable()->unique();
            $table->date('hire_date');
            $table->date('termination_date')->nullable();
            $table->enum('employment_status', ['active', 'terminated', 'suspended', 'on_leave']);
            $table->enum('employment_type', ['full_time', 'part_time', 'contract', 'intern', 'consultant']);
            $table->decimal('basic_salary', 12, 2);
            $table->decimal('housing_allowance', 12, 2)->default(0);
            $table->decimal('transport_allowance', 12, 2)->default(0);
            $table->decimal('medical_allowance', 12, 2)->default(0);
            $table->decimal('other_allowances', 12, 2)->default(0);
            $table->string('bank_name');
            $table->string('bank_account_number');
            $table->string('bank_branch')->nullable();
            $table->foreignId('department_id')->constrained()->onDelete('restrict');
            $table->foreignId('role_id')->constrained()->onDelete('restrict');
            $table->foreignId('manager_id')->nullable()->constrained('employees')->onDelete('set null');
            $table->text('address');
            $table->string('city');
            $table->string('postal_code')->nullable();
            $table->string('emergency_contact_name');
            $table->string('emergency_contact_phone');
            $table->string('emergency_contact_relationship');
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained()->onDelete('restrict');
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');
            $table->timestamps();
            
            $table->index(['tenant_id', 'employee_number']);
            $table->index(['tenant_id', 'department_id']);
            $table->index(['tenant_id', 'employment_status']);
            $table->index(['tenant_id', 'hire_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
