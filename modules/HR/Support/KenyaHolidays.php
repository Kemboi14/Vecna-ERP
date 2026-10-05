<?php

namespace Modules\HR\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Kenyan public holidays (Public Holidays Act, Cap 110) from config('kenya.public_holidays').
 *
 *  - Fixed-date holidays that fall on a Sunday are observed on the next day that is
 *    neither a Sunday nor already a holiday (e.g. Christmas on Sunday -> Tuesday when
 *    Monday is Boxing Day).
 *  - Good Friday and Easter Monday are computed (Gregorian computus).
 *  - Gazetted one-off holidays (Idd-ul-Fitr, special days) come from the 'gazetted' list.
 */
final class KenyaHolidays
{
    /** @var array<int, array<string, string>> */
    private static array $cache = [];

    /** @return array<string, string> Y-m-d => name, sorted by date */
    public static function forYear(int $year): array
    {
        $config = config('kenya.public_holidays', []);
        $key = $year . ':' . md5(serialize($config));

        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        $holidays = [];

        $easter = self::easterSunday($year);
        $holidays[$easter->subDays(2)->toDateString()] = 'Good Friday';
        $holidays[$easter->addDay()->toDateString()] = 'Easter Monday';

        $fixed = [];

        foreach ($config['fixed'] ?? [] as $monthDay => $name) {
            $fixed[] = [CarbonImmutable::parse("{$year}-{$monthDay}"), $name];
            $holidays[CarbonImmutable::parse("{$year}-{$monthDay}")->toDateString()] = $name;
        }

        foreach ($config['gazetted'] ?? [] as $date => $name) {
            if ((int) substr($date, 0, 4) === $year) {
                $holidays[$date] = $name;
            }
        }

        // Sunday observance: move to the next free weekday.
        foreach ($fixed as [$date, $name]) {
            if (! $date->isSunday()) {
                continue;
            }

            $observed = $date->addDay();

            while (isset($holidays[$observed->toDateString()]) || $observed->isWeekend()) {
                $observed = $observed->addDay();
            }

            $holidays[$observed->toDateString()] = "{$name} (observed)";
        }

        ksort($holidays);

        return self::$cache[$key] = $holidays;
    }

    public static function isHoliday(CarbonInterface|string $date): bool
    {
        $date = Carbon::parse($date);

        return isset(self::forYear($date->year)[$date->toDateString()]);
    }

    public static function name(CarbonInterface|string $date): ?string
    {
        $date = Carbon::parse($date);

        return self::forYear($date->year)[$date->toDateString()] ?? null;
    }

    /** Monday-Friday that is not a public holiday. */
    public static function isWorkingDay(CarbonInterface|string $date): bool
    {
        $date = Carbon::parse($date);

        return ! $date->isWeekend() && ! self::isHoliday($date);
    }

    /** Working days between two dates inclusive. */
    public static function workingDaysBetween(CarbonInterface|string $start, CarbonInterface|string $end): int
    {
        $day = CarbonImmutable::parse($start)->startOfDay();
        $end = CarbonImmutable::parse($end)->startOfDay();
        $count = 0;

        while ($day->lte($end)) {
            $count += self::isWorkingDay($day) ? 1 : 0;
            $day = $day->addDay();
        }

        return $count;
    }

    /** Easter Sunday (Anonymous Gregorian algorithm; no ext-calendar needed). */
    public static function easterSunday(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($year, $month, $day)->startOfDay();
    }
}
