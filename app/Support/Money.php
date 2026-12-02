<?php

namespace App\Support;

class Money
{
    /**
     * Zero-decimal currencies use whole units.
     *
     * @var array<int, string>
     */
    protected const ZERO_DECIMAL = ['JPY', 'KRW', 'VND', 'CLP'];

    public static function decimals(string $currency = 'INR'): int
    {
        return in_array(strtoupper($currency), self::ZERO_DECIMAL, true) ? 0 : 2;
    }

    /**
     * Format an integer minor-unit amount for display.
     */
    public static function format(int $minor, string $currency = 'INR', bool $withSymbol = true): string
    {
        $decimals = self::decimals($currency);
        $value = $minor / (10 ** $decimals);

        $formatted = number_format($value, $decimals, '.', ',');

        if (! $withSymbol) {
            return $formatted;
        }

        return self::symbol($currency).$formatted;
    }

    public static function symbol(string $currency): string
    {
        return match (strtoupper($currency)) {
            'INR' => '₹',
            'USD' => '$',
            'EUR' => '€',
            'GBP' => '£',
            'AED' => 'AED ',
            'SGD' => 'S$',
            'AUD' => 'A$',
            'CAD' => 'C$',
            default => strtoupper($currency).' ',
        };
    }

    /**
     * Parse a human-entered amount such as "1,234.56" into minor units.
     */
    public static function toMinor(string|int|float|null $value, string $currency = 'INR'): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        $normalized = str_replace([',', ' ', "\u{00A0}"], '', (string) $value);
        $normalized = preg_replace('/[^0-9.\-]/', '', $normalized) ?? '0';

        return (int) round(((float) $normalized) * (10 ** self::decimals($currency)));
    }
}
