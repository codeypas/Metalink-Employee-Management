<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Formats amounts in the company currency, e.g. "£1,240.50".
 */
class Money
{
    private const SYMBOLS = ['GBP' => '£', 'USD' => '$', 'EUR' => '€', 'AUD' => 'A$', 'CAD' => 'C$', 'INR' => '₹', 'NPR' => 'Rs '];

    public static function format(float $amount, int $decimals = 2): string
    {
        $currency = strtoupper((string) Setting::get('currency'));
        $symbol = self::SYMBOLS[$currency] ?? "{$currency} ";

        return $symbol.number_format($amount, $decimals);
    }
}
