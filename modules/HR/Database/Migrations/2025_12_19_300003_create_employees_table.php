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
            $table->string('employee_number', 30)->unique();

            // Personal details
            $table->string('first_name');
            $table->string('middle_name')->nullable();
            $table->string('last_name');
            $table->string('national_id', 30)->nullable()->unique();
            $table->string('kra_pin', 20)->nullable()->unique();
            $table->string('nssf_number', 30)->nullable();
            $table->string('shif_number', 30)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 10)->nullable();
            $table->text('address')->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_phone', 30)->nullable();

            // Employment
            $table->date('hire_date');
            $table->date('termination_date')->nullable();
            $table->string('termination_reason')->nullable();
            $table->string('employment_type', 20)->default('permanent');
            $table->string('status', 20)->default('active');
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('job_title_id')->nullable()->constrained('job_titles')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();

            // Pay
            $table->decimal('basic_salary', 15, 2)->default(0);
            $table->string('pay_frequency', 20)->default('monthly');
            $table->string('payment_method', 20)->default('bank');
            $table->string('bank_name')->nullable();
            $table->string('bank_branch')->nullable();
            $table->string('bank_code', 20)->nullable();
            $table->string('bank_account_number', 40)->nullable();
            $table->string('bank_account_name')->nullable();
            $table->string('mpesa_phone', 20)->nullable();

            // Tax and statutory inputs
            $table->boolean('is_resident')->default(true);
            $table->boolean('has_disability_exemption')->default(false);
            $table->string('disability_certificate_number', 50)->nullable();
            $table->decimal('helb_monthly_deduction', 15, 2)->default(0);
            $table->decimal('pension_contribution', 15, 2)->default(0);
            $table->decimal('insurance_premium', 15, 2)->default(0);

            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'hire_date']);
            $table->index('last_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
