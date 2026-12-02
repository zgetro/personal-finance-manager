<?php

namespace App\Support;

class Countries
{
    /**
     * @return array<int, array{code: string, name: string, currency: string, timezone: string, fy_start: int}>
     */
    public static function all(): array
    {
        return [
            ['code' => 'IN', 'name' => 'India', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'fy_start' => 4],
            ['code' => 'US', 'name' => 'United States', 'currency' => 'USD', 'timezone' => 'America/New_York', 'fy_start' => 1],
            ['code' => 'GB', 'name' => 'United Kingdom', 'currency' => 'GBP', 'timezone' => 'Europe/London', 'fy_start' => 4],
            ['code' => 'AE', 'name' => 'United Arab Emirates', 'currency' => 'AED', 'timezone' => 'Asia/Dubai', 'fy_start' => 1],
            ['code' => 'SG', 'name' => 'Singapore', 'currency' => 'SGD', 'timezone' => 'Asia/Singapore', 'fy_start' => 4],
            ['code' => 'AU', 'name' => 'Australia', 'currency' => 'AUD', 'timezone' => 'Australia/Sydney', 'fy_start' => 7],
            ['code' => 'CA', 'name' => 'Canada', 'currency' => 'CAD', 'timezone' => 'America/Toronto', 'fy_start' => 1],
            ['code' => 'DE', 'name' => 'Germany', 'currency' => 'EUR', 'timezone' => 'Europe/Berlin', 'fy_start' => 1],
        ];
    }

    /**
     * @return array<int, array{value: string, label: string, currency: string, timezone: string}>
     */
    public static function options(): array
    {
        return array_map(fn (array $country) => [
            'value' => $country['code'],
            'label' => $country['name'],
            'currency' => $country['currency'],
            'timezone' => $country['timezone'],
            'fy_start' => $country['fy_start'],
        ], self::all());
    }

    public static function find(string $code): ?array
    {
        foreach (self::all() as $country) {
            if ($country['code'] === strtoupper($code)) {
                return $country;
            }
        }

        return null;
    }
}
