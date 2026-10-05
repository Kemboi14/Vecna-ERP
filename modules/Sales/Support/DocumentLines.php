<?php

namespace Modules\Sales\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Writes prepared lines (from LineCalculator) to a document's items relation.
 */
final class DocumentLines
{
    /**
     * Replace all lines of a draft document and update its header totals.
     *
     * @param array{lines: list<array<string, mixed>>, totals: array<string, float>} $calculated
     */
    public static function replace(Model $document, array $calculated, string $relation = 'items'): void
    {
        /** @var HasMany $items */
        $items = $document->{$relation}();
        $items->delete();

        foreach ($calculated['lines'] as $line) {
            $items->create(self::fillable($items->getRelated(), $line));
        }

        $document->forceFill($calculated['totals'])->save();
    }

    /** @return array<string, mixed> */
    public static function fillable(Model $model, array $line): array
    {
        return array_intersect_key($line, array_flip($model->getFillable()));
    }
}
