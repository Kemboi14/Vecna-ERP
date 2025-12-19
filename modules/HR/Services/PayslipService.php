<?php

namespace Modules\HR\Services;

use Modules\HR\Models\PayrollRecord;
use Modules\HR\Models\Employee;
use Modules\HR\Models\PayrollPeriod;
use PDF;
use Carbon\Carbon;

class PayslipService
{
    public function generatePayslip(PayrollRecord $payrollRecord): array
    {
        $employee = $payrollRecord->employee;
        $period = $payrollRecord->payrollPeriod;

        $payslipData = [
            'employee_info' => [
                'name' => $employee->full_name,
                'employee_number' => $employee->employee_number,
                'department' => $employee->department->name ?? 'N/A',
                'position' => $employee->role->name ?? 'N/A',
                'id_number' => $employee->national_id,
                'tax_pin' => $employee->tax_pin,
                'nhif_number' => $employee->nhif_number,
                'nssf_number' => $employee->nssf_number,
                'bank_name' => $employee->bank_name,
                'bank_account' => $employee->bank_account_number,
                'bank_branch' => $employee->bank_branch,
            ],
            'period_info' => [
                'payroll_period' => $period->name,
                'pay_date' => $period->payment_date->format('d M Y'),
                'start_date' => $period->start_date->format('d M Y'),
                'end_date' => $period->end_date->format('d M Y'),
            ],
            'earnings' => [
                'basic_salary' => number_format($payrollRecord->basic_salary, 2),
                'housing_allowance' => number_format($payrollRecord->housing_allowance, 2),
                'transport_allowance' => number_format($payrollRecord->transport_allowance, 2),
                'medical_allowance' => number_format($payrollRecord->medical_allowance, 2),
                'other_allowances' => number_format($payrollRecord->other_allowances, 2),
                'gross_pay' => number_format($payrollRecord->gross_pay, 2),
            ],
            'deductions' => [
                'paye_tax' => number_format($payrollRecord->paye_tax, 2),
                'nhif_deduction' => number_format($payrollRecord->nhif_deduction, 2),
                'nssf_deduction' => number_format($payrollRecord->nssf_deduction, 2),
                'helb_deduction' => number_format($payrollRecord->helb_deduction, 2),
                'other_deductions' => number_format($payrollRecord->other_deductions, 2),
                'total_deductions' => number_format($payrollRecord->total_deductions, 2),
            ],
            'summary' => [
                'net_pay' => number_format($payrollRecord->net_pay, 2),
                'net_pay_words' => $this->numberToWords($payrollRecord->net_pay),
                'pay_currency' => 'KES',
            ],
        ];

        return $payslipData;
    }

    public function generatePayslipPDF(PayrollRecord $payrollRecord): string
    {
        $payslipData = $this->generatePayslip($payrollRecord);
        
        $pdf = new PDF();
        $pdf->AddPage();
        
        // Header
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->Cell(0, 10, 'PAYSLIP', 0, 1, 'C');
        $pdf->Ln(10);
        
        // Company Info
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(0, 6, 'Company Name: Vecna ERP Solutions', 0, 1);
        $pdf->Cell(0, 6, 'Date: ' . now()->format('d M Y'), 0, 1);
        $pdf->Ln(8);
        
        // Employee Info
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(0, 6, 'EMPLOYEE INFORMATION', 0, 1);
        $pdf->Ln(6);
        
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(40, 6, 'Name:', 0, 0);
        $pdf->Cell(60, 6, $payslipData['employee_info']['name'], 0, 0);
        $pdf->Cell(40, 6, 'Employee No:', 0, 0);
        $pdf->Cell(40, 6, $payslipData['employee_info']['employee_number'], 0, 1);
        $pdf->Ln(5);
        
        $pdf->Cell(40, 6, 'Department:', 0, 0);
        $pdf->Cell(60, 6, $payslipData['employee_info']['department'], 0, 0);
        $pdf->Cell(40, 6, 'Position:', 0, 0);
        $pdf->Cell(40, 6, $payslipData['employee_info']['position'], 0, 1);
        $pdf->Ln(5);
        
        $pdf->Cell(40, 6, 'ID Number:', 0, 0);
        $pdf->Cell(60, 6, $payslipData['employee_info']['id_number'], 0, 0);
        $pdf->Cell(40, 6, 'Tax PIN:', 0, 0);
        $pdf->Cell(40, 6, $payslipData['employee_info']['tax_pin'], 0, 1);
        $pdf->Ln(10);
        
        // Earnings
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(0, 6, 'EARNINGS', 0, 1);
        $pdf->Ln(6);
        
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(60, 6, 'Basic Salary:', 0, 0);
        $pdf->Cell(40, 6, $payslipData['earnings']['basic_salary'], 0, 1, 'R');
        $pdf->Ln(5);
        
        $pdf->Cell(60, 6, 'Housing Allowance:', 0, 0);
        $pdf->Cell(40, 6, $payslipData['earnings']['housing_allowance'], 0, 1, 'R');
        $pdf->Ln(5);
        
        $pdf->Cell(60, 6, 'Transport Allowance:', 0, 0);
        $pdf->Cell(40, 6, $payslipData['earnings']['transport_allowance'], 0, 1, 'R');
        $pdf->Ln(5);
        
        $pdf->Cell(60, 6, 'Medical Allowance:', 0, 0);
        $pdf->Cell(40, 6, $payslipData['earnings']['medical_allowance'], 0, 1, 'R');
        $pdf->Ln(5);
        
        $pdf->Cell(60, 6, 'Other Allowances:', 0, 0);
        $pdf->Cell(40, 6, $payslipData['earnings']['other_allowances'], 0, 1, 'R');
        $pdf->Ln(5);
        
        $pdf->Cell(60, 6, 'Gross Pay:', 0, 0);
        $pdf->Cell(40, 6, $payslipData['earnings']['gross_pay'], 0, 1, 'R');
        $pdf->Ln(10);
        
        // Deductions
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(0, 6, 'DEDUCTIONS', 0, 1);
        $pdf->Ln(6);
        
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(60, 6, 'PAYE Tax:', 0, 0);
        $pdf->Cell(40, 6, $payslipData['deductions']['paye_tax'], 0, 1, 'R');
        $pdf->Ln(5);
        
        $pdf->Cell(60, 6, 'NHIF Deduction:', 0, 0);
        $pdf->Cell(40, 6, $payslipData['deductions']['nhif_deduction'], 0, 1, 'R');
        $pdf->Ln(5);
        
        $pdf->Cell(60, 6, 'NSSF Deduction:', 0, 0);
        $pdf->Cell(40, 6, $payslipData['deductions']['nssf_deduction'], 0, 1, 'R');
        $pdf->Ln(5);
        
        $pdf->Cell(60, 6, 'HELB Deduction:', 0, 0);
        $pdf->Cell(40, 6, $payslipData['deductions']['helb_deduction'], 0, 1, 'R');
        $pdf->Ln(5);
        
        $pdf->Cell(60, 6, 'Other Deductions:', 0, 0);
        $pdf->Cell(40, 6, $payslipData['deductions']['other_deductions'], 0, 1, 'R');
        $pdf->Ln(5);
        
        $pdf->Cell(60, 6, 'Total Deductions:', 0, 0);
        $pdf->Cell(40, 6, $payslipData['deductions']['total_deductions'], 0, 1, 'R');
        $pdf->Ln(10);
        
        // Summary
        $pdf->SetFont('Arial', 'B', 14);
        $pdf->Cell(60, 8, 'NET PAY:', 0, 0);
        $pdf->Cell(40, 8, $payslipData['summary']['net_pay'], 0, 1, 'R');
        $pdf->Ln(8);
        
        $pdf->SetFont('Arial', 'I', 10);
        $pdf->Cell(100, 6, '(' . $payslipData['summary']['net_pay_words'] . ' ' . $payslipData['summary']['pay_currency'] . ')', 0, 1, 'C');
        $pdf->Ln(10);
        
        // Footer
        $pdf->SetFont('Arial', '', 8);
        $pdf->Cell(0, 6, 'This is a computer-generated payslip and does not require signature.', 0, 1, 'C');
        $pdf->Ln(5);
        $pdf->Cell(0, 6, 'Generated on: ' . now()->format('d M Y H:i'), 0, 1, 'C');
        
        return $pdf->Output('S', 'payslip_' . $payrollRecord->employee->employee_number . '_' . $payrollRecord->payrollPeriod->name . '.pdf');
    }

    public function generateBulkPayslips(PayrollPeriod $period): array
    {
        $payrollRecords = PayrollRecord::where('payroll_period_id', $period->id)
            ->with('employee.department', 'employee.role')
            ->get();

        $payslips = [];
        
        foreach ($payrollRecords as $record) {
            $payslips[] = [
                'employee' => $record->employee->full_name,
                'employee_number' => $record->employee->employee_number,
                'pdf_content' => $this->generatePayslipPDF($record),
            ];
        }

        return [
            'period' => $period,
            'total_employees' => count($payrollRecords),
            'payslips' => $payslips,
            'generated_at' => now()->toISOString(),
        ];
    }

    public function emailPayslip(PayrollRecord $payrollRecord, string $email): bool
    {
        try {
            $pdfContent = $this->generatePayslipPDF($payrollRecord);
            
            // In a real implementation, you would use Laravel's Mail facade
            // For now, return success
            return true;
        } catch (\Exception $e) {
            \Log::error('Failed to email payslip: ' . $e->getMessage());
            return false;
        }
    }

    private function numberToWords(float $number): string
    {
        // Simple number to words conversion for Kenyan shillings
        $words = [];
        
        if ($number >= 1000000) {
            $millions = floor($number / 1000000);
            $words[] = $this->convertNumberToWords($millions) . ' Million';
            $number = $number % 1000000;
        }
        
        if ($number >= 1000) {
            $thousands = floor($number / 1000);
            $words[] = $this->convertNumberToWords($thousands) . ' Thousand';
            $number = $number % 1000;
        }
        
        if ($number > 0) {
            $words[] = $this->convertNumberToWords($number) . ' Shillings';
        }
        
        return implode(' ', $words);
    }

    private function convertNumberToWords(int $number): string
    {
        $ones = ['Zero', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine'];
        $tens = ['', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $scales = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        
        if ($number === 0) return 'Zero';
        
        $words = [];
        
        if ($number >= 100) {
            $hundreds = floor($number / 100);
            $words[] = $ones[$hundreds] . ' Hundred';
            $number = $number % 100;
        }
        
        if ($number >= 20) {
            $tens = floor($number / 10);
            $words[] = $scales[$tens];
            $number = $number % 10;
        }
        
        if ($number > 0) {
            $words[] = $ones[$number];
        }
        
        return implode(' ', $words);
    }
}
