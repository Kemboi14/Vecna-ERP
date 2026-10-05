<?php

namespace Modules\Finance\Filament\Widgets;

use Modules\Core\Support\Plan;

/**
 * Dashboard gate shared by the accounting widgets: Finance on the plan and finance.view.
 */
trait VisibleToFinance
{
    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && tenancy()->initialized && Plan::allows('finance') && $user->can('finance.view');
    }
}
