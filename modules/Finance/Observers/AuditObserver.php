<?php

namespace Modules\Finance\Observers;

use Modules\Finance\Services\AuditService;
use Illuminate\Database\Eloquent\Model;

class AuditObserver
{
    private AuditService $auditService;

    public function __construct(AuditService $auditService)
    {
        $this->auditService = $auditService;
    }

    public function created(Model $model): void
    {
        $this->auditService->logCreation($model, $this->getCreationDescription($model));
    }

    public function updated(Model $model): void
    {
        if ($this->shouldLogUpdate($model)) {
            $oldValues = $model->getOriginal();
            $description = $this->getUpdateDescription($model, $oldValues);
            
            $this->auditService->logUpdate($model, $oldValues, $description);
        }
    }

    public function deleted(Model $model): void
    {
        $this->auditService->logDeletion($model, $this->getDeletionDescription($model));
    }

    private function shouldLogUpdate(Model $model): bool
    {
        // Don't log updates that are just timestamps
        $changes = $model->getDirty();
        $excludedFields = ['updated_at', 'created_at'];
        
        foreach ($excludedFields as $field) {
            unset($changes[$field]);
        }
        
        return !empty($changes);
    }

    private function getCreationDescription(Model $model): string
    {
        $entityType = class_basename($model);
        
        return match($entityType) {
            'JournalEntry' => "Journal entry created with reference: {$model->reference_number}",
            'JournalEntryLine' => "Journal line created for account: {$model->account->name}",
            'Invoice' => "Invoice created: {$model->invoice_number}",
            'InvoiceItem' => "Invoice item added: {$model->description}",
            'Expense' => "Expense created: {$model->ref_no}",
            'VatTransaction' => "VAT transaction recorded for period: {$model->tax_period}",
            'MpesaTransaction' => "M-Pesa transaction recorded: {$model->transaction_id}",
            'Receipt' => "Receipt created: {$model->receipt_number}",
            default => "{$entityType} created",
        };
    }

    private function getUpdateDescription(Model $model, array $oldValues): string
    {
        $entityType = class_basename($model);
        $changes = $model->getDirty();
        
        // Focus on important financial changes
        $importantChanges = [
            'status', 'approval_status', 'payment_status', 'amount', 'total_amount',
            'paid_amount', 'balance_due', 'reconciliation_status', 'approved_by'
        ];
        
        $significantChanges = array_intersect_key($changes, array_flip($importantChanges));
        
        if (!empty($significantChanges)) {
            $changeDescriptions = [];
            foreach ($significantChanges as $field => $newValue) {
                $oldValue = $oldValues[$field] ?? null;
                $changeDescriptions[] = "{$field} changed from '{$oldValue}' to '{$newValue}'";
            }
            
            return "{$entityType} updated: " . implode(', ', $changeDescriptions);
        }
        
        // Special handling for status changes
        if (isset($changes['approval_status'])) {
            return match($changes['approval_status']) {
                'approved' => "{$entityType} approved",
                'rejected' => "{$entityType} rejected",
                'pending_approval' => "{$entityType} submitted for approval",
                default => "{$entityType} approval status changed to {$changes['approval_status']}",
            };
        }
        
        if (isset($changes['payment_status'])) {
            return match($changes['payment_status']) {
                'paid' => "{$entityType} marked as paid",
                'partially_paid' => "{$entityType} partially paid",
                'overdue' => "{$entityType} marked as overdue",
                default => "{$entityType} payment status changed to {$changes['payment_status']}",
            };
        }
        
        return "{$entityType} updated";
    }

    private function getDeletionDescription(Model $model): string
    {
        $entityType = class_basename($model);
        $reference = null;
        
        if (method_exists($model, 'getReferenceNumber')) {
            $reference = $model->getReferenceNumber();
        } elseif (isset($model->reference_number)) {
            $reference = $model->reference_number;
        } elseif (isset($model->invoice_number)) {
            $reference = $model->invoice_number;
        }
        
        return $reference ? "{$entityType} deleted: {$reference}" : "{$entityType} deleted";
    }
}
