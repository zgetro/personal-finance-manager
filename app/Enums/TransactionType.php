<?php

namespace App\Enums;

enum TransactionType: string
{
    case Income = 'income';
    case Expense = 'expense';
    case Transfer = 'transfer';
    case Refund = 'refund';
    case Fee = 'fee';
    case Interest = 'interest';
    case Investment = 'investment';
    case LoanPayment = 'loan_payment';
    case Adjustment = 'adjustment';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Income => 'Income',
            self::Expense => 'Expense',
            self::Transfer => 'Transfer',
            self::Refund => 'Refund',
            self::Fee => 'Bank fee',
            self::Interest => 'Interest',
            self::Investment => 'Investment',
            self::LoanPayment => 'Loan payment',
            self::Adjustment => 'Adjustment',
            self::Other => 'Other',
        };
    }

    public function isOperatingIncome(): bool
    {
        return $this === self::Income;
    }

    public function isOperatingExpense(): bool
    {
        return in_array($this, [self::Expense, self::Fee], true);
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
