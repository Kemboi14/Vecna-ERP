<?php

namespace App\Traits;

use App\Models\Scopes\BranchScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Inventory\Models\Location;

/**
 * For models with a branch_id column: scopes queries to the user's branch and
 * stamps new records with it. Location-based records derive the branch from the
 * location's top-level parent.
 */
trait BranchAware
{
    protected static function bootBranchAware(): void
    {
        static::addGlobalScope(new BranchScope());

        static::creating(function ($model) {
            if ($model->branch_id) {
                return;
            }

            if (! empty($model->location_id) && ($location = Location::find($model->location_id))) {
                $model->branch_id = $location->branchId();

                return;
            }

            $user = auth()->user();

            if ($user && tenancy()->initialized && $user->branch_id) {
                $model->branch_id = $user->branch_id;
            }
        });
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'branch_id');
    }
}
