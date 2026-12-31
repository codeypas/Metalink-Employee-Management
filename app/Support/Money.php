<?php

namespace App\Support;

use App\Models\Setting;
use NumberFormatter;

/**
 * Pay amounts in the company currency: "£1,240.50", or in words for printed reports.
 */
class Money
{
    /**
     * Symbol, then the names used in words: one unit, many units, one hundredth, many hundredths.
     */
    private const CURRENCIES = [
        'GBP' => ['£', 'pound', 'pounds', 'penny', 'pence'],
        'USD' => ['$', 'dollar', 'dollars', 'cent', 'cents'],
        'EUR' => ['€', 'euro', 'euros', 'cent', 'cents'],
        'AUD' => ['A$', 'dollar', 'dollars', 'cent', 'cents'],
        'CAD' => ['C$', 'dollar', 'dollars', 'cent', 'cents'],
        'INR' => ['₹', 'rupee', 'rupees', 'paisa', 'paise'],
        'NPR' => ['Rs ', 'rupee', 'rupees', 'paisa', 'paisa'],
    ];

    public static function format(float $amount, int $decimals = 2): string
    {
        $currency = self::currency();

        return (self::CURRENCIES[$currency][0] ?? "{$currency} ").number_format($amount, $decimals);
    }

    /**
     * Gross pay for one stretch of work, rounded to the penny. Totals add up these amounts,
     * so every report, export and screen shows the same figure.
     */
    public static function forTime(int $seconds, float $hourlyRate): float
    {
        return round($seconds / 3600 * $hourlyRate, 2);
    }

    /**
     * British English words, e.g. "One hundred and seventy-seven pounds and ninety-four pence only".
     */
    public static function inWords(float $amount): string
    {
        $currency = self::currency();
        [, $unit, $units, $hundredth, $hundredths] = self::CURRENCIES[$currency] ?? ['', $currency, $currency, 'hundredth', 'hundredths'];
        [$whole, $fraction] = [intdiv((int) round($amount * 100), 100), (int) round($amount * 100) % 100];

        $speller = new NumberFormatter('en_GB', NumberFormatter::SPELLOUT);
        $speller->setTextAttribute(NumberFormatter::DEFAULT_RULESET, '%spellout-cardinal-verbose');

        $words = $speller->format($whole).' '.($whole === 1 ? $unit : $units);

        if ($fraction > 0) {
            $words .= ' and '.$speller->format($fraction).' '.($fraction === 1 ? $hundredth : $hundredths);
        }

        return ucfirst($words).' only';
    }

    private static function currency(): string
    {
        return strtoupper((string) Setting::get('currency'));
    }
}
