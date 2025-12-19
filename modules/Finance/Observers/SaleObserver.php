<?php

namespace Modules\Finance\Observers;

use Modules\Finance\Models\Transaction;
use Modules\Finance\Models\JournalEntry;
use Modules\POS\Models\Sale;

class SaleObserver
{
    public function created(Sale $sale): void
    {
        // Create simple transaction record
        Transaction::create([
            'type' => 'credit',
            'amount' => $sale->payable_amount,
            'location_id' => $sale->location_id,
            'branch_id' => $sale->branch_id,
            'reference_type' => Sale::class,
            'reference_id' => $sale->id,
            'description' => "POS Sale - Invoice #{$sale->invoice_no}",
            'user_id' => $sale->user_id,
            'transaction_date' => $sale->created_at->toDateString(),
        ]);

        // Create double-entry journal entry
        try {
            JournalEntry::createForSale($sale);
        } catch (\Exception $e) {
            // Log error but don't fail the sale
            \Log::error('Failed to create journal entry for sale', [
                'sale_id' => $sale->id,
                'error' => $e->getMessage()
            ]);
        }
    }

    public function updated(Sale $sale): void
    {
        // Update transaction if payment status or amount changes
        if ($sale->wasChanged(['payable_amount', 'payment_status'])) {
            $transaction = Transaction::where('reference_type', Sale::class)
                ->where('reference_id', $sale->id)
                ->first();

            if ($transaction) {
                $transaction->update([
                    'amount' => $sale->payable_amount,
                    'description' => "POS Sale - Invoice #{$sale->invoice_no} (Updated)",
                ]);
            }
        }
    }
}
