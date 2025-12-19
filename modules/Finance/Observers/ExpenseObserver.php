<?php

namespace Modules\Finance\Observers;

use Modules\Finance\Models\Expense;
use Modules\Finance\Models\Transaction;

class ExpenseObserver
{
    public function created(Expense $expense): void
    {
        Transaction::create([
            'type' => 'debit',
            'amount' => $expense->amount,
            'location_id' => $expense->location_id,
            'branch_id' => $expense->branch_id,
            'reference_type' => Expense::class,
            'reference_id' => $expense->id,
            'description' => "Expense: " . $expense->category->name . ($expense->notes ? " - " . $expense->notes : ""),
            'user_id' => $expense->user_id,
            'transaction_date' => $expense->expense_date,
        ]);
    }
}
