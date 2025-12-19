<?php

namespace Modules\Finance\Services;

use Modules\Finance\Models\VatTransaction;
use Modules\Finance\Models\Account;

class KraVatReportingService
{
    private VatCalculationService $vatService;

    public function __construct(VatCalculationService $vatService)
    {
        $this->vatService = $vatService;
    }

    public function generateVatReturn(string $period): array
    {
        $periodInfo = $this->parsePeriod($period);
        $vatData = $this->vatService->getVatTransactionsForPeriod($period);
        $liability = $this->vatService->getVatLiabilityForPeriod($period);

        return [
            'return_info' => [
                'tax_period' => $period,
                'period_type' => 'quarterly',
                'quarter' => $periodInfo['quarter'],
                'year' => $periodInfo['year'],
                'return_date' => now()->toDateString(),
                'due_date' => $this->calculateDueDate($periodInfo),
                'taxpayer_pin' => $this->getTaxpayerPin(),
            ],
            'vat_liability' => [
                'output_vat' => $liability['output_vat'],
                'input_vat' => $liability['input_vat'],
                'net_vat_payable' => $liability['net_vat_payable'],
                'vat_refund' => $liability['net_vat_payable'] < 0 ? abs($liability['net_vat_payable']) : 0,
            ],
            'detailed_transactions' => [
                'output_vat_transactions' => $this->formatOutputVatTransactions($vatData['output_vat']),
                'input_vat_transactions' => $this->formatInputVatTransactions($vatData['input_vat']),
            ],
            'summary' => [
                'total_output_transactions' => $vatData['output_vat']->count(),
                'total_input_transactions' => $vatData['input_vat']->count(),
                'total_taxable_supplies' => $vatData['output_vat']->sum('net_amount'),
                'total_taxable_purchases' => $vatData['input_vat']->sum('net_amount'),
            ],
        ];
    }

    public function exportVatReturnForItax(string $period): array
    {
        $vatReturn = $this->generateVatReturn($period);
        
        // Format for KRA iTAX system
        return [
            'header' => [
                'form_type' => 'VAT_RETURN',
                'tax_period' => $period,
                'pin' => $this->getTaxpayerPin(),
                'company_name' => $this->getCompanyName(),
                'return_date' => now()->format('d/m/Y'),
            ],
            'section_1' => [
                'total_output_vat' => number_format($vatReturn['vat_liability']['output_vat'], 2, '.', ''),
                'total_input_vat' => number_format($vatReturn['vat_liability']['input_vat'], 2, '.', ''),
                'vat_payable' => number_format($vatReturn['vat_liability']['net_vat_payable'], 2, '.', ''),
                'vat_refund' => number_format($vatReturn['vat_liability']['vat_refund'], 2, '.', ''),
            ],
            'section_2' => [
                'taxable_supplies' => number_format($vatReturn['summary']['total_taxable_supplies'], 2, '.', ''),
                'exempt_supplies' => '0.00',
                'zero_rated_supplies' => '0.00',
                'taxable_purchases' => number_format($vatReturn['summary']['total_taxable_purchases'], 2, '.', ''),
            ],
            'attachments' => $this->generateAttachments($period),
        ];
    }

    public function generateVatCertificate(string $period): array
    {
        $vatReturn = $this->generateVatReturn($period);
        
        return [
            'certificate_info' => [
                'certificate_number' => $this->generateCertificateNumber($period),
                'tax_period' => $period,
                'issue_date' => now()->toDateString(),
                'taxpayer_pin' => $this->getTaxpayerPin(),
                'company_name' => $this->getCompanyName(),
            ],
            'certified_amounts' => [
                'output_vat_certified' => $vatReturn['vat_liability']['output_vat'],
                'input_vat_certified' => $vatReturn['vat_liability']['input_vat'],
                'net_vat_payable_certified' => $vatReturn['vat_liability']['net_vat_payable'],
            ],
            'declaration' => [
                'declared_by' => auth()->user()?->name ?? 'System',
                'declaration_date' => now()->toDateString(),
                'signature_required' => true,
            ],
        ];
    }

    public function validateVatReturn(string $period): array
    {
        $errors = [];
        $warnings = [];

        // Check if period is valid
        if (!$this->isValidPeriod($period)) {
            $errors[] = 'Invalid tax period format. Expected format: YYYY-QX (e.g., 2025-Q1)';
        }

        // Check if period is complete
        if (!$this->isPeriodComplete($period)) {
            $warnings[] = 'Tax period is not yet complete. Some transactions may be missing.';
        }

        // Check for negative VAT liability (possible refund)
        $liability = $this->vatService->getVatLiabilityForPeriod($period);
        if ($liability['net_vat_payable'] < 0) {
            $warnings[] = 'Negative VAT liability detected. This may result in a VAT refund.';
        }

        // Check for missing VAT transactions
        $vatData = $this->vatService->getVatTransactionsForPeriod($period);
        if ($vatData['output_vat']->isEmpty() && $vatData['input_vat']->isEmpty()) {
            $errors[] = 'No VAT transactions found for the period. Please verify your data.';
        }

        // Check for large discrepancies
        $totalOutput = $vatData['output_vat']->sum('vat_amount');
        $totalInput = $vatData['input_vat']->sum('vat_amount');
        
        if ($totalOutput > 10000000) { // 10 million KES threshold
            $warnings[] = 'High output VAT amount detected. Please verify for accuracy.';
        }

        if ($totalInput > 10000000) { // 10 million KES threshold
            $warnings[] = 'High input VAT amount detected. Please verify for accuracy.';
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'warnings' => $warnings,
        ];
    }

    public function submitVatReturn(string $period, array $submissionData): array
    {
        $validation = $this->validateVatReturn($period);
        
        if (!$validation['valid']) {
            throw new \InvalidArgumentException('VAT return validation failed: ' . implode(', ', $validation['errors']));
        }

        // Mark VAT transactions as claimed
        $this->vatService->claimVatForPeriod($period, auth()->id());

        // Create submission record
        $submission = [
            'period' => $period,
            'submission_date' => now()->toDateString(),
            'submitted_by' => auth()->user()?->name,
            'status' => 'submitted',
            'reference_number' => $this->generateSubmissionReference($period),
            'validation_warnings' => $validation['warnings'],
        ];

        // Store submission data (you might want to create a submissions table)
        return $submission;
    }

    private function parsePeriod(string $period): array
    {
        $parts = explode('-', $period);
        return [
            'year' => (int)$parts[0],
            'quarter' => (int)substr($parts[1], 1),
        ];
    }

    private function calculateDueDate(array $periodInfo): string
    {
        // VAT returns are due by the 20th day of the month following the quarter end
        $quarterEndMonth = $periodInfo['quarter'] * 3;
        $dueMonth = $quarterEndMonth + 1;
        $dueYear = $dueMonth > 12 ? $periodInfo['year'] + 1 : $periodInfo['year'];
        $dueMonth = $dueMonth > 12 ? 1 : $dueMonth;
        
        return sprintf('%04d-%02d-20', $dueYear, $dueMonth);
    }

    private function formatOutputVatTransactions($transactions): array
    {
        return $transactions->map(function($transaction) {
            return [
                'transaction_date' => $transaction['tax_date'],
                'invoice_number' => $transaction['reference_document'],
                'customer_name' => 'Customer', // Would need to get from related invoice
                'net_amount' => number_format($transaction['net_amount'], 2, '.', ''),
                'vat_amount' => number_format($transaction['vat_amount'], 2, '.', ''),
                'gross_amount' => number_format($transaction['gross_amount'], 2, '.', ''),
                'vat_rate' => number_format($transaction['vat_rate'] * 100, 2, '.', '') . '%',
            ];
        })->toArray();
    }

    private function formatInputVatTransactions($transactions): array
    {
        return $transactions->map(function($transaction) {
            return [
                'transaction_date' => $transaction['tax_date'],
                'invoice_number' => $transaction['reference_document'],
                'supplier_name' => 'Supplier', // Would need to get from related expense
                'net_amount' => number_format($transaction['net_amount'], 2, '.', ''),
                'vat_amount' => number_format($transaction['vat_amount'], 2, '.', ''),
                'gross_amount' => number_format($transaction['gross_amount'], 2, '.', ''),
                'vat_rate' => number_format($transaction['vat_rate'] * 100, 2, '.', '') . '%',
            ];
        })->toArray();
    }

    private function generateAttachments(string $period): array
    {
        return [
            'vat_return_form' => $this->generateVatReturnForm($period),
            'supporting_documents' => $this->generateSupportingDocuments($period),
            'tax_computation' => $this->generateTaxComputation($period),
        ];
    }

    private function generateVatReturnForm(string $period): array
    {
        $vatReturn = $this->generateVatReturn($period);
        
        return [
            'form_name' => 'VAT Return Form',
            'form_data' => $vatReturn,
            'generated_at' => now()->toISOString(),
        ];
    }

    private function generateSupportingDocuments(string $period): array
    {
        // Generate list of supporting documents required for KRA
        return [
            'sales_invoices' => 'All VAT invoices for the period',
            'purchase_invoices' => 'All VAT purchase invoices for the period',
            'import_documents' => 'Import documents (if applicable)',
            'export_documents' => 'Export documents (if applicable)',
        ];
    }

    private function generateTaxComputation(string $period): array
    {
        $liability = $this->vatService->getVatLiabilityForPeriod($period);
        
        return [
            'computation_details' => [
                'total_output_vat' => $liability['output_vat'],
                'total_input_vat' => $liability['input_vat'],
                'net_vat_payable' => $liability['net_vat_payable'],
                'computation_method' => 'Standard VAT computation',
            ],
        ];
    }

    private function getTaxpayerPin(): string
    {
        // This should come from tenant settings or company profile
        return 'P051234567P'; // Example PIN
    }

    private function getCompanyName(): string
    {
        // This should come from tenant settings or company profile
        return 'VECNA ERP SOLUTIONS LTD';
    }

    private function generateCertificateNumber(string $period): string
    {
        return 'VAT-CERT-' . str_replace('-', '', $period) . '-' . time();
    }

    private function generateSubmissionReference(string $period): string
    {
        return 'VAT-SUB-' . str_replace('-', '', $period) . '-' . time();
    }

    private function isValidPeriod(string $period): bool
    {
        return preg_match('/^\d{4}-Q[1-4]$/', $period);
    }

    private function isPeriodComplete(string $period): bool
    {
        $periodInfo = $this->parsePeriod($period);
        $currentQuarter = ceil(date('n') / 3);
        $currentYear = date('Y');
        
        if ($periodInfo['year'] < $currentYear) {
            return true;
        }
        
        if ($periodInfo['year'] == $currentYear && $periodInfo['quarter'] < $currentQuarter) {
            return true;
        }
        
        return false;
    }
}
