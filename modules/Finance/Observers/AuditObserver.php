<?php

namespace Modules\Finance\Observers;

use Illuminate\Database\Eloquent\Model;
use Modules\Finance\Services\AuditService;

/**
 * Writes created / updated / deleted events of financial documents to the audit log.
 * Registered for the models listed in FinanceServiceProvider::AUDITED.
 */
class AuditObserver
{
    public function __construct(protected AuditService $audit)
    {
    }

    public function created(Model $model): void
    {
        $this->audit->created($model);
    }

    public function updated(Model $model): void
    {
        $this->audit->updated($model);
    }

    public function deleted(Model $model): void
    {
        $this->audit->deleted($model);
    }
}
