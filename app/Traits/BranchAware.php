<?php

namespace App\Traits;

use App\Models\Scopes\BranchScope;

trait BranchAware
{
    protected static function bootBranchAware()
    {
        static::addGlobalScope(new BranchScope);

        static::creating(function ($model) {
            if (auth()->check() && !auth()->user()->hasRole('Super Admin') && auth()->user()->branch_id && !$model->branch_id) {
                $model->branch_id = auth()->user()->branch_id;
            }
        });
    }

    public function branch()
    {
        return $this->belongsTo(\Modules\Inventory\Models\Location::class, 'branch_id');
    }
}
