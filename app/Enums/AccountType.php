<?php

namespace App\Enums;

enum AccountType: string
{
    case Checking = 'checking';
    case Savings = 'savings';
    case CreditCard = 'credit_card';
    case Cash = 'cash';
    case Loan = 'loan';
    case Investment = 'investment';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Checking => 'Current / Checking',
            self::Savings => 'Savings',
            self::CreditCard => 'Credit card',
            self::Cash => 'Cash',
            self::Loan => 'Loan',
            self::Investment => 'Investment',
            self::Other => 'Other',
        };
    }

    public function isLiability(): bool
    {
        return in_array($this, [self::CreditCard, self::Loan], true);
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
