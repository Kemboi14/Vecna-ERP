<?php

namespace Modules\Core\Support;

/**
 * Money helpers. All monetary values are rounded half-up to 2 decimals (KES cents)
 * at every persisted step so that ledgers always balance to the cent.
 */
final class Money
{
    public static function round(float|int|string|null $amount, int $precision = 2): float
    {
        return round((float) $amount, $precision, PHP_ROUND_HALF_UP);
    }

    public static function format(float|int|string|null $amount, ?string $currency = 'KES'): string
    {
        $formatted = number_format((float) $amount, 2);

        return $currency ? $currency . ' ' . $formatted : $formatted;
    }

    /**
     * Split a gross (tax-inclusive) amount into net + tax.
     *
     * @return array{net: float, tax: float, gross: float}
     */
    public static function splitInclusive(float $gross, float $rate): array
    {
        $gross = self::round($gross);
        $net = $rate > 0 ? self::round($gross / (1 + $rate)) : $gross;

        return ['net' => $net, 'tax' => self::round($gross - $net), 'gross' => $gross];
    }

    /**
     * Add tax to a net (tax-exclusive) amount.
     *
     * @return array{net: float, tax: float, gross: float}
     */
    public static function addTax(float $net, float $rate): array
    {
        $net = self::round($net);
        $tax = self::round($net * $rate);

        return ['net' => $net, 'tax' => $tax, 'gross' => self::round($net + $tax)];
    }

    public static function equals(float $a, float $b): bool
    {
        return abs(self::round($a) - self::round($b)) < 0.005;
    }
}
