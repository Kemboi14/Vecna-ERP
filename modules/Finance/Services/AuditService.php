<?php

namespace Modules\Finance\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\Finance\Models\AuditLog;

/**
 * Append-only audit trail for financial documents (who did what, when, from where).
 */
class AuditService
{
    /** Attributes never written to the audit trail. */
    protected const HIDDEN = ['password', 'remember_token', 'updated_at', 'created_at'];

    public function record(
        Model $entity,
        string $event,
        ?string $description = null,
        ?array $oldValues = null,
        ?array $newValues = null,
    ): AuditLog {
        $request = app()->runningInConsole() ? null : request();

        return AuditLog::create([
            'auditable_type' => $entity->getMorphClass(),
            'auditable_id' => $entity->getKey(),
            'event' => $event,
            'reference' => $this->referenceOf($entity),
            'old_values' => $oldValues ? $this->clean($oldValues) : null,
            'new_values' => $newValues ? $this->clean($newValues) : null,
            'description' => $description ? mb_substr($description, 0, 255) : null,
            'user_id' => auth()->id(),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
            'url' => $request ? mb_substr($request->fullUrl(), 0, 255) : null,
        ]);
    }

    public function created(Model $entity): void
    {
        $this->record($entity, 'created', null, null, $entity->getAttributes());
    }

    public function updated(Model $entity): void
    {
        $changes = array_diff_key($entity->getChanges(), array_flip(self::HIDDEN));

        if ($changes === []) {
            return;
        }

        $old = array_intersect_key($entity->getOriginal(), $changes);
        $this->record($entity, 'updated', null, $old, $changes);
    }

    public function deleted(Model $entity): void
    {
        $this->record($entity, 'deleted', null, $entity->getAttributes());
    }

    /** @return Collection<int, AuditLog> */
    public function trail(Model $entity): Collection
    {
        return AuditLog::query()
            ->where('auditable_type', $entity->getMorphClass())
            ->where('auditable_id', $entity->getKey())
            ->with('user:id,name')
            ->orderBy('id')
            ->get();
    }

    protected function referenceOf(Model $entity): ?string
    {
        foreach (['number', 'code', 'reference'] as $attribute) {
            if (filled($entity->getAttribute($attribute))) {
                return (string) $entity->getAttribute($attribute);
            }
        }

        return null;
    }

    protected function clean(array $values): array
    {
        return array_diff_key($values, array_flip(self::HIDDEN));
    }
}
