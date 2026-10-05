<?php

namespace App\Support;

use Illuminate\Support\Number;

/**
 * Number formatting that works with or without PHP's intl extension.
 * Used by the overridden Filament views in resources/views/vendor.
 */
final class Numbers
{
    public static function format(int|float|null $number, ?int $precision = null, ?int $maxPrecision = null, ?string $locale = null): string
    {
        if (extension_loaded('intl')) {
            return (string) Number::format($number ?? 0, $precision, $maxPrecision, $locale);
        }

        return number_format((float) ($number ?? 0), $precision ?? 0);
    }
}
