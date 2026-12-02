<?php

namespace App\Services;

use App\Enums\TransactionType;
use App\Models\Category;
use App\Models\Household;

class DefaultCategories
{
    /**
     * @return array<int, array{name: string, type: string, icon: string, color: string}>
     */
    public static function definitions(): array
    {
        return [
            ['name' => 'Salary', 'type' => TransactionType::Income->value, 'icon' => 'wallet', 'color' => '#10b981'],
            ['name' => 'Business income', 'type' => TransactionType::Income->value, 'icon' => 'briefcase', 'color' => '#059669'],
            ['name' => 'Interest', 'type' => TransactionType::Income->value, 'icon' => 'percent', 'color' => '#14b8a6'],
            ['name' => 'Other income', 'type' => TransactionType::Income->value, 'icon' => 'plus', 'color' => '#22c55e'],
            ['name' => 'Groceries', 'type' => TransactionType::Expense->value, 'icon' => 'shopping-basket', 'color' => '#f97316'],
            ['name' => 'Rent', 'type' => TransactionType::Expense->value, 'icon' => 'home', 'color' => '#ef4444'],
            ['name' => 'Utilities', 'type' => TransactionType::Expense->value, 'icon' => 'plug', 'color' => '#eab308'],
            ['name' => 'Transport', 'type' => TransactionType::Expense->value, 'icon' => 'car', 'color' => '#3b82f6'],
            ['name' => 'Dining', 'type' => TransactionType::Expense->value, 'icon' => 'utensils', 'color' => '#f59e0b'],
            ['name' => 'Shopping', 'type' => TransactionType::Expense->value, 'icon' => 'shopping-bag', 'color' => '#8b5cf6'],
            ['name' => 'Health', 'type' => TransactionType::Expense->value, 'icon' => 'heart-pulse', 'color' => '#ec4899'],
            ['name' => 'Education', 'type' => TransactionType::Expense->value, 'icon' => 'graduation-cap', 'color' => '#6366f1'],
            ['name' => 'Entertainment', 'type' => TransactionType::Expense->value, 'icon' => 'clapperboard', 'color' => '#a855f7'],
            ['name' => 'Insurance', 'type' => TransactionType::Expense->value, 'icon' => 'shield', 'color' => '#0ea5e9'],
            ['name' => 'Travel', 'type' => TransactionType::Expense->value, 'icon' => 'plane', 'color' => '#06b6d4'],
            ['name' => 'Bank fees', 'type' => TransactionType::Fee->value, 'icon' => 'landmark', 'color' => '#64748b'],
            ['name' => 'Transfers', 'type' => TransactionType::Transfer->value, 'icon' => 'arrow-left-right', 'color' => '#94a3b8'],
            ['name' => 'Investments', 'type' => TransactionType::Investment->value, 'icon' => 'trending-up', 'color' => '#0d9488'],
            ['name' => 'Other expense', 'type' => TransactionType::Expense->value, 'icon' => 'circle-ellipsis', 'color' => '#78716c'],
        ];
    }

    public static function seedFor(Household $household): void
    {
        foreach (self::definitions() as $index => $definition) {
            Category::query()->firstOrCreate(
                [
                    'household_id' => $household->id,
                    'name' => $definition['name'],
                    'type' => $definition['type'],
                ],
                [
                    'icon' => $definition['icon'],
                    'color' => $definition['color'],
                    'is_system' => true,
                    'is_active' => true,
                    'sort_order' => $index,
                ],
            );
        }
    }
}
