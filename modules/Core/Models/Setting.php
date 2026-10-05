<?php

namespace Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tenant key/value setting. Use Modules\Core\Services\Settings instead of this model directly.
 */
class Setting extends Model
{
    protected $fillable = ['key', 'value', 'is_encrypted'];

    protected $casts = [
        'value' => 'array',
        'is_encrypted' => 'boolean',
    ];
}
