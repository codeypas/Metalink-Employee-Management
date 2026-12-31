<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Reads dates from query strings without letting bad input cause server errors.
 */
class DateInput
{
    /**
     * A Y-m-d date, or the fallback when the value is missing or invalid.
     */
    public static function date(mixed $value, CarbonImmutable $fallback): CarbonImmutable
    {
        return self::parse($value, 'Y-m-d') ?? $fallback;
    }

    /**
     * The first day of a Y-m month, or of the current month when the value is missing or invalid.
     */
    public static function month(mixed $value): CarbonImmutable
    {
        return (self::parse($value, 'Y-m') ?? CarbonImmutable::now())->startOfMonth();
    }

    private static function parse(mixed $value, string $format): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!'.$format, $value);
        } catch (Throwable) {
            return null;
        }

        return $date && $date->format($format) === $value && $date->year >= 2000 && $date->year <= 2100 ? $date : null;
    }
}
