<?php

namespace App\Support;

/**
 * Formatting helpers for durations and money shown in views.
 */
class Duration
{
    public static function hm(int $seconds): string
    {
        $seconds = max(0, $seconds);

        return sprintf('%dh %02dm', intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }

    public static function clock(int $seconds): string
    {
        $seconds = max(0, $seconds);

        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }
}
