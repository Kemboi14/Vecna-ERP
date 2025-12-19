<?php

namespace Modules\Core\Traits;

use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Models\Tenant;

trait TenantScoped
{
    protected static function bootTenantScoped()
    {
        static::creating(function ($current_model) {
            if (app()->bound('tenant')) {
                $current_model->tenant_id = app('tenant')->id;
            }
        });

        static::addGlobalScope('tenant', function (Builder $current_builder) {
            if (app()->bound('tenant')) {
                $current_builder->where('tenant_id', app('tenant')->id);
            }
        });
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }
}
