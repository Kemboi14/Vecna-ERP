<?php

namespace Modules\Finance\Services;

use Modules\Finance\Models\Account;
use Modules\Finance\Models\JournalEntryLine;
use Modules\Finance\Models\VatTransaction;

class VatCalculationService
{
    private const KENYA_VAT_RATE = 0.16; // 16% standard VAT rate
    private const ZERO_RATED_VAT = 0.00;
    private const EXEMPT_VAT = 0.00;

    public function calculateVat(float $amount, string $vatType = 'standard'): array
    {
        $rate = match($vatType) {
            'standard' => self::KENYA_VAT_RATE,
            'zero_rated' => self::ZERO_RATED_VAT,
            'exempt' => self::EXEMPT_VAT,
            default => self::KENYA_VAT_RATE,
        };

        $vatAmount = $amount * $rate;
        $netAmount = $amount;
        $grossAmount = $netAmount + $vatAmount;

        return [
            'net_amount' => $netAmount,
            'vat_amount' => $vatAmount,
            'vat_rate' => $rate,
            'gross_amount' => $grossAmount,
            'vat_type' => $vatType,
        ];
    }

    public function calculateVatFromGross(float $grossAmount, string $vatType = 'standard'): array
    {
        $rate = match($vatType) {
            'standard' => self::KENYA_VAT_RATE,
            'zero_rated' => self::ZERO_RATED_VAT,
            'exempt' => self::EXEMPT_VAT,
            default => self::KENYA_VAT_RATE,
        };

        $netAmount = $rate > 0 ? $grossAmount / (1 + $rate) : $grossAmount;
        $vatAmount = $grossAmount - $netAmount;

        return [
            'net_amount' => $netAmount,
            'vat_amount' => $vatAmount,
            'vat_rate' => $rate,
            'gross_amount' => $grossAmount,
            'vat_type' => $vatType,
        ];
    }

    public function isVatApplicable(Account $account): bool
    {
        return $account->vat_applicable && $account->vat_rate > 0;
    }

    public function getVatRateForAccount(Account $account): float
    {
        return $this->isVatApplicable($account) ? $account->vat_rate : 0.0000;
    }

    public function processJournalEntryVat(JournalEntryLine $line): ?VatTransaction
    {
        if (!$line->hasVat()) {
            return null;
        }

        return VatTransaction::createFromJournalLine($line);
    }

    public function getVatLiabilityForPeriod(string $period): array
    {
        return VatTransaction::getVatLiabilityForPeriod($period);
    }

    public function getVatTransactionsForPeriod(string $period): array
    {
        $outputVat = VatTransaction::outputVat()
            ->byTaxPeriod($period)
            ->with(['journalEntryLine.account', 'journalEntryLine.journalEntry'])
            ->get()
            ->map(function($vat) {
                return [
                    'id' => $vat->id,
                    'vat_amount' => $vat->vat_amount,
                    'vat_rate' => $vat->vat_rate,
                    'net_amount' => $vat->net_amount,
                    'gross_amount' => $vat->gross_amount,
                    'tax_date' => $vat->tax_date,
                    'reference_document' => $vat->reference_document,
                    'account_name' => $vat->journalEntryLine->account->name,
                    'description' => $vat->journalEntryLine->description,
                    'status' => $vat->status,
                ];
            });

        $inputVat = VatTransaction::inputVat()
            ->byTaxPeriod($period)
            ->with(['journalEntryLine.account', 'journalEntryLine.journalEntry'])
            ->get()
            ->map(function($vat) {
                return [
                    'id' => $vat->id,
                    'vat_amount' => $vat->vat_amount,
                    'vat_rate' => $vat->vat_rate,
                    'net_amount' => $vat->net_amount,
                    'gross_amount' => $vat->gross_amount,
                    'tax_date' => $vat->tax_date,
                    'reference_document' => $vat->reference_document,
                    'account_name' => $vat->journalEntryLine->account->name,
                    'description' => $vat->journalEntryLine->description,
                    'status' => $vat->status,
                ];
            });

        return [
            'output_vat' => $outputVat,
            'input_vat' => $inputVat,
            'liability' => $this->getVatLiabilityForPeriod($period),
        ];
    }

    public function updateVatTransactionsForJournalEntry(JournalEntryLine $line): void
    {
        // Remove existing VAT transaction if any
        VatTransaction::where('journal_entry_line_id', $line->id)->delete();

        // Create new VAT transaction if applicable
        $this->processJournalEntryVat($line);
    }

    public function claimVatForPeriod(string $period, int $claimedBy): void
    {
        VatTransaction::byTaxPeriod($period)
            ->pending()
            ->update([
                'status' => 'claimed',
                'notes' => 'VAT claimed for period ' . $period,
            ]);
    }

    public function reverseVatTransaction(int $vatTransactionId, string $reason): void
    {
        $vatTransaction = VatTransaction::findOrFail($vatTransactionId);
        $vatTransaction->reverse();
        $vatTransaction->update(['notes' => $reason]);
    }

    public function getVatSummaryForPeriod(string $period): array
    {
        $liability = $this->getVatLiabilityForPeriod($period);
        
        $totalTransactions = VatTransaction::byTaxPeriod($period)->count();
        $pendingTransactions = VatTransaction::byTaxPeriod($period)->pending()->count();
        $claimedTransactions = VatTransaction::byTaxPeriod($period)->claimed()->count();

        return [
            'period' => $period,
            'total_output_vat' => $liability['output_vat'],
            'total_input_vat' => $liability['input_vat'],
            'net_vat_payable' => $liability['net_vat_payable'],
            'total_transactions' => $totalTransactions,
            'pending_transactions' => $pendingTransactions,
            'claimed_transactions' => $claimedTransactions,
            'claim_status' => $pendingTransactions > 0 ? 'pending' : 'claimed',
        ];
    }

    public function validateVatCalculation(array $items): array
    {
        $errors = [];
        $warnings = [];

        foreach ($items as $item) {
            // Check if VAT is applicable but rate is zero
            if ($item['vat_applicable'] && $item['vat_rate'] == 0) {
                $warnings[] = "Item '{$item['description']}' is VAT applicable but has zero VAT rate";
            }

            // Check if VAT amount calculation is correct
            if ($item['vat_applicable']) {
                $expectedVat = $item['net_amount'] * $item['vat_rate'];
                if (abs($expectedVat - $item['vat_amount']) > 0.01) {
                    $errors[] = "VAT amount mismatch for item '{$item['description']}': expected {$expectedVat}, got {$item['vat_amount']}";
                }
            }

            // Check if gross amount is correct
            $expectedGross = $item['net_amount'] + $item['vat_amount'];
            if (abs($expectedGross - $item['gross_amount']) > 0.01) {
                $errors[] = "Gross amount mismatch for item '{$item['description']}': expected {$expectedGross}, got {$item['gross_amount']}";
            }
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'warnings' => $warnings,
        ];
    }

    public function getVatAccounts(): array
    {
        $outputVatAccount = Account::where('name', 'VAT Payable')->first();
        $inputVatAccount = Account::where('name', 'VAT Receivable')->first();

        return [
            'output_vat_account' => $outputVatAccount,
            'input_vat_account' => $inputVatAccount,
        ];
    }

    public function generateVatReport(string $period): array
    {
        $summary = $this->getVatSummaryForPeriod($period);
        $transactions = $this->getVatTransactionsForPeriod($period);

        return [
            'summary' => $summary,
            'transactions' => $transactions,
            'generated_at' => now()->toISOString(),
            'generated_by' => auth()->user()?->name ?? 'System',
        ];
    }

    public function getCurrentTaxPeriod(): string
    {
        return VatTransaction::generateTaxPeriod(now());
    }

    public function getTaxPeriods(int $year = null): array
    {
        $year = $year ?? date('Y');
        $periods = [];

        for ($quarter = 1; $quarter <= 4; $quarter++) {
            $periods[] = $year . '-Q' . $quarter;
        }

        return $periods;
    }

    public function getVatLiabilityTrend(int $year = null): array
    {
        $year = $year ?? date('Y');
        $periods = $this->getTaxPeriods($year);
        $trend = [];

        foreach ($periods as $period) {
            $liability = $this->getVatLiabilityForPeriod($period);
            $trend[] = [
                'period' => $period,
                'output_vat' => $liability['output_vat'],
                'input_vat' => $liability['input_vat'],
                'net_vat' => $liability['net_vat_payable'],
            ];
        }

        return $trend;
    }
}
