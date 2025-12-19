<?php

namespace Modules\Finance\Observers;

use App\Models\User;
use Modules\Finance\Models\MpesaTransaction;
use Modules\Finance\Services\MpesaReconciliationService;

class MpesaTransactionObserver
{
    private MpesaReconciliationService $reconciliationService;

    public function __construct(MpesaReconciliationService $reconciliationService)
    {
        $this->reconciliationService = $reconciliationService;
    }

    public function created(MpesaTransaction $transaction): void
    {
        // Auto-reconcile if transaction is completed and matches existing records
        if ($transaction->status === 'completed') {
            $this->attemptAutoReconciliation($transaction);
        }
    }

    public function updated(MpesaTransaction $transaction): void
    {
        // Reconcile if status changes to completed
        if ($transaction->wasChanged('status') && 
            $transaction->status === 'completed' && 
            $transaction->getOriginal('status') !== 'completed') {
            $this->attemptAutoReconciliation($transaction);
        }
    }

    private function attemptAutoReconciliation(MpesaTransaction $transaction): void
    {
        try {
            $match = $this->reconciliationService->findMatchingTransaction($transaction);
            
            if ($match) {
                // Use system user for auto-reconciliation
                $systemUser = User::where('email', 'system@vecna.test')->first();
                if (!$systemUser) {
                    // Create system user if it doesn't exist
                    $systemUser = User::create([
                        'name' => 'System',
                        'email' => 'system@vecna.test',
                        'password' => bcrypt('system_password'),
                    ]);
                }

                $this->reconciliationService->performReconciliation(
                    $transaction,
                    $match['type'],
                    $match['id'],
                    $systemUser
                );
            }
        } catch (\Exception $e) {
            // Log error but don't fail the transaction
            \Log::error('Auto-reconciliation failed for M-Pesa transaction ' . $transaction->id . ': ' . $e->getMessage());
        }
    }
}
