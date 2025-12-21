<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->onDelete('cascade');
            $table->string('name'); // Basic Salary, Housing Allowance, Transport, Medical, etc
            $table->enum('type', ['earning', 'deduction']);
            $table->decimal('amount', 15, 2);
            $table->boolean('is_taxable')->default(true);
            $table->boolean('is_recurring')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Add more fields to payroll_records (if they don't exist)
        Schema::table('payroll_records', function (Blueprint $table) {
            if (!Schema::hasColumn('payroll_records', 'gross_salary')) {
                $table->decimal('gross_salary', 15, 2)->default(0)->after('amount');
            }
            if (!Schema::hasColumn('payroll_records', 'total_earnings')) {
                $table->decimal('total_earnings', 15, 2)->default(0)->after('gross_salary');
            }
            if (!Schema::hasColumn('payroll_records', 'total_deductions')) {
                $table->decimal('total_deductions', 15, 2)->default(0)->after('total_earnings');
            }
            if (!Schema::hasColumn('payroll_records', 'paye_tax')) {
                $table->decimal('paye_tax', 15, 2)->default(0)->after('total_deductions');
            }
            if (!Schema::hasColumn('payroll_records', 'nhif')) {
                $table->decimal('nhif', 15, 2)->default(0)->after('paye_tax');
            }
            if (!Schema::hasColumn('payroll_records', 'nssf')) {
                $table->decimal('nssf', 15, 2)->default(0)->after('nhif');
            }
            if (!Schema::hasColumn('payroll_records', 'net_salary')) {
                $table->decimal('net_salary', 15, 2)->default(0)->after('nssf');
            }
            if (!Schema::hasColumn('payroll_records', 'days_worked')) {
                $table->integer('days_worked')->default(0)->after('net_salary');
            }
            if (!Schema::hasColumn('payroll_records', 'days_absent')) {
                $table->integer('days_absent')->default(0)->after('days_worked');
            }
            if (!Schema::hasColumn('payroll_records', 'overtime_hours')) {
                $table->decimal('overtime_hours', 8, 2)->default(0)->after('days_absent');
            }
            if (!Schema::hasColumn('payroll_records', 'overtime_pay')) {
                $table->decimal('overtime_pay', 15, 2)->default(0)->after('overtime_hours');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payroll_records', function (Blueprint $table) {
            $table->dropColumn([
                'gross_salary', 'total_earnings', 'total_deductions',
                'paye_tax', 'nhif', 'nssf', 'net_salary',
                'days_worked', 'days_absent', 'overtime_hours', 'overtime_pay'
            ]);
        });
        
        Schema::dropIfExists('salary_components');
    }
};
