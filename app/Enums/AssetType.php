<?php

namespace App\Enums;

enum AssetType: string
{
    case Stock = 'stock';
    case Etf = 'etf';
    case MutualFund = 'mutual_fund';
    case Deposit = 'deposit';
    case Bond = 'bond';
    case Gold = 'gold';
    case Property = 'property';
    case Crypto = 'crypto';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::Stock => 'Stocks',
            self::Etf => 'ETFs',
            self::MutualFund => 'Mutual funds',
            self::Deposit => 'Deposits',
            self::Bond => 'Bonds',
            self::Gold => 'Gold',
            self::Property => 'Property',
            self::Crypto => 'Crypto',
            self::Custom => 'Custom',
        };
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $type) => [
            'value' => $type->value,
            'label' => $type->label(),
        ], self::cases());
    }
}
