<?php

namespace Modules\Finance\Services;

use App\Models\User;
use Modules\Finance\Models\MpesaTransaction;
use Modules\Finance\Models\JournalEntryLine;
use Modules\POS\Models\Sale;

class MpesaReconciliationService
{
    public function reconcilePendingTransactions(User $reconciledBy): array
    {
        $unmatchedTransactions = MpesaTransaction::completed()
            ->unmatched()
            ->orderBy('transaction_date')
            ->get();

        $reconciled = [];
        $unmatched = [];

        foreach ($unmatchedTransactions as $mpesaTx) {
            $match = $this->findMatchingTransaction($mpesaTx);
            
            if ($match) {
                $this->performReconciliation($mpesaTx, $match['type'], $match['id'], $reconciledBy);
                $reconciled[] = [
                    'mpesa_transaction_id' => $mpesaTx->id,
                    'matched_to' => $match['type'] . ' #' . $match['id'],
                    'amount' => $mpesaTx->amount,
                ];
            } else {
                $unmatched[] = [
                    'mpesa_transaction_id' => $mpesaTx->id,
                    'transaction_id' => $mpesaTx->transaction_id,
                    'amount' => $mpesaTx->amount,
                    'phone_number' => $mpesaTx->phone_number,
                    'transaction_date' => $mpesaTx->transaction_date->format('Y-m-d H:i:s'),
                ];
            }
        }

        return [
            'reconciled_count' => count($reconciled),
            'unmatched_count' => count($unmatched),
            'reconciled_transactions' => $reconciled,
            'unmatched_transactions' => $unmatched,
        ];
    }

    public function findMatchingTransaction(MpesaTransaction $mpesaTx): ?array
    {
        // Try to match with sales first
        $saleMatch = $this->findMatchingSale($mpesaTx);
        if ($saleMatch) {
            return ['type' => 'sale', 'id' => $saleMatch];
        }

        // Try to match with invoice payments
        $invoiceMatch = $this->findMatchingInvoice($mpesaTx);
        if ($invoiceMatch) {
            return ['type' => 'invoice', 'id' => $invoiceMatch];
        }

        return null;
    }

    private function findMatchingSale(MpesaTransaction $mpesaTx): ?int
    {
        $amount = $mpesaTx->amount;
        $transactionDate = $mpesaTx->transaction_date->toDateString();
        $phoneNumber = $mpesaTx->phone_number;

        // Look for sales with matching amount and date
        $sales = Sale::whereDate('created_at', $transactionDate)
                    ->where('payment_method', 'mpesa')
                    ->where('total_amount', $amount)
                    ->whereDoesntHave('mpesaTransactions')
                    ->get();

        foreach ($sales as $sale) {
            // Additional matching criteria can be added here
            if ($this->isSaleMatch($sale, $mpesaTx)) {
                return $sale->id;
            }
        }

        return null;
    }

    private function findMatchingInvoice(MpesaTransaction $mpesaTx): ?int
    {
        $amount = $mpesaTx->amount;
        $transactionDate = $mpesaTx->transaction_date->toDateString();

        // Look for invoices with matching payment amount and date
        $invoices = \Modules\Finance\Models\Invoice::whereDate('paid_date', $transactionDate)
                    ->where('payment_method', 'mpesa')
                    ->where('paid_amount', $amount)
                    ->whereDoesntHave('mpesaTransactions')
                    ->get();

        foreach ($invoices as $invoice) {
            if ($this->isInvoiceMatch($invoice, $mpesaTx)) {
                return $invoice->id;
            }
        }

        return null;
    }

    private function isSaleMatch(Sale $sale, MpesaTransaction $mpesaTx): bool
    {
        // Basic matching - can be enhanced with more sophisticated logic
        return $sale->total_amount == $mpesaTx->amount &&
               $sale->payment_method === 'mpesa';
    }

    private function isInvoiceMatch(\Modules\Finance\Models\Invoice $invoice, MpesaTransaction $mpesaTx): bool
    {
        // Basic matching - can be enhanced with more sophisticated logic
        return $invoice->paid_amount == $mpesaTx->amount &&
               $invoice->payment_method === 'mpesa';
    }

    public function performReconciliation(MpesaTransaction $mpesaTx, string $referenceType, $referenceId, User $reconciledBy): void
    {
        $mpesaTx->reconcile($reconciledBy, $referenceType, $referenceId);

        // Update journal entry line if applicable
        if ($referenceType === 'sale') {
            $this->updateSaleJournalEntry($referenceId, $mpesaTx);
        } elseif ($referenceType === 'invoice') {
            $this->updateInvoiceJournalEntry($referenceId, $mpesaTx);
        }
    }

    private function updateSaleJournalEntry(int $saleId, MpesaTransaction $mpesaTx): void
    {
        $sale = Sale::find($saleId);
        if (!$sale) return;

        $journalEntry = $sale->journalEntries()->first();
        if (!$journalEntry) return;

        // Update cash account line with M-Pesa reference
        $cashLine = $journalEntry->lines()
            ->whereHas('account', function($query) {
                $query->where('is_cash_account', true);
            })
            ->first();

        if ($cashLine) {
            $cashLine->update([
                'reference_document' => $mpesaTx->transaction_id,
                'reference_date' => $mpesaTx->transaction_date->toDateString(),
                'is_reconciled' => true,
                'reconciled_at' => now(),
                'reconciled_by' => $mpesaTx->reconciled_by,
            ]);
        }
    }

    private function updateInvoiceJournalEntry(int $invoiceId, MpesaTransaction $mpesaTx): void
    {
        $invoice = \Modules\Finance\Models\Invoice::find($invoiceId);
        if (!$invoice) return;

        $journalEntry = $invoice->journalEntries()->first();
        if (!$journalEntry) return;

        // Update cash account line with M-Pesa reference
        $cashLine = $journalEntry->lines()
            ->whereHas('account', function($query) {
                $query->where('is_cash_account', true);
            })
            ->first();

        if ($cashLine) {
            $cashLine->update([
                'reference_document' => $mpesaTx->transaction_id,
                'reference_date' => $mpesaTx->transaction_date->toDateString(),
                'is_reconciled' => true,
                'reconciled_at' => now(),
                'reconciled_by' => $mpesaTx->reconciled_by,
            ]);
        }
    }

    public function getReconciliationReport(\DateTime $startDate, \DateTime $endDate): array
    {
        $summary = MpesaTransaction::getReconciliationSummary($startDate, $endDate);
        
        $detailedTransactions = MpesaTransaction::completed()
            ->byDateRange($startDate, $endDate)
            ->orderBy('transaction_date')
            ->get()
            ->map(function($tx) {
                return [
                    'transaction_id' => $tx->transaction_id,
                    'amount' => $tx->amount,
                    'phone_number' => $tx->phone_number,
                    'transaction_date' => $tx->transaction_date->format('Y-m-d H:i:s'),
                    'reconciliation_status' => $tx->reconciliation_status,
                    'matched_to' => $tx->reference_type ? 
                        $tx->reference_type . ' #' . $tx->reference_id : 'Unmatched',
                    'reconciled_at' => $tx->reconciled_at?->format('Y-m-d H:i:s'),
                ];
            });

        return [
            'summary' => $summary,
            'transactions' => $detailedTransactions,
        ];
    }

    public function getUnreconciledTransactions(): \Illuminate\Database\Eloquent\Collection
    {
        return MpesaTransaction::getUnreconciledTransactions();
    }

    public function manualReconciliation(int $mpesaTransactionId, string $referenceType, $referenceId, User $reconciledBy): void
    {
        $mpesaTx = MpesaTransaction::findOrFail($mpesaTransactionId);
        
        if (!$mpesaTx->canBeReconciled()) {
            throw new \Exception('Transaction cannot be reconciled');
        }

        $this->performReconciliation($mpesaTx, $referenceType, $referenceId, $reconciledBy);
    }

    public function unreconcileTransaction(int $mpesaTransactionId, User $user): void
    {
        $mpesaTx = MpesaTransaction::findOrFail($mpesaTransactionId);
        $mpesaTx->unreconcile();

        // Update related journal entry lines
        if ($mpesaTx->reference_type === 'sale') {
            $this->unreconcileSaleJournalEntry($mpesaTx->reference_id);
        } elseif ($mpesaTx->reference_type === 'invoice') {
            $this->unreconcileInvoiceJournalEntry($mpesaTx->reference_id);
        }
    }

    private function unreconcileSaleJournalEntry(int $saleId): void
    {
        $sale = Sale::find($saleId);
        if (!$sale) return;

        $journalEntry = $sale->journalEntries()->first();
        if (!$journalEntry) return;

        $journalEntry->lines()->update([
            'is_reconciled' => false,
            'reconciled_at' => null,
            'reconciled_by' => null,
        ]);
    }

    private function unreconcileInvoiceJournalEntry(int $invoiceId): void
    {
        $invoice = \Modules\Finance\Models\Invoice::find($invoiceId);
        if (!$invoice) return;

        $journalEntry = $invoice->journalEntries()->first();
        if (!$journalEntry) return;

        $journalEntry->lines()->update([
            'is_reconciled' => false,
            'reconciled_at' => null,
            'reconciled_by' => null,
        ]);
    }
}
