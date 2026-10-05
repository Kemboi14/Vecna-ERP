<?php

namespace Modules\CRM\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadActivity extends Model
{
    public const TYPES = ['call' => 'Call', 'meeting' => 'Meeting', 'email' => 'Email', 'note' => 'Note'];

    protected $fillable = ['lead_id', 'type', 'summary', 'occurred_at', 'user_id'];

    protected $casts = ['occurred_at' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(fn (LeadActivity $activity) => $activity->user_id ??= auth()->id());
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
