<?php

namespace Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentSequence extends Model
{
    protected $fillable = ['type', 'period', 'last_number'];
}
