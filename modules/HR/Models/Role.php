<?php

namespace Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'description',
        'guard_name',
        'responsibilities',
        'grade_level',
        'minimum_salary',
        'maximum_salary',
        'is_active',
        'created_by',
        'tenant_id',
    ];

    protected $casts = [
        'responsibilities' => 'array',
        'grade_level' => 'decimal:1',
        'minimum_salary' => 'decimal:2',
        'maximum_salary' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    protected $hidden = [
        'created_by',
        'tenant_id',
    ];

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByCode($query, $code)
    {
        return $query->where('code', $code);
    }

    public function scopeByGradeLevel($query, $gradeLevel)
    {
        return $query->where('grade_level', $gradeLevel);
    }

    public function isManagementRole(): bool
    {
        return in_array(strtolower($this->code), ['ceo', 'director', 'manager', 'supervisor']);
    }

    public function getSalaryRange(): string
    {
        return "KES {$this->minimum_salary} - KES {$this->maximum_salary}";
    }
}
