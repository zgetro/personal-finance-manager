<?php

namespace App\Support;

class Currencies
{
    /**
     * Currencies supported by the household, member and finance forms.
     *
     * @var array<int, string>
     */
    protected const CODES = ['INR', 'USD', 'GBP', 'EUR', 'AED', 'SGD', 'AUD', 'CAD'];

    /**
     * @return array<int, string>
     */
    public static function codes(): array
    {
        return self::CODES;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (string $code) => [
            'value' => $code,
            'label' => $code.' ('.Money::symbol($code).')',
        ], self::CODES);
    }

    public static function isSupported(string $code): bool
    {
        return in_array(strtoupper($code), self::CODES, true);
    }
}
