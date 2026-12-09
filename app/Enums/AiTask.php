<?php

namespace App\Enums;

enum AiTask: string
{
    case BudgetPlanning = 'budget_planning';
    case GoalPlanning = 'goal_planning';
    case InvestmentPlanning = 'investment_planning';
    case TransactionCategorisation = 'transaction_categorisation';
    case AuditAssistance = 'audit_assistance';
    case RuleGeneration = 'rule_generation';
    case ConnectionTest = 'connection_test';

    public function label(): string
    {
        return match ($this) {
            self::BudgetPlanning => 'Budget planning',
            self::GoalPlanning => 'Goal planning',
            self::InvestmentPlanning => 'Investment planning',
            self::TransactionCategorisation => 'Transaction categorisation',
            self::AuditAssistance => 'Audit assistance',
            self::RuleGeneration => 'Rule generation',
            self::ConnectionTest => 'Connection test',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::BudgetPlanning, self::GoalPlanning, self::InvestmentPlanning => 'planning',
            self::TransactionCategorisation, self::AuditAssistance, self::RuleGeneration => 'transaction',
            self::ConnectionTest => 'operation',
        };
    }

    public function dataClass(): string
    {
        return match ($this) {
            self::ConnectionTest => 'operation',
            self::BudgetPlanning, self::GoalPlanning, self::InvestmentPlanning => 'planning',
            default => 'transaction',
        };
    }

    public function isPlanning(): bool
    {
        return $this->group() === 'planning';
    }

    /**
     * @return array<int, self>
     */
    public static function planning(): array
    {
        return [self::BudgetPlanning, self::GoalPlanning, self::InvestmentPlanning];
    }

    /**
     * @return array<int, self>
     */
    public static function routable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $task) => $task !== self::ConnectionTest));
    }

    /**
     * @return array<int, array{value: string, label: string, group: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $task) => [
            'value' => $task->value,
            'label' => $task->label(),
            'group' => $task->group(),
        ], self::routable());
    }
}
