<?php

namespace Modules\POS\Observers;

use Modules\POS\Models\Sale;
use Modules\Finance\Models\Transaction;

class SaleObserver
{
    public function created(Sale $sale): void
    {
        Transaction::create([
            'type' => 'credit',
            'amount' => $sale->payable_amount,
            'location_id' => $sale->location_id,
            'branch_id' => $sale->branch_id,
            'reference_type' => Sale::class,
            'reference_id' => $sale->id,
            'description' => "POS Sale: " . $sale->invoice_no,
            'user_id' => $sale->user_id,
            'transaction_date' => $sale->created_at->toDateString(),
        ]);
    }
}
