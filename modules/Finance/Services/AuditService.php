<?php

namespace Modules\Finance\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request;
use Modules\Core\Models\Tenant;

class AuditService
{
    public function log(Model $entity, string $action, array $oldValues = null, array $newValues = null, string $description = null): void
    {
        $auditLog = [
            'entity_type' => get_class($entity),
            'entity_id' => $entity->getKey(),
            'action' => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'description' => $description,
            'ip_address' => Request::ip(),
            'user_agent' => Request::userAgent(),
            'user_id' => auth()->id(),
            'tenant_id' => tenant()?->id,
            'performed_at' => now(),
        ];

        // Add reference number if entity has one
        if (method_exists($entity, 'getReferenceNumber')) {
            $auditLog['reference_number'] = $entity->getReferenceNumber();
        } elseif (isset($entity->reference_number)) {
            $auditLog['reference_number'] = $entity->reference_number;
        } elseif (isset($entity->invoice_number)) {
            $auditLog['reference_number'] = $entity->invoice_number;
        } elseif (isset($entity->receipt_number)) {
            $auditLog['reference_number'] = $entity->receipt_number;
        }

        \DB::table('audit_logs')->insert($auditLog);
    }

    public function logCreation(Model $entity, string $description = null): void
    {
        $this->log($entity, 'created', null, $entity->getAttributes(), $description);
    }

    public function logUpdate(Model $entity, array $oldValues, string $description = null): void
    {
        $this->log($entity, 'updated', $oldValues, $entity->getAttributes(), $description);
    }

    public function logDeletion(Model $entity, string $description = null): void
    {
        $this->log($entity, 'deleted', $entity->getAttributes(), null, $description);
    }

    public function logFinancialTransaction(Model $entity, string $action, string $description = null): void
    {
        $this->log($entity, $action, null, $entity->getAttributes(), $description);
    }

    public function logApproval(Model $entity, User $approvedBy, string $description = null): void
    {
        $this->log($entity, 'approved', null, $entity->getAttributes(), $description);
    }

    public function logRejection(Model $entity, User $rejectedBy, string $reason): void
    {
        $this->log($entity, 'rejected', null, $entity->getAttributes(), $reason);
    }

    public function logVoid(Model $entity, User $voidedBy, string $reason): void
    {
        $this->log($entity, 'voided', null, $entity->getAttributes(), $reason);
    }

    public function getAuditTrail(Model $entity): \Illuminate\Support\Collection
    {
        return \DB::table('audit_logs')
            ->where('entity_type', get_class($entity))
            ->where('entity_id', $entity->getKey())
            ->orderBy('performed_at', 'desc')
            ->get()
            ->map(function($log) {
                return [
                    'id' => $log->id,
                    'action' => $log->action,
                    'description' => $log->description,
                    'old_values' => $log->old_values ? json_decode($log->old_values, true) : null,
                    'new_values' => $log->new_values ? json_decode($log->new_values, true) : null,
                    'performed_at' => $log->performed_at,
                    'performed_by' => $log->user_id ? User::find($log->user_id)?->name : 'System',
                    'ip_address' => $log->ip_address,
                ];
            });
    }

    public function getFinancialAuditReport(\DateTime $startDate, \DateTime $endDate): array
    {
        $logs = \DB::table('audit_logs')
            ->whereBetween('performed_at', [$startDate, $endDate])
            ->where(function($query) {
                $query->whereIn('entity_type', [
                    'Modules\\Finance\\Models\\JournalEntry',
                    'Modules\\Finance\\Models\\Invoice',
                    'Modules\\Finance\\Models\\Expense',
                    'Modules\\POS\\Models\\Sale',
                ])
                ->orWhereIn('action', ['created', 'updated', 'deleted', 'voided']);
            })
            ->orderBy('performed_at', 'desc')
            ->get();

        return [
            'summary' => [
                'total_actions' => $logs->count(),
                'journal_entries' => $logs->where('entity_type', 'Modules\\Finance\\Models\\JournalEntry')->count(),
                'invoices' => $logs->where('entity_type', 'Modules\\Finance\\Models\\Invoice')->count(),
                'expenses' => $logs->where('entity_type', 'Modules\\Finance\\Models\\Expense')->count(),
                'sales' => $logs->where('entity_type', 'Modules\\POS\\Models\\Sale')->count(),
                'voided_transactions' => $logs->where('action', 'voided')->count(),
            ],
            'detailed_logs' => $logs->map(function($log) {
                return [
                    'entity_type' => class_basename($log->entity_type),
                    'entity_id' => $log->entity_id,
                    'action' => $log->action,
                    'reference_number' => $log->reference_number,
                    'description' => $log->description,
                    'performed_at' => $log->performed_at,
                    'performed_by' => $log->user_id ? User::find($log->user_id)?->name : 'System',
                    'ip_address' => $log->ip_address,
                ];
            }),
        ];
    }

    public function getImmutabilityReport(Model $entity): array
    {
        $logs = $this->getAuditTrail($entity);
        
        return [
            'entity' => [
                'type' => get_class($entity),
                'id' => $entity->getKey(),
                'reference_number' => $this->getReferenceNumber($entity),
            ],
            'total_changes' => $logs->count(),
            'creation_date' => $logs->where('action', 'created')->first()?->performed_at,
            'last_modified' => $logs->where('action', '!=', 'created')->first()?->performed_at,
            'modification_history' => $logs->where('action', '!=', 'created')->map(function($log) {
                return [
                    'action' => $log['action'],
                    'performed_at' => $log['performed_at'],
                    'performed_by' => $log['performed_by'],
                    'description' => $log['description'],
                    'changes' => $this->getChanges($log['old_values'], $log['new_values']),
                ];
            }),
            'is_immutable' => $this->isImmutable($entity),
        ];
    }

    public function verifyDataIntegrity(Model $entity): array
    {
        $logs = $this->getAuditTrail($entity);
        $issues = [];

        // Check for unauthorized modifications
        foreach ($logs->where('action', 'updated') as $log) {
            if ($this->isImmutable($entity) && $log['performed_at'] > $this->getImmutableDate($entity)) {
                $issues[] = [
                    'type' => 'unauthorized_modification',
                    'description' => 'Entity was modified after immutability period',
                    'performed_at' => $log['performed_at'],
                    'performed_by' => $log['performed_by'],
                ];
            }
        }

        // Check for missing audit logs
        if ($logs->where('action', 'created')->isEmpty()) {
            $issues[] = [
                'type' => 'missing_creation_log',
                'description' => 'No creation audit log found',
            ];
        }

        return [
            'entity' => get_class($entity) . ':' . $entity->getKey(),
            'is_valid' => empty($issues),
            'issues' => $issues,
            'audit_trail_complete' => $logs->isNotEmpty(),
        ];
    }

    private function getReferenceNumber(Model $entity): ?string
    {
        if (method_exists($entity, 'getReferenceNumber')) {
            return $entity->getReferenceNumber();
        }
        
        return $entity->reference_number ?? 
               $entity->invoice_number ?? 
               $entity->receipt_number ?? 
               $entity->transaction_id ?? null;
    }

    private function isImmutable(Model $entity): bool
    {
        // Check if entity should be immutable (e.g., posted journal entries, paid invoices)
        if (method_exists($entity, 'isImmutable')) {
            return $entity->isImmutable();
        }

        // Default immutability rules
        if ($entity instanceof \Modules\Finance\Models\JournalEntry) {
            return $entity->status === 'posted';
        }

        if ($entity instanceof \Modules\Finance\Models\Invoice) {
            return $entity->payment_status === 'paid';
        }

        if ($entity instanceof \Modules\POS\Models\Sale) {
            return true; // Sales are immutable once created
        }

        return false;
    }

    private function getImmutableDate(Model $entity): ?\DateTime
    {
        if (method_exists($entity, 'getImmutableDate')) {
            return $entity->getImmutableDate();
        }

        // Default to creation date + 24 hours
        if ($entity->created_at) {
            return $entity->created_at->addHours(24);
        }

        return null;
    }

    private function getChanges(?array $oldValues, ?array $newValues): array
    {
        if (!$oldValues || !$newValues) {
            return [];
        }

        $changes = [];
        foreach ($newValues as $key => $newValue) {
            $oldValue = $oldValues[$key] ?? null;
            
            if ($oldValue !== $newValue) {
                $changes[] = [
                    'field' => $key,
                    'old_value' => $oldValue,
                    'new_value' => $newValue,
                ];
            }
        }

        return $changes;
    }

    public function createBackup(Model $entity): string
    {
        $backupData = [
            'entity_type' => get_class($entity),
            'entity_id' => $entity->getKey(),
            'entity_data' => $entity->getAttributes(),
            'audit_trail' => $this->getAuditTrail($entity)->toArray(),
            'backup_date' => now()->toISOString(),
            'backup_by' => auth()->user()?->name ?? 'System',
        ];

        $backupPath = 'backups/' . class_basename($entity) . '_' . $entity->getKey() . '_' . time() . '.json';
        
        // Store backup (you might want to use cloud storage)
        file_put_contents(storage_path($backupPath), json_encode($backupData, JSON_PRETTY_PRINT));
        
        return $backupPath;
    }

    public function restoreFromBackup(string $backupPath): bool
    {
        if (!file_exists(storage_path($backupPath))) {
            return false;
        }

        $backupData = json_decode(file_get_contents(storage_path($backupPath)), true);
        
        // Restore entity data (this is a simplified example)
        $entityClass = $backupData['entity_type'];
        $entity = $entityClass::find($backupData['entity_id']);
        
        if ($entity) {
            $entity->update($backupData['entity_data']);
            return true;
        }

        return false;
    }
}
