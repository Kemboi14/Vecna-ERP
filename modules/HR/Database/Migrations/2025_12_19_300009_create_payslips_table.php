<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();

            // Snapshot of employee details at the time of the run (statutory returns need them as they were).
            $table->string('employee_number', 30);
            $table->string('employee_name');
            $table->string('national_id', 30)->nullable();
            $table->string('kra_pin', 20)->nullable();
            $table->string('nssf_number', 30)->nullable();
            $table->string('shif_number', 30)->nullable();
            $table->string('department')->nullable();
            $table->string('job_title')->nullable();
            $table->string('payment_method', 20)->nullable();
            $table->string('bank_name')->nullable();
            $table->string('bank_branch')->nullable();
            $table->string('bank_code', 20)->nullable();
            $table->string('bank_account_number', 40)->nullable();
            $table->string('mpesa_phone', 20)->nullable();
            $table->boolean('is_resident')->default(true);
            $table->boolean('has_disability_exemption')->default(false);
            $table->decimal('days_worked_ratio', 7, 4)->default(1);

            foreach ([
                'basic_salary', 'taxable_allowances', 'non_taxable_allowances', 'gross_pay',
                'nssf_tier1_employee', 'nssf_tier2_employee', 'nssf_employee',
                'nssf_tier1_employer', 'nssf_tier2_employer', 'nssf_employer',
                'shif', 'ahl_employee', 'ahl_employer', 'pension_contribution', 'pension_deduction',
                'taxable_pay', 'paye_before_relief', 'personal_relief', 'insurance_relief', 'ahl_relief',
                'paye', 'helb', 'other_deductions', 'total_deductions', 'net_pay',
                'nita', 'employer_cost',
            ] as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }

            $table->json('breakdown')->nullable();
            $table->timestamps();

            $table->unique(['payroll_run_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslips');
    }
};
