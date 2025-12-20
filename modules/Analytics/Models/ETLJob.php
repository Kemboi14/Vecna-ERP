<?php

namespace Modules\Analytics\Models;

use Illuminate\Database\Eloquent\Model;

class ETLJob extends Model
{
    protected $table = 'etl_jobs';
    protected $guarded = [];
    protected $casts = [
        'configuration' => 'array',
    ];
}
