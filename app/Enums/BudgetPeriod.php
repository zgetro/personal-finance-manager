<?php

namespace App\Enums;

enum BudgetPeriod: string
{
    case Weekly = 'weekly';
    case Monthly = 'monthly';
    case Yearly = 'yearly';
    case Custom = 'custom';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $period) => [
            'value' => $period->value,
            'label' => $period->label(),
        ], self::cases());
    }
}
