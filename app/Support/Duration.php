<?php

namespace App\Support;

/**
 * Formatting helpers for durations shown in views.
 */
class Duration
{
    public static function hm(int $seconds): string
    {
        $seconds = max(0, $seconds);

        return sprintf('%dh %02dm', intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }

    /**
     * Short human label for minutes, e.g. "25m" or "6h 34m".
     */
    public static function minutes(int $minutes): string
    {
        $minutes = max(0, $minutes);

        return $minutes < 60 ? "{$minutes}m" : sprintf('%dh %02dm', intdiv($minutes, 60), $minutes % 60);
    }

    public static function clock(int $seconds): string
    {
        $seconds = max(0, $seconds);

        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }
}
