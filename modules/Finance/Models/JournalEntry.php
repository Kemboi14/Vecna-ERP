<?php

namespace Modules\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A balanced journal entry. Create entries through Modules\Finance\Services\PostingService.
 */
class JournalEntry extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_POSTED = 'posted';
    public const STATUS_REVERSED = 'reversed';

    protected $attributes = ['status' => self::STATUS_POSTED, 'is_manual' => false, 'total_debit' => 0, 'total_credit' => 0];

    protected $fillable = [
        'number', 'entry_date', 'description', 'reference', 'source_type', 'source_id', 'status',
        'reversal_of_id', 'reversed_by_id', 'total_debit', 'total_credit', 'branch_id', 'is_manual',
        'notes', 'created_by', 'posted_by', 'posted_at',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'posted_at' => 'datetime',
        'total_debit' => 'decimal:2',
        'total_credit' => 'decimal:2',
        'is_manual' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updating(function (JournalEntry $entry) {
            // Posted entries are immutable except for the reversal link/status set by PostingService.
            if ($entry->getOriginal('status') !== self::STATUS_DRAFT) {
                $allowed = ['status', 'reversed_by_id', 'updated_at'];

                if (array_diff(array_keys($entry->getDirty()), $allowed) !== []) {
                    throw new \RuntimeException('Posted journal entries cannot be edited. Reverse the entry instead.');
                }
            }
        });

        static::deleting(function (JournalEntry $entry) {
            if ($entry->status !== self::STATUS_DRAFT) {
                throw new \RuntimeException('Posted journal entries cannot be deleted. Reverse the entry instead.');
            }
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class)->orderBy('line_no');
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_by_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function scopePosted(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_POSTED, self::STATUS_REVERSED]);
    }

    public function isBalanced(): bool
    {
        return abs((float) $this->total_debit - (float) $this->total_credit) < 0.005;
    }

    public function canBeReversed(): bool
    {
        return $this->status === self::STATUS_POSTED && $this->reversal_of_id === null;
    }
}
