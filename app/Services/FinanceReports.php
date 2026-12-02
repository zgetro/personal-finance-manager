<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Budget;
use App\Models\Household;
use App\Models\InvestmentAsset;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class FinanceReports
{
    /**
     * @return array{income_minor: int, expenses_minor: int, net_minor: int, transaction_count: int}
     */
    public function summary(Household $household, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $rows = $this->settledTransactions($household)
            ->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw('type, SUM(base_amount_minor) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $income = (int) ($rows['income'] ?? 0);
        $expenses = (int) (($rows['expense'] ?? 0) + ($rows['fee'] ?? 0));

        return [
            'income_minor' => $income,
            'expenses_minor' => $expenses,
            'net_minor' => $income - $expenses,
            'transaction_count' => $this->settledTransactions($household)
                ->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString()])
                ->count(),
        ];
    }

    /**
     * @return Collection<int, array{name: string, color: string, amount_minor: int, share: float}>
     */
    public function byCategory(Household $household, CarbonImmutable $start, CarbonImmutable $end, string $direction = 'expense'): Collection
    {
        $type = $direction === 'income' ? 'income' : 'expense';

        $rows = $this->settledTransactions($household)
            ->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString()])
            ->where('type', $type)
            ->selectRaw('category_id, SUM(base_amount_minor) as total')
            ->groupBy('category_id')
            ->orderByDesc('total')
            ->get();

        $total = (int) $rows->sum('total');

        $categories = $household->categories()->get()->keyBy('id');

        return $rows->map(function ($row) use ($categories, $total) {
            $category = $categories->get($row->category_id);

            return [
                'name' => $category?->name ?? 'Uncategorised',
                'color' => $category?->color ?? '#94a3b8',
                'amount_minor' => (int) $row->total,
                'share' => $total > 0 ? round((int) $row->total / $total * 100, 1) : 0.0,
            ];
        });
    }

    /**
     * @return array<int, array{label: string, income_minor: int, expenses_minor: int}>
     */
    public function monthlySeries(Household $household, int $months = 6): array
    {
        $series = [];

        for ($i = $months - 1; $i >= 0; $i--) {
            $start = now()->copy()->startOfMonth()->subMonths($i);
            $end = $start->copy()->endOfMonth();
            $summary = $this->summary($household, $start, $end);

            $series[] = [
                'label' => $start->format('M'),
                'income_minor' => $summary['income_minor'],
                'expenses_minor' => $summary['expenses_minor'],
            ];
        }

        return $series;
    }

    /**
     * @return array{assets_minor: int, liabilities_minor: int, investments_minor: int, net_worth_minor: int}
     */
    public function netWorth(Household $household): array
    {
        $assets = 0;
        $liabilities = 0;

        foreach ($household->accounts()->where('status', 'active')->get() as $account) {
            $balance = $account->balanceMinor();

            if ($account->isLiability()) {
                $liabilities += max(0, $balance);
            } else {
                $assets += $balance;
            }
        }

        $investments = (int) InvestmentAsset::query()
            ->where('household_id', $household->id)
            ->sum('current_value_minor');

        return [
            'assets_minor' => $assets,
            'liabilities_minor' => $liabilities,
            'investments_minor' => $investments,
            'net_worth_minor' => $assets + $investments - $liabilities,
        ];
    }

    /**
     * @return Collection<int, array{id: int, name: string, type: string, institution: string|null, currency_code: string, balance_minor: int, is_liability: bool, member: string}>
     */
    public function accountSummaries(Household $household): Collection
    {
        return $household->accounts()
            ->with('member')
            ->where('status', 'active')
            ->orderBy('name')
            ->get()
            ->map(fn (Account $account) => [
                'id' => $account->id,
                'name' => $account->name,
                'type' => $account->type->value,
                'institution' => $account->institution,
                'currency_code' => $account->currency_code,
                'balance_minor' => $account->balanceMinor(),
                'is_liability' => $account->isLiability(),
                'member' => $account->member->name,
            ]);
    }

    /**
     * @return Collection<int, array{id: int, name: string, amount_minor: int, spent_minor: int, percent: int, period: string}>
     */
    public function budgetProgress(Household $household): Collection
    {
        return $household->budgets()
            ->where('is_active', true)
            ->get()
            ->map(function (Budget $budget) {
                $spent = $budget->spentMinor();

                return [
                    'id' => $budget->id,
                    'name' => $budget->name,
                    'amount_minor' => $budget->amount_minor,
                    'spent_minor' => $spent,
                    'percent' => $budget->amount_minor > 0
                        ? (int) min(100, round($spent / $budget->amount_minor * 100))
                        : 0,
                    'period' => $budget->period->label(),
                ];
            });
    }

    protected function settledTransactions(Household $household): Builder
    {
        return Transaction::query()
            ->where('household_id', $household->id)
            ->whereIn('status', ['verified', 'reconciled'])
            ->whereNotIn('type', ['transfer', 'investment']);
    }
}
